package com.tbm.iptv.data

import com.tbm.iptv.L

import com.tbm.iptv.App
import kotlinx.coroutines.CoroutineExceptionHandler
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.SupervisorJob
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import java.io.File
import java.util.concurrent.ConcurrentHashMap

sealed interface LoadState {
    data object Idle : LoadState
    data class Loading(val msg: String) : LoadState
    data class Ready(val content: Content) : LoadState
    data class Error(val msg: String) : LoadState
}

object Repo {
    /** שגיאה ברקע לא מפילה את האפליקציה – נרשמת לדוח */
    val scope = CoroutineScope(SupervisorJob() + Dispatchers.IO + CoroutineExceptionHandler { _, e ->
        com.tbm.iptv.CrashLog.save(e)
    })
    val state = MutableStateFlow<LoadState>(LoadState.Idle)

    /** תור הניגון הנוכחי – ערוצים בקבוצה / פרקי סדרה */
    @Volatile var queue: List<PlayItem> = emptyList()
    @Volatile var queueIndex = 0

    private val seriesCache = ConcurrentHashMap<String, List<Episode>>()

    val content: Content? get() = (state.value as? LoadState.Ready)?.content

    fun loadAsync(p: Playlist, force: Boolean = false) {
        scope.launch { load(p, force) }
    }

    /** בטעינה חסכונית רק הקבוצות הגלויות נטענות: אחרי שינוי הסתרה/מבוגרים/ארצות (גם מסנכרון) – טעינה מחדש מהקבצים השמורים */
    private var leanJob: kotlinx.coroutines.Job? = null
    fun reloadIfLean() {
        if (!Prefs.leanLoad) return
        val p = Prefs.activePlaylist() ?: return
        leanJob?.cancel()
        leanJob = scope.launch { kotlinx.coroutines.delay(1500); load(p, false) }
    }

    /** סריקה מחדש של לוח השידורים (מהקובץ השמור) – אחרי שינוי קטגוריות גלויות */
    fun refreshEpg() {
        val p = Prefs.activePlaylist() ?: return
        val c = content ?: return
        scope.launch { Epg.load(p, c, false) }
    }

    @Volatile private var lastLoadAt = 0L
    /** האפליקציה נשארת פתוחה ברקע ימים (בעיקר בסטרימר) – בחזרה אליה, אם התוכן ישן מזמן הרענון שהוגדר, נטען מחדש */
    fun refreshIfStale() {
        val p = Prefs.activePlaylist() ?: return
        if (lastLoadAt == 0L || state.value is LoadState.Loading) return
        if (System.currentTimeMillis() - lastLoadAt >= Prefs.refreshHours * 3_600_000L) loadAsync(p, false)
    }

    suspend fun load(p: Playlist, force: Boolean = false) = withContext(Dispatchers.IO) {
        lastLoadAt = System.currentTimeMillis()
        // 1) פתיחה מהירה: תמונת המצב השמורה מוצגת מיד; אם היא עדכנית – לא טוענים מחדש בכלל
        if (!force && state.value !is LoadState.Ready) {
            val snap = Snapshot.load(p.id)
            if (snap != null) {
                // Plex מהפעם הקודמת – מוצג מיד יחד עם הרשימה (בלי לחכות לרשת); מתרענן ברקע
                val pc = runCatching { Plex.cached() }.getOrNull()
                state.value = LoadState.Ready(if (pc == null) snap else snap.copy(movies = snap.movies + pc.first, series = snap.series + pc.second))
                Shelf.update(p, snap)
                scope.launch { Epg.load(p, snap, false) }
                if (Snapshot.age(p.id) < Prefs.refreshHours * 3_600_000L) {
                    addPlexQuietly(snap)
                    return@withContext
                }
            }
        }
        // 2) טעינה מהספק. אם כבר מוצג תוכן – ברקע, בלי מסך "טוען" (התוכן הישן נשאר עד שהחדש מוכן)
        val quiet = state.value is LoadState.Ready
        if (!quiet) state.value = LoadState.Loading(L("טוען את \"{0}\"…", p.name))
        try {
            val c0 = if (p.isXtream) Xtream(p).load(force) else loadM3u(p, force)
            // ספריות Plex נוספות לסרטים ולסדרות
            val plex = if (Plex.connected && Plex.enabled) runCatching { Plex.load() }.getOrNull() else null
            val c = if (plex == null) c0 else c0.copy(movies = c0.movies + plex.first, series = c0.series + plex.second)
            seriesCache.clear()
            runCatching { Prefs.trackNewGroups(p.id, c) }   // קטגוריה חדשה מהספק – מוסתרת עד שתאשר
            Snapshot.save(p.id, c0)   // אחרי עדכון ההסתרות – כדי שהחתימה תתאים בפתיחה הבאה
            state.value = LoadState.Ready(c)
            Shelf.update(p, c)
            if (force || Prefs.str("updated_${p.id}").isBlank())
                Prefs.setStrQuiet("updated_${p.id}", System.currentTimeMillis().toString())
            scope.launch { Epg.load(p, c, force) }
            if (plex != null) scanPlexHeb(plex.first + plex.second)
        } catch (e: OutOfMemoryError) {
            System.gc()
            if (!quiet) state.value = LoadState.Error(L("הרשימה גדולה מדי לזיכרון המכשיר"))
        } catch (e: Throwable) {
            // רענון ברקע שנכשל (אין רשת וכו') – משאירים את התוכן שכבר מוצג
            if (!quiet) state.value = LoadState.Error(e.message ?: e.javaClass.simpleName)
        }
    }

    private fun addPlexQuietly(c0: Content) {
        if (!(Plex.connected && Plex.enabled)) return
        val shown = content
        scope.launch {
            val plex = runCatching { Plex.load() }.getOrNull() ?: return@launch
            val cur = content ?: return@launch
            if (cur !== shown) return@launch
            // אם הספרייה לא השתנתה מהשמורה – לא מחליפים את התוכן (בלי בנייה מחדש של הקטלוג)
            val oldKeys = cur.movies.filter { it.key.startsWith("plex:") }.map { it.key } + cur.series.filter { it.key.startsWith("plex:") }.map { it.key }
            val newKeys = plex.first.map { it.key } + plex.second.map { it.key }
            if (oldKeys != newKeys) state.value = LoadState.Ready(c0.copy(movies = c0.movies + plex.first, series = c0.series + plex.second))
            scanPlexHeb(plex.first + plex.second)
        }
    }

    /** בדיקת דיבוב ב-Plex – בחוט נפרד בעדיפות נמוכה (לא תוקע את בניית הקטלוג שהמסכים מחכים לה) */
    private val plexScan by lazy { Work.pool(1, "tbm-plexscan") }

    /** ברקע: בודק ב-Plex אילו כותרים מדובבים לעברית (פעם אחת לכל כותר) ומרענן את התגים */
    private fun scanPlexHeb(items: List<Entry>) {
        scope.launch(plexScan) {
            if (runCatching { Plex.scanHeb(items) }.getOrDefault(false))
                kotlinx.coroutines.withContext(Dispatchers.Main) { Prefs.bump() }
        }
    }

    private fun loadM3u(p: Playlist, force: Boolean): Content {
        val f = if (p.url.startsWith("file://")) {
            File(p.url.removePrefix("file://"))
        } else {
            val cf = cacheFile("m3u_${p.id}.m3u")
            if (force || !fresh(cf)) {
                try {
                    Http.download(p.url, cf)
                } catch (e: Exception) {
                    if (!cf.exists()) throw e
                }
            }
            cf
        }
        if (!f.exists()) throw Exception(L("קובץ הרשימה לא נמצא"))
        val c = f.inputStream().use { M3uParser.parse(it, p.id) }
        if (c.live.isEmpty() && c.movies.isEmpty() && c.series.isEmpty())
            throw Exception(L("הרשימה ריקה או שאינה בפורמט M3U"))
        if (!Prefs.leanLoad) return c
        val kl = Catalog.parentGroupFilter(Kind.LIVE)
        val km = Catalog.parentGroupFilter(Kind.MOVIE)
        val ks = Catalog.parentGroupFilter(Kind.SERIES)
        return c.copy(
            live = c.live.filter { kl(it.group) }, movies = c.movies.filter { km(it.group) }, series = c.series.filter { ks(it.group) },
            allGroups = mapOf(Kind.LIVE to c.live.map { it.group }.distinct(), Kind.MOVIE to c.movies.map { it.group }.distinct(),
                Kind.SERIES to c.series.map { it.group }.distinct()),
        )
    }

    fun cacheFile(name: String) = File(App.instance.filesDir, name)

    private fun fresh(f: File, hours: Int = Prefs.refreshHours) =
        f.exists() && System.currentTimeMillis() - f.lastModified() < hours * 3_600_000L

    fun fetchCached(url: String, name: String, force: Boolean): String {
        val f = cacheFile(name)
        if (!force && fresh(f)) return f.readText()
        return try {
            Http.get(url).also { f.writeText(it) }
        } catch (e: Exception) {
            if (f.exists()) f.readText() else throw e
        }
    }

    private val infoCache = ConcurrentHashMap<String, MediaInfo>()

    suspend fun episodes(p: Playlist, s: SeriesItem): List<Episode> = details(p, s).second

    /** פרטי סדרה מלאים + פרקים */
    suspend fun details(p: Playlist, s: SeriesItem): Pair<MediaInfo, List<Episode>> = withContext(Dispatchers.IO) {
        s.episodesM3u?.let { return@withContext MediaInfo(plot = s.plot) to it }
        if (s.key.startsWith("plex:")) {
            seriesCache[s.key]?.let { e -> infoCache[s.key]?.let { return@withContext it to e } }
            val (pi, pe) = Plex.seriesDetails(s)
            seriesCache[s.key] = pe; infoCache[s.key] = pi
            return@withContext pi to pe
        }
        val cachedEps = seriesCache[s.key]; val cachedInfo = infoCache[s.key]
        if (cachedEps != null && cachedInfo != null) return@withContext cachedInfo to cachedEps
        val id = s.seriesId ?: return@withContext MediaInfo(plot = s.plot) to emptyList()
        // קודם מהמכשיר (מיידי), ואז רענון ברקע מהספק לפרקים חדשים
        val fromDisk = runCatching { Xtream(p).seriesDetails(id, cached = true) }.getOrNull()?.takeIf { it.second.isNotEmpty() }
        if (fromDisk != null) {
            seriesCache[s.key] = fromDisk.second; infoCache[s.key] = fromDisk.first
            scope.launch(Dispatchers.IO) {
                runCatching { Xtream(p).seriesDetails(id) }.getOrNull()?.let { (i2, e2) -> if (e2.isNotEmpty()) { seriesCache[s.key] = e2; infoCache[s.key] = i2 } }
            }
            return@withContext fromDisk
        }
        val (info, eps) = Xtream(p).seriesDetails(id)
        seriesCache[s.key] = eps; infoCache[s.key] = info
        info to eps
    }

    /** פרטי סרט */
    suspend fun vodInfo(p: Playlist, c: Channel): MediaInfo = withContext(Dispatchers.IO) {
        infoCache[c.key] ?: if (c.key.startsWith("plex:")) Plex.movieInfo(c).also { infoCache[c.key] = it } else run {
            val id = c.streamId
            if (!p.isXtream || id == null) MediaInfo() else Xtream(p).vodInfo(id).also { infoCache[c.key] = it }
        }
    }

    fun deletePlaylistCache(p: Playlist) {
        App.instance.filesDir.listFiles()?.forEach { f ->
            if (f.name.startsWith("m3u_${p.id}") || f.name.startsWith("x_${p.id}_") ||
                (p.url.startsWith("file://") && f.absolutePath == p.url.removePrefix("file://"))
            ) f.delete()
        }
    }
}
