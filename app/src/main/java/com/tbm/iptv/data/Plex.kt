package com.tbm.iptv.data

import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import com.tbm.iptv.L
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.SupervisorJob
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import okhttp3.Request
import okhttp3.RequestBody.Companion.toRequestBody
import org.json.JSONArray
import org.json.JSONObject
import java.io.IOException
import java.util.concurrent.TimeUnit

/** חיבור לשרת Plex: התחברות בקוד (plex.tv/link), ספריות סרטים וסדרות, ניגון ישיר וסנכרון "נצפה" */
object Plex {
    private val scope = CoroutineScope(SupervisorJob() + Dispatchers.IO)
    private val http by lazy { Http.client.newBuilder().connectTimeout(8, TimeUnit.SECONDS).readTimeout(30, TimeUnit.SECONDS).build() }

    var pinCode by mutableStateOf<String?>(null)
    /** בטלפון: קישור ישיר להתחברות באתר של Plex (בלי להקליד קוד) */
    var authUrl by mutableStateOf<String?>(null)
    var status by mutableStateOf("")
    var busy by mutableStateOf(false)

    private var token: String
        get() = Prefs.str("plex_token")
        set(v) = Prefs.setStr("plex_token", v)
    var serverName: String
        get() = Prefs.str("plex_server")
        private set(v) = Prefs.setStr("plex_server", v)
    private var uri: String
        get() = Prefs.str("plex_uri")
        set(v) = Prefs.setStr("plex_uri", v)
    private var srvToken: String
        get() = Prefs.str("plex_srv_token")
        set(v) = Prefs.setStr("plex_srv_token", v)

    val connected get() = token.isNotBlank() && uri.isNotBlank()

    /** באילו פרופילים מוצג Plex (ברירת מחדל – בכולם) */
    fun forProfile(pid: String = Prefs.profileId): Boolean = pid !in Prefs.stringSet("plex_off")
    fun setForProfile(pid: String, on: Boolean) = Prefs.toggleIn("plex_off", pid, !on)

    /** ספריות Plex שמוסתרות בפרופיל מסוים (שם הקטגוריה "Plex · …") */
    fun libsOff(pid: String = Prefs.profileId): Set<String> = Prefs.stringSet("plex_libs_off_$pid")
    fun setLib(pid: String, group: String, on: Boolean) = Prefs.toggleIn("plex_libs_off_$pid", group, !on)
    /** כל הספריות שנטענו מהשרת (לבחירה בהגדרות) */
    fun libraries(): List<String> = runCatching {
        val (m, s) = cached() ?: return emptyList()
        (m.map { it.group } + s.map { it.group }).distinct().sorted()
    }.getOrDefault(emptyList())
    var enabled: Boolean
        get() = Prefs.bool("plex_on", true)
        set(v) = Prefs.setBool("plex_on", v)

    private fun hdr(b: Request.Builder, tok: String? = token): Request.Builder = b
        .header("Accept", "application/json")
        .header("X-Plex-Product", "TBM Player")
        .header("X-Plex-Version", com.tbm.iptv.BuildConfigLite.VERSION)
        .header("X-Plex-Client-Identifier", "tbm-" + Prefs.deviceId)
        .header("X-Plex-Platform", "Android")
        .header("X-Plex-Device-Name", android.os.Build.MODEL ?: "Android")
        .apply { if (!tok.isNullOrBlank()) header("X-Plex-Token", tok) }

    private fun get(url: String, tok: String? = token): String =
        http.newCall(hdr(Request.Builder().url(url), tok).build()).execute().use { r ->
            if (!r.isSuccessful) throw IOException("HTTP ${r.code}")
            r.body?.string() ?: ""
        }

    // ---------------- התחברות ----------------
    /** מתחיל התחברות: מקבל קוד בן 4 תווים להזנה ב-plex.tv/link וממתין לאישור */
    fun startLink(onDone: () -> Unit, direct: Boolean = false, onUrl: (String) -> Unit = {}) {
        if (busy) return
        busy = true; status = L("מקבל קוד…")
        scope.launch {
            try {
                // direct: קוד "חזק" – נפתח באתר של Plex, מתחברים שם והאפליקציה מקבלת אישור לבד
                val body = http.newCall(hdr(Request.Builder().url("https://plex.tv/api/v2/pins" + if (direct) "?strong=true" else "")
                    .post(ByteArray(0).toRequestBody()), null).build()).execute().use { r ->
                    if (!r.isSuccessful) throw IOException("HTTP ${r.code}")
                    r.body?.string() ?: ""
                }
                val o = JSONObject(body)
                val id = o.getLong("id")
                val code = o.getString("code")
                if (direct) {
                    val url = "https://app.plex.tv/auth#?clientID=" + Http.enc("tbm-" + Prefs.deviceId) + "&code=" + Http.enc(code) +
                        "&context%5Bdevice%5D%5Bproduct%5D=" + Http.enc("TBM Player")
                    authUrl = url
                    status = L("התחבר באתר של Plex שנפתח – האפליקציה תתחבר לבד")
                    kotlinx.coroutines.withContext(Dispatchers.Main) { onUrl(url) }
                } else {
                    pinCode = code
                    status = L("היכנס ל-plex.tv/link והזן את הקוד")
                }
                // ממתינים עד 10 דקות
                // כשהמשתמש באתר של Plex האפליקציה ברקע, והמערכת (בעיקר שיאומי) חוסמת לה רשת –
                // תקלה זמנית בבדיקה לא עוצרת את ההתחברות, ממשיכים לבדוק עד שחוזרים לאפליקציה
                repeat(200) {
                    delay(3000)
                    val p = runCatching { JSONObject(get("https://plex.tv/api/v2/pins/$id", null)) }.getOrNull() ?: return@repeat
                    val t = p.optString("authToken")
                    if (t.isNotBlank() && t != "null") {
                        token = t; pinCode = null; authUrl = null
                        status = L("מחובר – מחפש שרת…")
                        var err: Exception? = null
                        for (i in 0 until 5) {
                            err = try { findServer(); null } catch (e: Exception) { e }
                            if (err == null) break
                            delay(3000)
                        }
                        if (err != null) throw err
                        status = L("מחובר לשרת {0}", serverName)
                        busy = false
                        onDone()
                        return@launch
                    }
                }
                pinCode = null; authUrl = null; status = L("פג תוקף הקוד – נסה שוב")
            } catch (e: Exception) {
                pinCode = null; authUrl = null; status = if (e is java.net.UnknownHostException) L("אין גישה לאינטרנט מהאפליקציה – בדוק חיבור, או שהאפליקציה לא חסומה לנתונים ברקע / חיסכון בסוללה")
                    else L("התחברות ל-Plex נכשלה: {0}", e.message ?: e.javaClass.simpleName)
            } finally { busy = false }
        }
    }

    /** בוחר שרת (קודם שרת שבבעלותך) וכתובת שעונה (מקומית → מרוחקת → relay) */
    private fun findServer() {
        val arr = JSONArray(get("https://plex.tv/api/v2/resources?includeHttps=1&includeRelay=1"))
        val servers = (0 until arr.length()).mapNotNull { arr.optJSONObject(it) }
            .filter { it.optString("provides").contains("server") }
            .sortedByDescending { it.optBoolean("owned") }
        if (servers.isEmpty()) throw IOException(L("לא נמצא שרת Plex בחשבון"))
        for (s in servers) {
            val tok = s.optString("accessToken").ifBlank { token }
            val conns = s.optJSONArray("connections") ?: continue
            val list = (0 until conns.length()).mapNotNull { conns.optJSONObject(it) }
                .sortedWith(compareBy({ !it.optBoolean("local") }, { it.optBoolean("relay") }))
            for (c in list) {
                val u = c.optString("uri").trimEnd('/')
                if (u.isBlank()) continue
                val ok = runCatching { get("$u/identity", tok); true }.getOrDefault(false)
                if (ok) { uri = u; srvToken = tok; serverName = s.optString("name"); return }
            }
        }
        throw IOException(L("השרת לא זמין כרגע"))
    }

    /** כתובת קובץ Plex עם הכתובת העדכנית של השרת (בבית / מחוץ לבית) – הקישור שנשמר בספרייה יכול להיות ישן */
    fun fixUrl(u: String): String {
        if (!connected || uri.isBlank()) return u
        val i = u.indexOf("/library/parts/"); if (i < 0) return u
        return uri + u.substring(i).substringBefore("?X-Plex-Token") + "?X-Plex-Token=" + srvToken
    }
    /** מחפש מחדש כתובת שעונה (נקרא כשהניגון מ-Plex נקטע) */
    fun refreshServer(): Boolean = runCatching { findServer(); true }.getOrDefault(false)

    fun disconnect() {
        token = ""; uri = ""; srvToken = ""; serverName = ""; status = ""
    }

    // ---------------- תוכן ----------------
    private fun sget(path: String): JSONObject {
        val sep = if ('?' in path) "&" else "?"
        return try {
            JSONObject(get("$uri$path${sep}X-Plex-Token=$srvToken", srvToken))
        } catch (e: IOException) {
            // הכתובת השתנתה (בית / חוץ) – מחפשים שוב
            findServer(); JSONObject(get("$uri$path${sep}X-Plex-Token=$srvToken", srvToken))
        }
    }

    private fun img(path: String?): String? = path?.takeIf { it.isNotBlank() }?.let {
        "$uri/photo/:/transcode?width=400&height=600&minSize=1&url=${Http.enc(it)}&X-Plex-Token=$srvToken"
    }
    private fun art(path: String?): String? = path?.takeIf { it.isNotBlank() }?.let { "$uri$it?X-Plex-Token=$srvToken" }
    private fun part(o: JSONObject): String? = o.optJSONArray("Media")?.optJSONObject(0)?.optJSONArray("Part")?.optJSONObject(0)
        ?.optString("key")?.takeIf { it.isNotBlank() }?.let { "$uri$it?X-Plex-Token=$srvToken" }
    private fun meta(o: JSONObject): List<JSONObject> = o.optJSONObject("MediaContainer")?.optJSONArray("Metadata")
        ?.let { a -> (0 until a.length()).mapNotNull { a.optJSONObject(it) } } ?: emptyList()

    /** כל הסרטים והסדרות מכל הספריות */
    // ---------------- ספרייה שמורה במכשיר: מוצגת מיד בפתיחה, ומתרעננת ברקע ----------------
    private val libFile get() = java.io.File(com.tbm.iptv.App.instance.filesDir, "plex_lib.tsv")
    private fun esc(v: String?) = (v ?: "").replace('\t', ' ').replace('\n', ' ')

    /** הספרייה מהפעם הקודמת (בלי רשת) */
    fun cached(): Pair<List<Channel>, List<SeriesItem>>? {
        if (!connected || !enabled) return null
        return runCatching {
            val f = libFile; if (!f.exists()) return null
            val movies = ArrayList<Channel>(); val series = ArrayList<SeriesItem>()
            f.forEachLine { l ->
                val p = l.split('\t'); if (p.size < 9) return@forEachLine
                val added = p[6].toLongOrNull() ?: 0L; val rating = p[7].toFloatOrNull() ?: 0f
                if (p[0] == "m") movies += Channel(key = p[1], name = p[2], logo = p[3].ifBlank { null }, group = p[4], url = p[5],
                    kind = Kind.MOVIE, added = added, rating = rating)
                else series += SeriesItem(key = p[1], name = p[2], logo = p[3].ifBlank { null }, group = p[4],
                    plot = p[8].ifBlank { null }, added = added, rating = rating)
            }
            movies to series
        }.getOrNull()
    }

    private fun saveLib(movies: List<Channel>, series: List<SeriesItem>) = runCatching {
        val tmp = java.io.File(libFile.path + ".tmp")
        tmp.bufferedWriter().use { w ->
            movies.forEach { m -> w.write(listOf("m", m.key, esc(m.name), esc(m.logo), esc(m.group), esc(m.url), m.added, m.rating, "").joinToString("\t")); w.write("\n") }
            series.forEach { m -> w.write(listOf("s", m.key, esc(m.name), esc(m.logo), esc(m.group), "", m.added, m.rating, esc(m.plot)).joinToString("\t")); w.write("\n") }
        }
        tmp.renameTo(libFile)
    }

    fun load(): Pair<List<Channel>, List<SeriesItem>> {
        if (!connected || !enabled) return emptyList<Channel>() to emptyList()
        val movies = ArrayList<Channel>(); val series = ArrayList<SeriesItem>()
        val dirs = sget("/library/sections").optJSONObject("MediaContainer")?.optJSONArray("Directory") ?: return movies to series
        for (i in 0 until dirs.length()) {
            val d = dirs.optJSONObject(i) ?: continue
            val type = d.optString("type"); if (type != "movie" && type != "show") continue
            val group = "Plex · " + d.optString("title")
            meta(sget("/library/sections/${d.optString("key")}/all")).forEach { m ->
                val rk = m.optString("ratingKey"); if (rk.isBlank()) return@forEach
                val title = m.optString("title") + (m.optInt("year").takeIf { it > 0 }?.let { " ($it)" } ?: "")
                val rating = (m.optDouble("audienceRating").takeIf { !it.isNaN() } ?: m.optDouble("rating").takeIf { !it.isNaN() } ?: 0.0).toFloat()
                val added = m.optLong("addedAt") * 1000
                if (type == "movie") {
                    val url = part(m) ?: return@forEach
                    movies += Channel(key = "plex:$rk", name = title, logo = img(m.optString("thumb")), group = group,
                        url = url, kind = Kind.MOVIE, added = added, rating = rating)
                } else {
                    series += SeriesItem(key = "plex:s:$rk", name = title, logo = img(m.optString("thumb")), group = group,
                        plot = m.optString("summary").ifBlank { null }?.take(600), added = added, rating = rating)
                }
            }
        }
        saveLib(movies, series)
        return movies to series
    }

    private fun rk(key: String) = key.substringAfterLast(':')

    private fun info(m: JSONObject): MediaInfo {
        fun names(k: String, n: Int = 8) = m.optJSONArray(k)?.let { a -> (0 until minOf(a.length(), n)).mapNotNull { a.optJSONObject(it)?.optString("tag") } }
            ?.filter { it.isNotBlank() }?.joinToString(", ")?.ifBlank { null }
        val tmdb = m.optJSONArray("Guid")?.let { a -> (0 until a.length()).mapNotNull { a.optJSONObject(it)?.optString("id") } }
            ?.firstOrNull { it.startsWith("tmdb://") }?.removePrefix("tmdb://")
        return MediaInfo(plot = m.optString("summary").ifBlank { null }, cast = names("Role"), director = names("Director", 3),
            genre = names("Genre", 4)?.replace(", ", " / "), year = m.optInt("year").takeIf { it > 0 }?.toString(),
            rating = m.optDouble("audienceRating").takeIf { !it.isNaN() } ?: 0.0,
            backdrops = listOfNotNull(art(m.optString("art"))), durationSec = (m.optLong("duration") / 1000).toInt(), tmdbId = tmdb)
    }

    fun movieInfo(c: Channel): MediaInfo = runCatching { meta(sget("/library/metadata/${rk(c.key)}")).firstOrNull()?.let {
        Memo.plexHeb.set(c.key, if (hasHeb(it)) 1 else 0); PlexLangs.put(c.key, langs(it)); PlexLangs.save(); info(it) } }
        .getOrNull() ?: MediaInfo()

    // ---------------- דיבוב לעברית ----------------
    private val hebLang = Regex("(?i)^(he|heb|iw)$|hebrew|עברית")

    /** שפות השמע (streamType=2) והכתוביות (streamType=3) בקובץ */
    private fun langs(m: JSONObject): Pair<List<String>, List<String>> {
        val aud = LinkedHashSet<String>(); val sub = LinkedHashSet<String>()
        val media = m.optJSONArray("Media") ?: return emptyList<String>() to emptyList()
        for (i in 0 until media.length()) {
            val parts = media.optJSONObject(i)?.optJSONArray("Part") ?: continue
            for (j in 0 until parts.length()) {
                val st = parts.optJSONObject(j)?.optJSONArray("Stream") ?: continue
                for (k in 0 until st.length()) {
                    val o = st.optJSONObject(k) ?: continue
                    val code = o.optString("languageCode").ifBlank { o.optString("languageTag") }.ifBlank { o.optString("language") }
                    if (code.isBlank()) continue
                    when (o.optInt("streamType")) { 2 -> aud += code; 3 -> sub += code }
                }
            }
        }
        return aud.toList() to sub.toList()
    }

    /** שפות שמע/כתוביות שנשמרו לכותר מ-Plex (null = עוד לא נבדק) */
    fun langsOf(key: String): Pair<List<String>, List<String>>? = PlexLangs.get(key)

    /** יש פס קול בעברית בקובץ (Media → Part → Stream, streamType=2 = שמע) */
    private fun hasHeb(m: JSONObject): Boolean {
        val media = m.optJSONArray("Media") ?: return false
        for (i in 0 until media.length()) {
            val parts = media.optJSONObject(i)?.optJSONArray("Part") ?: continue
            for (j in 0 until parts.length()) {
                val st = parts.optJSONObject(j)?.optJSONArray("Stream") ?: continue
                for (k in 0 until st.length()) {
                    val o = st.optJSONObject(k) ?: continue
                    if (o.optInt("streamType") != 2) continue
                    if (hebLang.containsMatchIn(o.optString("languageCode")) || hebLang.containsMatchIn(o.optString("language")) ||
                        hebLang.containsMatchIn(o.optString("languageTag")) || o.optString("title").contains("עברית") ||
                        o.optString("displayTitle").contains("Hebrew", true) || o.optString("displayTitle").contains("עברית")) return true
                }
            }
        }
        return false
    }

    /** האם ידוע שיש דיבוב לעברית (null = עוד לא נבדק) */
    fun hebKnown(key: String): Boolean? = Memo.plexHeb.peek(key)?.let { it == 1 }

    /** בדיקה ברקע (עדיפות נמוכה) של כל הכותרים מ-Plex שעוד לא נבדקו – פעם אחת לכל כותר, נשמר במכשיר */
    fun scanHeb(items: List<Entry>): Boolean {
        var changed = false
        for (e in items) {
            if (!e.key.startsWith("plex:") || (Memo.plexHeb.peek(e.key) != null && PlexLangs.get(e.key) != null)) continue
            val m = runCatching {
                if (e is SeriesItem) {
                    // סדרה: לפי הפרק הראשון
                    val ep = meta(sget("/library/metadata/${rk(e.key)}/allLeaves?X-Plex-Container-Start=0&X-Plex-Container-Size=1")).firstOrNull()
                        ?.optString("ratingKey")?.takeIf { it.isNotBlank() } ?: return@runCatching null
                    meta(sget("/library/metadata/$ep")).firstOrNull()
                } else meta(sget("/library/metadata/${rk(e.key)}")).firstOrNull()
            }.getOrNull() ?: continue
            Memo.plexHeb.set(e.key, if (hasHeb(m)) 1 else 0); PlexLangs.put(e.key, langs(m)); changed = true
            Thread.sleep(40)
        }
        if (changed) { Memo.plexHeb.flush(); PlexLangs.save() }
        return changed
    }

    fun seriesDetails(s: SeriesItem): Pair<MediaInfo, List<Episode>> {
        val id = rk(s.key)
        val inf = runCatching { meta(sget("/library/metadata/$id")).firstOrNull()?.let { info(it) } }.getOrNull() ?: MediaInfo(plot = s.plot)
        val eps = meta(sget("/library/metadata/$id/allLeaves")).mapNotNull { e ->
            val url = part(e) ?: return@mapNotNull null
            Episode(key = "plex:${e.optString("ratingKey")}", title = e.optString("title"), season = e.optInt("parentIndex", 1),
                episode = e.optInt("index", 0), url = url, plot = e.optString("summary").ifBlank { null },
                image = art(e.optString("thumb")), durationSec = (e.optLong("duration") / 1000).toInt())
        }.sortedWith(compareBy({ it.season }, { it.episode }))
        return inf to eps
    }

    /** מדווח ל-Plex מיקום צפייה, ומסמן "נצפה" כשמגיעים לסוף */
    fun report(key: String, pos: Long, dur: Long) {
        if (!key.startsWith("plex:") || !connected || dur <= 0) return
        val id = rk(key)
        scope.launch {
            runCatching {
                if (pos >= dur * 0.9) sget("/:/scrobble?key=$id&identifier=com.plexapp.plugins.library")
                else sget("/:/progress?key=$id&identifier=com.plexapp.plugins.library&time=$pos&state=stopped")
            }
        }
    }
}


/** שפות שמע וכתוביות של כותרים מ-Plex – נשמר במכשיר (קובץ קטן) */
object PlexLangs {
    private val map = java.util.concurrent.ConcurrentHashMap<String, Pair<List<String>, List<String>>>()
    private val file get() = java.io.File(com.tbm.iptv.App.instance.filesDir, "plex_langs.txt")
    @Volatile private var loaded = false
    private fun load() {
        if (loaded) return
        synchronized(this) {
            if (loaded) return
            runCatching { if (file.exists()) file.readLines().forEach { l ->
                val p = l.split('\t'); if (p.size == 3) map[p[0]] = p[1].split(',').filter { it.isNotBlank() } to p[2].split(',').filter { it.isNotBlank() } } }
            loaded = true
        }
    }
    fun get(key: String): Pair<List<String>, List<String>>? { load(); return map[key] }
    fun put(key: String, v: Pair<List<String>, List<String>>) { load(); map[key] = v }
    fun save() = runCatching { file.writeText(map.entries.joinToString("\n") { (k, v) -> "$k\t${v.first.joinToString(",")}\t${v.second.joinToString(",")}" }) }

    /** שם השפה לתצוגה */
    fun name(code: String): String = when (code.lowercase().take(3)) {
        "he", "heb", "iw" -> L("עברית"); "en", "eng" -> L("אנגלית"); "ar", "ara" -> L("ערבית"); "ru", "rus" -> L("רוסית")
        "es", "spa" -> L("ספרדית"); "fr", "fre", "fra" -> L("צרפתית"); "de", "ger", "deu" -> L("גרמנית"); "it", "ita" -> L("איטלקית")
        "ja", "jpn" -> L("יפנית"); "ko", "kor" -> L("קוריאנית"); "zh", "chi", "zho" -> L("סינית"); "pt", "por" -> L("פורטוגזית")
        else -> code.uppercase()
    }

    /** "🔊 עברית, אנגלית · 💬 עברית" */
    fun label(key: String): String? {
        val (a, s) = get(key) ?: return null
        val parts = listOfNotNull(
            a.map { name(it) }.distinct().takeIf { it.isNotEmpty() }?.let { "🔊 " + it.joinToString(", ") },
            s.map { name(it) }.distinct().takeIf { it.isNotEmpty() }?.let { "💬 " + it.joinToString(", ") })
        return parts.joinToString("  ·  ").ifBlank { null }
    }
}
