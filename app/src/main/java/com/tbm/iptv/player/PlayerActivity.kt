package com.tbm.iptv.player

import kotlin.math.abs

import com.tbm.iptv.L

import android.app.PictureInPictureParams
import android.content.Intent
import android.content.pm.PackageManager
import android.os.Build
import android.os.Bundle
import android.util.Rational
import android.view.KeyEvent
import android.view.WindowManager
import androidx.activity.compose.setContent
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableLongStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import androidx.core.view.WindowCompat
import androidx.core.view.WindowInsetsCompat
import androidx.core.view.WindowInsetsControllerCompat
import androidx.fragment.app.FragmentActivity
import androidx.lifecycle.lifecycleScope
import androidx.media3.cast.CastPlayer
import androidx.media3.cast.SessionAvailabilityListener
import androidx.media3.common.C
import androidx.media3.common.PlaybackException
import androidx.media3.common.Player
import androidx.media3.exoplayer.ExoPlayer
import androidx.media3.ui.AspectRatioFrameLayout
import androidx.media3.ui.PlayerView
import com.google.android.gms.cast.framework.CastContext
import com.tbm.iptv.data.Epg
import com.tbm.iptv.data.Kind
import com.tbm.iptv.data.PlayItem
import com.tbm.iptv.data.Prefs
import com.tbm.iptv.data.Repo
import com.tbm.iptv.rec.RecordingService
import com.tbm.iptv.subs.SubQuery
import com.tbm.iptv.subs.SubResult
import com.tbm.iptv.subs.SubtitleFile
import com.tbm.iptv.subs.SubtitleManager
import com.tbm.iptv.subs.langLabel
import com.tbm.iptv.ui.AppTheme
import kotlinx.coroutines.Job
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch

/** רצועת כתוביות מובנת בקובץ */
data class EmbeddedSub(val groupIndex: Int, val name: String, val selected: Boolean, val lang: String? = null)

/** סדר שפות: עברית, אנגלית, ואז כל השאר */
fun langRank(code: String?): Int = when (code?.lowercase()?.take(3)?.trimEnd('-', '_')) {
    "he", "iw", "heb" -> 0
    "en", "eng" -> 1
    else -> 2
}
fun isHebrewTrack(e: EmbeddedSub) = langRank(e.lang) == 0 || Regex("(?i)hebrew|עברית").containsMatchIn(e.name)

class PlayerUi {
    var title by mutableStateOf("")
    var item by mutableStateOf<PlayItem?>(null)
    var isLive by mutableStateOf(false)
    var hasNext by mutableStateOf(false)
    var hasPrev by mutableStateOf(false)
    var message by mutableStateOf<String?>(null)
    var error by mutableStateOf<String?>(null)
    /** בטעינה (באפר) – מציגים סימן טעינה */
    var buffering by mutableStateOf(false)
    /** אם הטעינה מתארכת – שורת מידע קטנה: מה קורה (רשת / מפענח / ספק) */
    var diag by mutableStateOf<String?>(null)
    var controlsVisible by mutableStateOf(true)
    var pip by mutableStateOf(false)
    var resize by mutableIntStateOf(AspectRatioFrameLayout.RESIZE_MODE_FIT)

    var showSubs by mutableStateOf(false)
    var subSearching by mutableStateOf(false)
    /** סנכרון אוטומטי לפי הקול: null = לא פעיל, אחרת טקסט מצב */
    var syncStatus by mutableStateOf<String?>(null)
    var subResults by mutableStateOf<List<SubResult>>(emptyList())
    var subErrors by mutableStateOf<List<String>>(emptyList())
    var subLabel by mutableStateOf<String?>(null)
    var subOffset by mutableLongStateOf(0L)

    var showList by mutableStateOf(false)
    /** להציג כפתורי פעולה (נסה שוב / נגן חיצוני / הבא) מתחת לשגיאה */
    var errorActions by mutableStateOf(false)
    /** חלון "אפשרויות" (⚙) – null סגור, אחרת דף: main/audio/speed/aspect/sleep */
    var options by mutableStateOf<String?>(null)
    var showRecord by mutableStateOf(false)
    var zapDigits by mutableStateOf("")
    var sleepMin by mutableIntStateOf(0)
    var castAvailable by mutableStateOf(false)
    /** אין עברית – הצעה לתרגם אוטומטית מאנגלית */
    var mtOffer by mutableStateOf<SubResult?>(null)
    /** אין כתובית אנגלית באתרים, אבל יש כתובית אנגלית בתוך הקובץ – הצעה לתרגם אותה תוך כדי צפייה */
    var mtEmbOffer by mutableStateOf<EmbeddedSub?>(null)
    /** תרגום מכונה חי של הכתובית המובנית: הטקסט המתורגם שמוצג במקום האנגלית */
    var mtLive by mutableStateOf(false)
    var mtText by mutableStateOf("")
    /** קריינות AI פעילה */
    var voiceOn by mutableStateOf(false)
    /** כתוביות מובנות בקובץ (לא כולל החיצונית שלנו) */
    var embedded by mutableStateOf<List<EmbeddedSub>>(emptyList())
    /** רצועות שמע (שפות) */
    var audio by mutableStateOf<List<EmbeddedSub>>(emptyList())
    var speed by mutableStateOf(1f)
    /** מהירות זמנית בלחיצה ארוכה */
    var boosting by mutableStateOf(false)
    var locked by mutableStateOf(false)
    var landscape by mutableStateOf(true)
    var stillWatching by mutableStateOf(false)
    var introSkipped by mutableStateOf(false)
    /** חיווי ג'סטות: "⏩ 10" / "🔆 60%" / "🔊 40%" */
    var gesture by mutableStateOf<String?>(null)
    /** זמן הנגיעה האחרונה – להסתרת הפקדים */
    var touchedAt by mutableStateOf(System.currentTimeMillis())
    /** לוח שידורים של הערוץ בתוך הנגן */
    var showGuide by mutableStateOf(false)
    /** צופה כרגע בתוכנית מהעבר (catch-up) של הערוץ הנוכחי */
    var inCatchup by mutableStateOf(false)
    /** צופה מתוך קובץ הקלטה שנכתב כרגע */
    var fromRecording by mutableStateOf(false)
    var casting by mutableStateOf(false)
}

class PlayerActivity : FragmentActivity() {
    lateinit var player: ExoPlayer
    val ui = PlayerUi()
    var playerView: PlayerView? = null

    private var current: PlayItem? = null
    private var subQuery: SubQuery? = null
    private var subFile: SubtitleFile? = null
    private var subJob: Job? = null
    private var sleepJob: Job? = null
    private var zapJob: Job? = null
    private var retry = 0
    private var limitRetry = 0
    private var lastIndex = -1
    private var toMini = false
    private var castPlayer: CastPlayer? = null

    private val listener = object : Player.Listener {
        override fun onPlaybackStateChanged(state: Int) {
            ui.buffering = state == Player.STATE_BUFFERING
            if (state == Player.STATE_READY) { retry = 0; limitRetry = 0; ui.error = null; ui.errorActions = false }
            if (state == Player.STATE_ENDED) onEnded()
            // נתקע בטעינה יותר מ-20 שניות (למשל אחרי מעבר Wi-Fi ⇄ סלולר) – טוען מחדש מאותו מקום
            stallJob?.cancel()
            if (state == Player.STATE_BUFFERING) stallJob = lifecycleScope.launch {
                // 8 שניות תקוע על Wi-Fi – כנראה ה-Wi-Fi לא מעביר תעבורה: עוברים ל-data של הסים
                delay(8_000)
                if (player.playbackState == Player.STATE_BUFFERING && player.playWhenReady && cell.onWifi()) cell.switchToCell()
                delay(12_000)
                if (player.playbackState == Player.STATE_BUFFERING && player.playWhenReady) {
                    ui.errorActions = false; ui.error = L("מתחבר מחדש…")
                    retry = 0; reloadQuiet()
                }
            }
        }

        override fun onPlayerError(error: PlaybackException) = handleError(error)

        override fun onCues(cueGroup: androidx.media3.common.text.CueGroup) {
            val t = cueGroup.cues.mapNotNull { it.text?.toString() }.joinToString(" ")
            if (ui.mtLive) { liveTranslate(t); return }
            if (!ui.voiceOn) return
            if (t.isNotBlank()) voice?.speak(t)
        }

        override fun onTracksChanged(tracks: androidx.media3.common.Tracks) {
            val ours = ui.subLabel
            val list = ArrayList<EmbeddedSub>()
            var ourGroup: androidx.media3.common.Tracks.Group? = null
            tracks.groups.forEachIndexed { gi, g ->
                if (g.type != C.TRACK_TYPE_TEXT) return@forEachIndexed
                val f = g.getTrackFormat(0)
                if (ours != null && f.label == ours) { ourGroup = g; return@forEachIndexed }
                val name = listOfNotNull(f.label, f.language?.let { langLabel(it.take(2)) }).joinToString(" · ").ifBlank { L("רצועה {0}", gi + 1) }
                list += EmbeddedSub(gi, name, g.isSelected, f.language)
            }
            // עברית ראשונה, אחריה אנגלית, ואז השאר
            ui.embedded = list.sortedWith(compareBy({ if (isHebrewTrack(it)) 0 else langRank(it.lang) }, { it.name }))
            val al = ArrayList<EmbeddedSub>()
            tracks.groups.forEachIndexed { gi, g ->
                if (g.type != C.TRACK_TYPE_AUDIO) return@forEachIndexed
                val f = g.getTrackFormat(0)
                val codec = when (f.sampleMimeType) {
                    "audio/ac3" -> " Dolby"; "audio/eac3", "audio/eac3-joc" -> " Dolby+"; "audio/true-hd" -> " TrueHD"
                    "audio/vnd.dts", "audio/vnd.dts.hd" -> " DTS"; "audio/mp4a-latm" -> " AAC"; else -> ""
                }
                val ch = (if (f.channelCount > 2) " ${if (f.channelCount == 6) "5.1" else if (f.channelCount == 8) "7.1" else "${f.channelCount}ch"}" else "") + codec
                val name = (listOfNotNull(f.label, f.language?.let { langLabel(it.take(2)) }).joinToString(" · ")
                    .ifBlank { L("שמע {0}", al.size + 1) }) + ch
                al += EmbeddedSub(gi, name, g.isSelected, f.language)
            }
            ui.audio = al
            // כתובית חיצונית נטענה – לבחור אותה ולכבות את המובנות
            val og = ourGroup
            if (og != null && subFile != null && Prefs.replaceEmbedded && !og.isSelected) {
                player.trackSelectionParameters = player.trackSelectionParameters.buildUpon()
                    .setTrackTypeDisabled(C.TRACK_TYPE_TEXT, false)
                    .setOverrideForType(androidx.media3.common.TrackSelectionOverride(og.mediaTrackGroup, 0))
                    .build()
            }
        }

        override fun onIsPlayingChanged(isPlaying: Boolean) {
            if (!isPlaying) voice?.stop()
            updatePip()
        }
    }

    private var voice: VoiceOver? = null

    fun toggleVoice() {
        if (ui.voiceOn) {
            ui.voiceOn = false
            voice?.stop()
            toast(L("קריינות AI כבויה"))
            return
        }
        if (subFile == null && ui.subLabel == null) toast(L("קריינות תתחיל כשתיטען כתובית"))
        if (voice == null) voice = VoiceOver(this,
            onDuck = { d -> if (!ui.casting) player.volume = if (d) Prefs.voiceDuck else 1f },
            onMissingVoice = { m -> if (m.startsWith("Azure") || m.startsWith("ElevenLabs")) toast(m) else toast(L("אין קול מותקן לשפה הזו – התקן קול עברי בהגדרות אנדרואיד ← המרת טקסט לדיבור (Google)")) })
        voice?.setLanguage(subFile?.lang ?: "he")
        voice?.attachTimed(
            src = {
                val sf = subFile
                if (!ui.voiceOn || ui.casting || sf == null || Eleven.enabled || sf.ext == "ass" || sf.ext == "ssa") null
                else { val off = ui.subOffset; val sc = subScale
                    VoiceOver.DubSource("${System.identityHashCode(sf)}|$off|$sc") { SubtitleManager.shiftedText(sf, off, sc) } }
            },
            pos = { player.currentPosition }, playing = { player.isPlaying })
        ui.voiceOn = true
        toast(L("קריינות AI פעילה"))
        startCast()
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        // בדיקה כל דקה: נגמרו השעות המותרות לילדים → יציאה מהנגן
        if (Prefs.isKids) lifecycleScope.launch {
            while (true) {
                kotlinx.coroutines.delay(60_000)
                if (!Prefs.kidsAllowedNow()) { toast(L("זה לא הזמן לצפות עכשיו 🌙")); finish(); break }
            }
        }
        ui.landscape = Prefs.bool("player_landscape", true)
        applyOrientation()
        window.addFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON)
        WindowCompat.setDecorFitsSystemWindows(window, false)
        WindowInsetsControllerCompat(window, window.decorView).apply {
            hide(WindowInsetsCompat.Type.systemBars())
            systemBarsBehavior = WindowInsetsControllerCompat.BEHAVIOR_SHOW_TRANSIENT_BARS_BY_SWIPE
        }

        player = PlayerHolder.get(this)
        player.addListener(listener)
        player.addAnalyticsListener(loadCounter)
        PlayerHolder.miniActive = false

        watchNetwork()
        addOnPictureInPictureModeChangedListener { info ->
            ui.pip = info.isInPictureInPictureMode
            // הפקדים שלנו בלבד – אף פעם לא הפקדים המובנים של ExoPlayer (אחרת יש שני נגנים זה על זה)
            playerView?.useController = false
            playerView?.hideController()
        }

        onBackPressedDispatcher.addCallback(this, object : androidx.activity.OnBackPressedCallback(true) {
            override fun handleOnBackPressed() {
                when {
                    ui.showList -> ui.showList = false
                    ui.showRecord -> ui.showRecord = false
                    else -> exit()
                }
            }
        })

        setupCast()
        androidx.core.content.ContextCompat.registerReceiver(this, pipReceiver, android.content.IntentFilter(pipAction),
            androidx.core.content.ContextCompat.RECEIVER_NOT_EXPORTED)
        setContent { AppTheme { PlayerScreen(this) } }

        if (intent.getBooleanExtra("resume", false) && Repo.queue.isNotEmpty()) attach(Repo.queueIndex)
        else playIndex(Repo.queueIndex)
    }

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        setIntent(intent)
        if (!intent.getBooleanExtra("resume", false)) playIndex(Repo.queueIndex)
    }

    // ------------------------------------------------------------------ ניגון
    // ---- דוח צפייה (פרופיל ילדים) ----
    private var sessItem: PlayItem? = null
    private var sessStart = 0L
    private fun endSession() {
        val it = sessItem ?: return
        sessItem = null
        val title = if (it.seriesName != null) "${it.seriesName} · S${it.season} E${it.episode}" else it.title
        Prefs.logWatch(title, it.kind, sessStart, (System.currentTimeMillis() - sessStart) / 1000)
    }
    private fun startSession(item: PlayItem) {
        if (sessItem?.key == item.key) return
        endSession(); sessItem = item; sessStart = System.currentTimeMillis()
    }

    private fun attach(i: Int) {
        val q = Repo.queue
        if (i !in q.indices) return
        // שעות צפייה מותרות בפרופיל ילדים
        if (!Prefs.kidsAllowedNow()) { toast(L("זה לא הזמן לצפות עכשיו 🌙")); finish(); return }
        Repo.queueIndex = i
        val item = q[i]
        startSession(item)
        current = item
        ui.item = item
        ui.title = item.title
        ui.isLive = item.kind == Kind.LIVE && !item.isCatchup
        ui.hasNext = !com.tbm.iptv.data.LocalMedia.isRecording(item) && item.kind != Kind.MOVIE && !item.isCatchup && i < q.size - 1
        ui.hasPrev = !com.tbm.iptv.data.LocalMedia.isRecording(item) && item.kind != Kind.MOVIE && !item.isCatchup && i > 0
        PlayerHolder.miniTitle = item.title
    }

    fun playIndex(i: Int) {
        val q = Repo.queue
        if (i !in q.indices) return
        ui.introSkipped = false
        ui.stillWatching = false
        ui.inCatchup = false
        ui.fromRecording = false
        saveProgress()
        if (i != Repo.queueIndex) lastIndex = Repo.queueIndex
        attach(i)
        val item = q[i]
        subFile = null; subQuery = null; subJob?.cancel(); castJob?.cancel(); Characters.clear()
        ui.subLabel = null; ui.subOffset = 0; ui.subResults = emptyList(); ui.subErrors = emptyList(); stopLiveMt()
        ui.error = null; retry = 0; lastGoodPos = 0L; ui.errorActions = false

        var start = 0L
        if (item.kind != Kind.LIVE && !item.isCatchup) {
            Prefs.resume(item.key)?.let { (pos, dur) ->
                if (pos > 10_000 && (dur <= 0 || pos < dur * 0.95)) {
                    start = pos; toast(L("ממשיך מ-{0}", fmt(pos)))
                }
            }
        }
        if (item.kind == Kind.LIVE && !item.isCatchup) Prefs.addRecentChannel(item.key)

        val cp = castPlayer
        if (ui.casting && cp != null) {
            cp.setMediaItem(PlayerFactory.castItem(item.url, item.title), start)
            cp.prepare(); cp.play()
            return
        }
        // מצב הנגן לפריט הזה: תאימות רק אם כבר התברר שהוא צריך אותה
        compatTried = false
        val wantCompat = Prefs.bool("audio_compat", false) || item.key in compatItems
        if (PlayerHolder.compat != wantCompat) { swapPlayer(wantCompat); compatTried = wantCompat }
        loadedBytes = 0L; ui.diag = null
        player.setMediaItem(PlayerFactory.mediaItem(item.url, item.title), start)
        player.prepare()
        player.play()
        watchStart()

        voice?.stop()
        if (Prefs.voiceDefault && item.kind != Kind.LIVE && !ui.voiceOn) toggleVoice()
        // קובץ מקומי עם כתובית באותו שם – נטענת מיד
        val side = if (item.isLocal) com.tbm.iptv.data.LocalMedia.sidecars[item.key] else null
        if (side != null && runCatching {
                val txt = contentResolver.openInputStream(side)!!.use { SubtitleManager.decode(it.readBytes(), "he") }
                val ext = (side.lastPathSegment ?: "").substringAfterLast('.', "srt").lowercase()
                val heb = Regex("[\u0590-\u05FF]").containsMatchIn(txt.take(4000))
                subFile = com.tbm.iptv.subs.SubtitleFile(if (heb) SubtitleManager.fixRtl(txt) else txt, ext, if (heb) "he" else "en")
                ui.subLabel = L("כתוביות מקומיות")
                reloadWithSubtitle()
            }.isSuccess) Unit
        else if (item.kind != Kind.LIVE && !item.isCatchup && !com.tbm.iptv.data.LocalMedia.isRecording(item)) {
            val cached = SubtitleManager.loadCache(item.key)
            if (cached != null) {
                subFile = cached.first
                ui.subLabel = cached.second
                reloadWithSubtitle()
            } else if (Prefs.autoSubs) searchSubtitles(auto = true)
        }
    }

    fun next() = playIndex(Repo.queueIndex + 1)
    fun prev() = playIndex(Repo.queueIndex - 1)

    /** מעבר אוטומטי לפרק הבא (מהספירה של 10 שניות) – אחרי 3 פרקים ברצף שואלים "עדיין צופים?" */
    fun autoAdvance() {
        current?.let { if (player.duration > 0) Prefs.saveResume(it, player.duration, player.duration) }
        autoCount++
        if (autoCount >= 3) { player.pause(); ui.stillWatching = true; return }
        next()
    }
    fun lastChannel() { if (lastIndex >= 0) playIndex(lastIndex) }

    private fun onEnded() {
        val item = current ?: return
        if (item.kind != Kind.LIVE && !item.isCatchup && player.duration > 0)
            Prefs.saveResume(item, player.duration, player.duration)
        if (item.kind == Kind.SERIES && Prefs.autoNext && ui.hasNext) {
            autoCount++
            if (autoCount >= 3) { ui.stillWatching = true; return }
            next()
        } else if (item.kind != Kind.LIVE || item.isCatchup) {
            finish()
        }
    }

    private var stallJob: kotlinx.coroutines.Job? = null

    // ---------------------------------------------------------------- מצב תאימות (שמע/מפענח)
    private var compatTried = false
    private var startWatch: kotlinx.coroutines.Job? = null
    /** פריטים שכבר נדרש להם מצב תאימות בהפעלה הזו – מתחילים בו ישר */
    private val compatItems = HashSet<String>()

    private fun swapPlayer(compat: Boolean) {
        player.removeListener(listener); runCatching { player.removeAnalyticsListener(loadCounter) }
        player = PlayerHolder.recreate(this, compat)
        player.addListener(listener); player.addAnalyticsListener(loadCounter)
        if (!ui.casting) playerView?.player = player
    }

    /** הסרט נתקע בהתחלה למרות שהנתונים הגיעו (או שגיאת מפענח/שמע) – בונים נגן במצב תאימות וממשיכים מאותו מקום */
    private fun switchToCompat(): Boolean {
        val item = current ?: return false
        if (compatTried || PlayerHolder.compat) return false
        compatTried = true
        compatItems += item.key
        val pos = if (ui.isLive) 0L else player.currentPosition
        swapPlayer(true)
        ui.errorActions = false; ui.error = null
        val sf = subFile
        if (sf != null) {
            val file = SubtitleManager.writeFile(sf, ui.subOffset, cacheDir, subScale)
            player.setMediaItem(PlayerFactory.mediaItem(item.url, item.title, SubTrack(file, sf.mime, sf.lang, ui.subLabel ?: sf.lang)), pos)
        } else player.setMediaItem(PlayerFactory.mediaItem(item.url, item.title), pos)
        player.prepare(); player.play()
        toast(L("עובר למצב תאימות שמע…"))
        return true
    }

    /** מעבר ידני בין שמע רגיל (Passthrough לרסיבר) למצב תאימות (פענוח באפליקציה) – באמצע הצפייה */
    fun setAudioCompat(on: Boolean) {
        Prefs.setBool("audio_compat", on)
        val item = current ?: return
        if (PlayerHolder.compat == on) return
        val pos = if (ui.isLive) 0L else player.currentPosition
        swapPlayer(on)
        val sf = subFile
        if (sf != null) {
            val file = SubtitleManager.writeFile(sf, ui.subOffset, cacheDir, subScale)
            player.setMediaItem(PlayerFactory.mediaItem(item.url, item.title, SubTrack(file, sf.mime, sf.lang, ui.subLabel ?: sf.lang)), pos)
        } else player.setMediaItem(PlayerFactory.mediaItem(item.url, item.title), pos)
        player.prepare(); player.play()
        toast(if (on) L("מצב תאימות שמע: פעיל") else L("מצב תאימות שמע: כבוי"))
    }

    /** שורת מצב קצרה לטעינה ארוכה: כמה נטען, מה סוג הקובץ, ומה הנגן מחכה לו */
    private fun diagLine(): String {
        val st = when (player.playbackState) { Player.STATE_BUFFERING -> L("טוען"); Player.STATE_READY -> L("מוכן"); Player.STATE_IDLE -> L("ממתין"); else -> L("הסתיים") }
        val ahead = ((player.bufferedPosition - player.currentPosition).coerceAtLeast(0) / 100) / 10.0
        val v = player.videoFormat?.let { "${it.sampleMimeType?.substringAfter('/') ?: "?"} ${it.width}x${it.height}" } ?: "-"
        val a = player.audioFormat?.let { "${it.sampleMimeType?.substringAfter('/') ?: "?"} ${it.channelCount}ch" } ?: "-"
        val mb = "%.1f".format(loadedBytes / 1_048_576.0)
        return L("{0} · בבאפר {1} שנ' · הורדו {2}MB · וידאו {3} · שמע {4}", st, ahead, mb, v, a) +
            (if (PlayerHolder.compat) " · " + L("מצב תאימות") else "") + (ui.error?.let { " · $it" } ?: "")
    }

    @Volatile private var loadedBytes = 0L
    private val loadCounter = object : androidx.media3.exoplayer.analytics.AnalyticsListener {
        override fun onLoadCompleted(t: androidx.media3.exoplayer.analytics.AnalyticsListener.EventTime,
            l: androidx.media3.exoplayer.source.LoadEventInfo, m: androidx.media3.exoplayer.source.MediaLoadData) { loadedBytes += l.bytesLoaded }
        override fun onLoadCanceled(t: androidx.media3.exoplayer.analytics.AnalyticsListener.EventTime,
            l: androidx.media3.exoplayer.source.LoadEventInfo, m: androidx.media3.exoplayer.source.MediaLoadData) { loadedBytes += l.bytesLoaded }
    }

    /** שומר על ההתחלה: אם המיקום לא זז 10 שניות בזמן שיש כבר נתונים בבאפר – הבעיה במפענח/שמע ולא ברשת */
    private fun watchStart() {
        startWatch?.cancel()
        startWatch = lifecycleScope.launch {
            var last = -1L; var still = 0
            val t0 = System.currentTimeMillis()
            ui.diag = null
            repeat(25) {
                delay(2000)
                // עדיין לא התחיל אחרי 10 שניות – מציגים מה קורה (במקום מסך שחור בלי הסבר)
                if (System.currentTimeMillis() - t0 >= 10_000 && player.currentPosition < 1500 + (if (lastGoodPos > 0) lastGoodPos else 0)) ui.diag = diagLine()
                else if (player.isPlaying) ui.diag = null
                if (!player.playWhenReady || ui.casting) { still = 0; return@repeat }
                val p = player.currentPosition
                val ahead = player.bufferedPosition - p
                // "מוכן לנגן" אבל הזמן לא זז, או באפר מלא (10+ שנ') והזמן לא זז – תקיעה של מפענח/שמע, לא רשת איטית
                val stuck = player.playbackState == Player.STATE_READY || ahead > 10_000
                still = if (last >= 0 && kotlin.math.abs(p - last) < 300 && stuck) still + 2 else 0
                last = p
                if (still >= 10) { switchToCompat(); return@launch }
            }
        }
    }

    /** מעבר Wi-Fi ⇄ סים כשה-Wi-Fi לא עובד (ראה CellFallback) */
    private val cell by lazy { CellFallback(this) { runOnUiThread { onNetSwitched() } } }

    private fun onNetSwitched() {
        if (!ui.isLive && player.currentPosition > 0) lastGoodPos = player.currentPosition
        player.stop()
        ui.errorActions = false; ui.error = L("מתחבר מחדש…")
        lifecycleScope.launch { delay(600); retry = 0; limitRetry = 0; reload() }
    }

    private fun reloadQuiet() {
        if (!ui.isLive && player.currentPosition > 0) lastGoodPos = player.currentPosition
        runCatching { com.tbm.iptv.data.Http.client.connectionPool.evictAll() }
        reload()
    }
    private var netCb: android.net.ConnectivityManager.NetworkCallback? = null
    private var netReady = false

    /** מעבר רשת (Wi-Fi ⇄ סלולר): סוגר חיבורים ישנים ומתחבר מחדש מאותו מקום */
    private fun watchNetwork() {
        val cm = getSystemService(CONNECTIVITY_SERVICE) as android.net.ConnectivityManager
        val cb = object : android.net.ConnectivityManager.NetworkCallback() {
            override fun onLost(network: android.net.Network) {
                runCatching { com.tbm.iptv.data.Http.client.connectionPool.evictAll() }
            }
            override fun onAvailable(network: android.net.Network) {
                runOnUiThread {
                    // הקריאה הראשונה היא הרשת הנוכחית – לא מעבר
                    if (!netReady) { netReady = true; return@runOnUiThread }
                    val stuck = player.playbackState == Player.STATE_BUFFERING || player.playerError != null || ui.error != null
                    if (stuck || player.playWhenReady) {
                        // סוגרים קודם את החיבור הישן (מהרשת הקודמת) ורק אז מתחברים מהחדשה –
                        // אחרת הספק רואה שני חיבורים מ-IP שונים ודוחה (HTTP 458/460)
                        if (!ui.isLive && player.currentPosition > 0) lastGoodPos = player.currentPosition
                        player.stop()
                        runCatching { com.tbm.iptv.data.Http.client.connectionPool.evictAll() }
                        ui.errorActions = false; ui.error = L("מתחבר מחדש…")
                        lifecycleScope.launch { delay(3000); retry = 0; limitRetry = 0; reload() }
                    }
                }
            }
        }
        runCatching { cm.registerDefaultNetworkCallback(cb); netCb = cb }
        // על הסים: כל 30 שניות בודקים אם ה-Wi-Fi חזר לעבוד (אחרי 5 דקות לפחות) – חוזרים אליו לחסוך בחבילה
        lifecycleScope.launch { while (true) { delay(30_000); if (cell.onCell && player.isPlaying) cell.maybeReturnToWifi() } }
    }

    /** מיקום אחרון תקין – לחזרה אחרי ניתוק */
    private var lastGoodPos = 0L

    private fun httpCode(e: Throwable?): Int? {
        var c: Throwable? = e
        while (c != null) {
            if (c is androidx.media3.datasource.HttpDataSource.InvalidResponseCodeException) return c.responseCode
            c = c.cause
        }
        return null
    }

    private fun handleError(e: PlaybackException) {
        val item = current ?: return
        val live = item.kind == Kind.LIVE && !item.isCatchup
        // צפייה לאחור שנכשלה – מנסים מיד את הפורמט הבא שהספק אולי תומך בו
        if (item.isCatchup && player.currentPosition <= 0) {
            val nxt = com.tbm.iptv.data.Catchup.next(item.url)
            if (nxt != null) {
                val it2 = item.copy(url = nxt)
                current = it2; ui.item = it2
                ui.errorActions = false
                ui.error = L("מנסה פורמט צפייה לאחור נוסף…")
                player.setMediaItem(PlayerFactory.mediaItem(nxt, it2.title))
                player.prepare(); player.play()
                return
            }
        }
        if (!live && player.currentPosition > 0) lastGoodPos = player.currentPosition
        // שגיאת מפענח / שמע (למשל סוג שמע שהסטרימר או הרסיבר לא מסתדרים איתו) – מנסים פעם אחת במצב תאימות
        val codecErr = e.errorCode in setOf(
            PlaybackException.ERROR_CODE_DECODER_INIT_FAILED, PlaybackException.ERROR_CODE_DECODER_QUERY_FAILED,
            PlaybackException.ERROR_CODE_DECODING_FAILED, PlaybackException.ERROR_CODE_DECODING_FORMAT_EXCEEDS_CAPABILITIES,
            PlaybackException.ERROR_CODE_DECODING_FORMAT_UNSUPPORTED, PlaybackException.ERROR_CODE_AUDIO_TRACK_INIT_FAILED,
            PlaybackException.ERROR_CODE_AUDIO_TRACK_WRITE_FAILED)
        if (codecErr && switchToCompat()) return
        // אין רשת כרגע – לא "שורפים" ניסיונות; כשהרשת תחזור (onAvailable) הניגון יתחדש לבד
        val hasNet = runCatching {
            val cm = getSystemService(CONNECTIVITY_SERVICE) as android.net.ConnectivityManager
            cm.activeNetwork != null
        }.getOrDefault(true)
        if (!hasNet) { ui.errorActions = false; ui.error = L("מתחבר מחדש…"); netReady = true; return }
        val code0 = httpCode(e)
        // שגיאת רשת (לא תשובה מהספק) בזמן שמחוברים ל-Wi-Fi – מנסים גם דרך הסים
        if (code0 == null && cell.onWifi()) cell.switchToCell()
        // הספק עדיין מחזיק את החיבור הקודם (מעבר רשת / מכשיר אחר) – מחכים יותר זמן עד שישחרר
        if (code0 == 429 || code0 == 509 || (code0 != null && code0 in 456..463) || (code0 == 403 && retry < 4)) {
            // הספק משחרר חיבור ישן (מהרשת הקודמת) רק אחרי זמן מה – מנסים בשקט עד כ-4 דקות
            val waits = longArrayOf(3, 5, 8, 10, 15, 20, 25, 30, 30, 30, 30, 30)
            if (limitRetry < waits.size) {
                val w = waits[limitRetry++]
                ui.errorActions = false
                ui.error = L("הספק עדיין מחזיק את החיבור הקודם – מנסה שוב בעוד {0} שנ' ({1}/{2})", w, limitRetry, waits.size)
                runCatching { com.tbm.iptv.data.Http.client.connectionPool.evictAll() }
                lifecycleScope.launch { delay(w * 1000); reload() }
                return
            }
        }
        // Plex: הכתובת של השרת אולי השתנתה (בית / חוץ / relay) – מחפשים כתובת שעונה ומחליפים את הקישור
        if (item.url.contains("/library/parts/") && retry < 2) {
            retry++
            ui.errorActions = false; ui.error = L("מתחבר מחדש לשרת Plex…")
            lifecycleScope.launch {
                val nu = kotlinx.coroutines.withContext(kotlinx.coroutines.Dispatchers.IO) { com.tbm.iptv.data.Plex.refreshServer(); com.tbm.iptv.data.Plex.fixUrl(item.url) }
                val it2 = item.copy(url = nu); current = it2; ui.item = it2
                player.setMediaItem(PlayerFactory.mediaItem(nu, it2.title))
                if (lastGoodPos > 0) player.seekTo(lastGoodPos)
                player.prepare(); player.play()
            }
            return
        }
        val max = if (live) 8 else 8
        if (retry < max) {
            retry++
            ui.errorActions = false
            ui.error = L("מתחבר מחדש…")
            // סרט/פרק שנתקע שוב ושוב באותה נקודה (קטע פגום אצל הספק / ניתוק קבוע) – מדלגים קצת קדימה
            if (!live && retry >= 4 && lastGoodPos > 0) {
                val skip = if (retry < 6) 10_000L else 30_000L
                lastGoodPos += skip
                ui.error = L("מדלג על קטע שלא נטען ({0} שנ')…", skip / 1000)
            }
            runCatching { com.tbm.iptv.data.Http.client.connectionPool.evictAll() }
            lifecycleScope.launch {
                delay(minOf(2000L * retry, 10_000L))
                reload()
            }
            return
        }
        val code = httpCode(e)
        val why = when (code) {
            401, 403 -> L("הספק דחה את הבקשה (מנוי, הרשאה או יותר מדי חיבורים)")
            404 -> L("הקובץ לא נמצא אצל הספק")
            429, 509, in 456..463 -> L("יותר מדי חיבורים פעילים לחשבון – סגור צפייה במכשיר אחר, או המתן דקה אחרי מעבר רשת")
            in 500..599 -> L("שגיאת שרת אצל הספק – נסה שוב בעוד רגע")
            null -> if (e.errorCode in 2000..2999) L("החיבור לשרת של הספק נותק שוב ושוב – נסה שוב, או בחר מקור אחר לסרט") + " (${e.errorCodeName})" else e.errorCodeName
            else -> e.errorCodeName
        }
        ui.error = L("שגיאת ניגון: {0}", why + (code?.let { " (HTTP $it)" } ?: ""))
        ui.errorActions = true
    }

    /** טוען מחדש את הזרם מהמקום שבו נעצר (VOD) או מהשידור החי */
    private fun reload() {
        val item = current ?: return
        val live = item.kind == Kind.LIVE && !item.isCatchup
        if (live) player.seekToDefaultPosition() else if (lastGoodPos > 0) player.seekTo(lastGoodPos)
        player.prepare(); player.play()
    }

    /** מתחיל את הפרק / הסרט מההתחלה (גם כשנתקע באמצע) */
    fun restartFromBeginning() {
        lastGoodPos = 0L; retry = 0; ui.error = null; ui.errorActions = false
        current?.let { Prefs.removeResume(it.key) }
        runCatching { com.tbm.iptv.data.Http.client.connectionPool.evictAll() }
        player.seekTo(0)
        player.prepare(); player.play()
        toast(L("מתחיל מההתחלה"))
    }

    /** כפתור "נסה שוב" / "רענן" */
    fun retryNow() {
        if (player.currentPosition > 0 && !(ui.isLive)) lastGoodPos = player.currentPosition
        retry = 0; ui.error = null; ui.errorActions = false
        reload()
        toast(L("טוען מחדש…"))
    }

    private fun saveProgress() {
        val item = current ?: return
        if (item.kind == Kind.LIVE || item.isCatchup || com.tbm.iptv.data.LocalMedia.isRecording(item)) return
        val dur = player.duration
        val pos = player.currentPosition
        if (dur > 0 && pos > 5_000) Prefs.saveResume(item, pos, dur)
    }

    private var autoCount = 0

    /** הערוץ (Channel) של הפריט הנוכחי – ל-EPG ול-catch-up */
    fun currentChannel(): com.tbm.iptv.data.Channel? {
        val q = Repo.queue.getOrNull(Repo.queueIndex) ?: return null
        return Repo.content?.live?.firstOrNull { it.key == q.key }
    }

    /** צפייה בתוכנית שכבר שודרה, בלי לעזוב את הערוץ */
    private var lastCu: Triple<com.tbm.iptv.data.Channel, com.tbm.iptv.data.EpgEntry, Boolean>? = null

    /** הפעלה מחדש של אותה תוכנית מהארכיון (אחרי תיקון זמן) */
    fun replayCatchup() { lastCu?.let { (c, e, f) -> playCatchup(c, e, f) } }

    fun playCatchup(c: com.tbm.iptv.data.Channel, e: com.tbm.iptv.data.EpgEntry, force: Boolean = false) {
        lastCu = Triple(c, e, force)
        val url = com.tbm.iptv.data.Catchup.url(Prefs.activePlaylist(), c, e.start, e.end, force)
        if (url == null) { toast(L("הערוץ לא תומך בצפייה לאחור")); return }
        val it = PlayItem("cu:${c.key}:${e.start}", "${c.name} · ${e.title}", url, Kind.LIVE,
            c.logo, epgId = c.epgId, channelName = c.name, isCatchup = true)
        current = it
        ui.item = it
        ui.title = it.title
        ui.isLive = false
        ui.inCatchup = true
        ui.showGuide = false
        ui.error = null
        player.setMediaItem(PlayerFactory.mediaItem(url, it.title))
        player.prepare(); player.play()
        toast(L("צפייה לאחור: {0}", e.title))
    }

    /** חזרה לשידור חי מצפייה לאחור */
    fun backToLive() { ui.inCatchup = false; playIndex(Repo.queueIndex) }

    /** המשך אחרי "עדיין צופה?" */
    fun continueWatching() { ui.stillWatching = false; autoCount = 0; next() }

    /** פעולת משתמש (לא אוטומטית) – מאפס מונה "עדיין צופה?" */
    fun touched() { ui.touchedAt = System.currentTimeMillis(); autoCount = 0 }

    fun applyOrientation() {
        requestedOrientation = if (ui.landscape) android.content.pm.ActivityInfo.SCREEN_ORIENTATION_SENSOR_LANDSCAPE
        else android.content.pm.ActivityInfo.SCREEN_ORIENTATION_UNSPECIFIED
    }

    fun toggleRotate() {
        ui.landscape = !ui.landscape
        Prefs.setBool("player_landscape", ui.landscape)
        applyOrientation()
    }

    /**
     * החזרה אחורה בשידור חי: עוברים לארכיון של הספק מתחילת התוכנית הנוכחית (עד שעתיים אחורה)
     * וקופצים לנקודה ms לפני עכשיו. "חזרה לשידור חי" מחזיר לשידור.
     */
    fun liveRewind(ms: Long) {
        val c = currentChannel() ?: run { toast(L("לא ניתן להחזיר אחורה בערוץ הזה")); return }
        val p = Prefs.activePlaylist()
        val now = System.currentTimeMillis()
        val cur = com.tbm.iptv.data.Epg.nowNext(c.epgId, c.name, now).first
        val start = maxOf(cur?.start?.takeIf { now - it > ms + 60_000 } ?: (now - 2 * 3_600_000L), now - 2 * 3_600_000L)
        val url = com.tbm.iptv.data.Catchup.url(p, c, start, now + 3 * 3_600_000L, force = true)
            ?: run { toast(L("הספק לא מאפשר להחזיר אחורה בערוץ הזה")); return }
        val it = PlayItem("cu:${c.key}:$start", c.name + (cur?.let { " · " + it.title } ?: ""), url, Kind.LIVE,
            c.logo, epgId = c.epgId, channelName = c.name, isCatchup = true)
        current = it; ui.item = it; ui.title = it.title
        ui.isLive = false; ui.inCatchup = true; ui.error = null
        lastCu = cur?.let { e -> Triple(c, e, true) }
        val target = (now - start - ms).coerceAtLeast(0)
        player.setMediaItem(PlayerFactory.mediaItem(url, it.title), target)
        player.prepare(); player.play()
        toast(L("⏪ חזרה אחורה – \"חזרה לשידור חי\" מחזיר לשידור"))
    }

    /** "מההתחלה" בשידור חי: התוכנית שרצה עכשיו מתחילתה (דרך הארכיון של הספק); בארכיון – חזרה לתחילת התוכנית */
    fun startOverProgram() {
        if (ui.inCatchup) { player.seekTo(0); return }
        val c = currentChannel() ?: run { toast(L("לא ניתן להתחיל מההתחלה בערוץ הזה")); return }
        val p = Prefs.activePlaylist()
        val now = System.currentTimeMillis()
        val cur = com.tbm.iptv.data.Epg.nowNext(c.epgId, c.name, now).first
            ?: run { liveRewind(30 * 60_000L); return }   // אין לוח שידורים – חצי שעה אחורה
        val url = com.tbm.iptv.data.Catchup.url(p, c, cur.start, cur.end, force = true)
            ?: run { toast(L("הספק לא מאפשר צפייה מההתחלה בערוץ הזה")); return }
        val it = PlayItem("cu:${c.key}:${cur.start}", c.name + " · " + cur.title, url, Kind.LIVE,
            c.logo, epgId = c.epgId, channelName = c.name, isCatchup = true)
        current = it; ui.item = it; ui.title = it.title
        ui.isLive = false; ui.inCatchup = true; ui.error = null
        lastCu = Triple(c, cur, true)
        player.setMediaItem(PlayerFactory.mediaItem(url, it.title), 0)
        player.prepare(); player.play()
        toast(L("⏮ \"{0}\" מההתחלה – \"חזרה לשידור חי\" מחזיר לשידור", cur.title))
    }

    fun seekBy(ms: Long) {
        if (ui.isLive) { if (ms < 0) liveRewind(-ms); return }
        val d = player.duration
        var p = player.currentPosition + ms
        if (d > 0) p = p.coerceAtMost(d - 1000)
        player.seekTo(p.coerceAtLeast(0))
    }

    fun togglePlay() { if (player.isPlaying) player.pause() else player.play() }

    fun setSpeed(s: Float) {
        ui.speed = s
        player.setPlaybackSpeed(s)
    }

    fun cycleSpeed() {
        val steps = listOf(0.75f, 1f, 1.25f, 1.5f, 2f)
        setSpeed(steps[(steps.indexOf(ui.speed).coerceAtLeast(0) + 1) % steps.size])
        toast(L("מהירות: {0}×", ui.speed))
    }

    /** לחיצה ארוכה = 2× זמני, כמו ביוטיוב */
    fun boost(on: Boolean) {
        if (ui.isLive) return
        ui.boosting = on
        player.setPlaybackSpeed(if (on) 2f else ui.speed)
    }

    fun selectAudio(e: EmbeddedSub) {
        val g = player.currentTracks.groups.getOrNull(e.groupIndex) ?: return
        player.trackSelectionParameters = player.trackSelectionParameters.buildUpon()
            .setOverrideForType(androidx.media3.common.TrackSelectionOverride(g.mediaTrackGroup, 0))
            .build()
        toast(L("שמע: {0}", e.name))
    }

    /** בהירות: שינוי יחסי (-1..1) */
    fun adjustBrightness(delta: Float) {
        val lp = window.attributes
        val cur = if (lp.screenBrightness < 0) 0.5f else lp.screenBrightness
        lp.screenBrightness = (cur + delta).coerceIn(0.02f, 1f)
        window.attributes = lp
        ui.gesture = "🔆 ${(lp.screenBrightness * 100).toInt()}%"
    }

    private var volAcc = 0f
    fun adjustVolume(delta: Float) {
        val am = getSystemService(AUDIO_SERVICE) as android.media.AudioManager
        val max = am.getStreamMaxVolume(android.media.AudioManager.STREAM_MUSIC)
        volAcc += delta * max
        val steps = volAcc.toInt()
        if (steps != 0) {
            volAcc -= steps
            val v = (am.getStreamVolume(android.media.AudioManager.STREAM_MUSIC) + steps).coerceIn(0, max)
            am.setStreamVolume(android.media.AudioManager.STREAM_MUSIC, v, 0)
        }
        val v = am.getStreamVolume(android.media.AudioManager.STREAM_MUSIC)
        ui.gesture = "🔊 ${v * 100 / max.coerceAtLeast(1)}%"
    }

    fun brightnessLevel(): Float = window.attributes.screenBrightness.let { if (it < 0) 0.5f else it }
    fun setBrightnessLevel(f: Float) {
        val lp = window.attributes; lp.screenBrightness = f.coerceIn(0.02f, 1f); window.attributes = lp; touched()
    }
    fun volumeLevel(): Float {
        val am = getSystemService(AUDIO_SERVICE) as android.media.AudioManager
        val max = am.getStreamMaxVolume(android.media.AudioManager.STREAM_MUSIC).coerceAtLeast(1)
        return am.getStreamVolume(android.media.AudioManager.STREAM_MUSIC).toFloat() / max
    }
    fun setVolumeLevel(f: Float) {
        val am = getSystemService(AUDIO_SERVICE) as android.media.AudioManager
        val max = am.getStreamMaxVolume(android.media.AudioManager.STREAM_MUSIC)
        val v = Math.round(f.coerceIn(0f, 1f) * max)
        if (v != am.getStreamVolume(android.media.AudioManager.STREAM_MUSIC)) am.setStreamVolume(android.media.AudioManager.STREAM_MUSIC, v, 0)
        touched()
    }

    fun setResize(m: Int) { ui.resize = m }

    /** מעבר לנגן חיצוני (VLC/MX) מהמיקום הנוכחי, עם הכתובית שנטענה */
    fun openExternal() {
        val item = current ?: return
        val pos = if (ui.isLive) 0L else player.currentPosition
        if (ExternalPlayer.open(this, item, subFile, pos)) { player.pause(); exit() }
    }

    fun cycleResize() {
        ui.resize = when (ui.resize) {
            AspectRatioFrameLayout.RESIZE_MODE_FIT -> AspectRatioFrameLayout.RESIZE_MODE_ZOOM
            AspectRatioFrameLayout.RESIZE_MODE_ZOOM -> AspectRatioFrameLayout.RESIZE_MODE_FILL
            else -> AspectRatioFrameLayout.RESIZE_MODE_FIT
        }
        toast(
            when (ui.resize) {
                AspectRatioFrameLayout.RESIZE_MODE_ZOOM -> L("תצוגה: זום (מילוי עם חיתוך)")
                AspectRatioFrameLayout.RESIZE_MODE_FILL -> L("תצוגה: מתיחה למסך מלא")
                else -> L("תצוגה: מקורית")
            }
        )
    }

    // ------------------------------------------------------------------ טיימר שינה
    fun cycleSleep() {
        val steps = listOf(0, 15, 30, 60, 90, 120)
        setSleep(steps[(steps.indexOf(ui.sleepMin) + 1) % steps.size])
    }

    fun setSleep(min: Int) {
        ui.sleepMin = min
        sleepJob?.cancel()
        if (ui.sleepMin > 0) {
            sleepJob = lifecycleScope.launch {
                delay(ui.sleepMin * 60_000L)
                player.pause(); finish()
            }
            toast(L("טיימר שינה: {0} דקות", ui.sleepMin))
        } else toast(L("טיימר שינה כבוי"))
    }

    // ------------------------------------------------------------------ הקלטה
    /** כתובת השידור החי של הערוץ הנוכחי (גם כשצופים מתוך הקלטה) */
    fun liveUrl(): String? = Repo.queue.getOrNull(Repo.queueIndex)?.url

    /** לחיצה על ⏺: מתחיל להקליט מיד (עד סוף התוכנית / ברירת מחדל), ואז פותח חלון אפשרויות */
    fun startRecording() {
        val item = Repo.queue.getOrNull(Repo.queueIndex) ?: return
        if (RecordingService.activeFor(item.url) != null) { ui.showRecord = true; return }
        val now = System.currentTimeMillis()
        val prog = Epg.nowNext(item.epgId, item.channelName).first
        val end = if (prog != null && prog.end > now + 60_000) prog.end + 5 * 60_000L else now + Prefs.recDefaultMin * 60_000L
        val title = item.channelName ?: item.title
        val path = RecordingService.start(this, (prog?.let { "$title - ${it.title}" } ?: title), item.url, end - now)
        toast(L("⏺ ההקלטה התחילה – עד {0}", com.tbm.iptv.ui.fmtTime(end)))
        ui.showRecord = true
        if (Prefs.recWatchFromFile && !ui.casting) lifecycleScope.launch {
            // ממתינים שיצטברו נתונים ואז עוברים לצפייה מתוך ההקלטה – חיבור אחד בלבד לספק
            val f = java.io.File(path)
            var waited = 0
            while (f.length() < 400_000 && waited < 15_000 && RecordingService.isRecordingFile(path)) {
                delay(300); waited += 300
            }
            if (f.length() > 50_000) playFromRecording(path)
        }
    }

    private fun playFromRecording(path: String) {
        val f = java.io.File(path)
        val src = androidx.media3.exoplayer.source.ProgressiveMediaSource.Factory(
            GrowingFileDataSource.Factory(f) { RecordingService.isRecordingFile(path) }
        ).createMediaSource(androidx.media3.common.MediaItem.fromUri(android.net.Uri.fromFile(f)))
        player.setMediaSource(src)
        player.prepare(); player.play()
        ui.fromRecording = true
        ui.error = null
        toast(L("צופה מתוך ההקלטה – אפשר להשהות"))
    }

    fun stopRecording() {
        val url = liveUrl() ?: return
        val r = RecordingService.activeFor(url) ?: return
        RecordingService.stop(this, r.id)
        toast(L("ההקלטה נעצרה ונשמרה"))
        ui.showRecord = false
        if (ui.fromRecording) { ui.fromRecording = false; playIndex(Repo.queueIndex) }
    }

    fun setRecordingEnd(endAt: Long) {
        val url = liveUrl() ?: return
        val r = RecordingService.activeFor(url) ?: return
        RecordingService.setEnd(r.id, endAt)
        toast(L("ההקלטה תסתיים ב-{0}", com.tbm.iptv.ui.fmtTime(endAt)))
    }

    // ------------------------------------------------------------------ Chromecast
    private fun setupCast() {
        val cc = runCatching {
            @Suppress("DEPRECATION")
            CastContext.getSharedInstance(this)
        }.getOrNull() ?: return
        ui.castAvailable = true
        castPlayer = runCatching { CastPlayer(cc) }.getOrNull()?.apply {
            setSessionAvailabilityListener(object : SessionAvailabilityListener {
                override fun onCastSessionAvailable() = toCast()
                override fun onCastSessionUnavailable() = toLocal()
            })
        }
        if (castPlayer?.isCastSessionAvailable == true) ui.casting = true
    }

    private fun toCast() {
        val cp = castPlayer ?: return
        val item = current ?: return
        val pos = if (ui.isLive) 0L else player.currentPosition
        player.pause()
        cp.setMediaItem(PlayerFactory.castItem(item.url, item.title), pos)
        cp.prepare(); cp.play()
        playerView?.player = cp
        ui.casting = true
        toast(L("משדר לטלוויזיה…"))
    }

    private fun toLocal() {
        val cp = castPlayer
        val pos = cp?.currentPosition ?: 0L
        ui.casting = false
        playerView?.player = player
        if (!ui.isLive && pos > 0) player.seekTo(pos)
        player.play()
    }

    // ------------------------------------------------------------------ זפזופ במספרים
    fun zapDigit(d: Int) {
        if (ui.zapDigits.length >= 5) return
        ui.zapDigits += d.toString()
        zapJob?.cancel()
        zapJob = lifecycleScope.launch {
            delay(1500)
            val n = ui.zapDigits.toIntOrNull() ?: 0
            ui.zapDigits = ""
            if (n in 1..Repo.queue.size) playIndex(n - 1) else toast(L("אין ערוץ {0}", n))
        }
    }

    // ------------------------------------------------------------------ כתוביות
    /** חיפוש לפי שם שהמשתמש הקליד */
    fun searchManual(title: String) {
        val item = current ?: return
        if (title.isBlank()) return
        subJob?.cancel()
        lifecycleScope.launch {
            ui.subSearching = true
            subQuery = runCatching { SubtitleManager.buildQueryFor(title, item) }.getOrNull()
            searchSubtitles(auto = false)
        }
    }

    /** השם שנשלח לחיפוש – מוצג בתיבת החיפוש */
    fun currentQueryTitle(): String = subQuery?.title ?: com.tbm.iptv.data.TitleParser.parse(
        current?.seriesName ?: current?.title ?: "").title

    fun searchSubtitles(auto: Boolean) {
        val item = current ?: return
        subJob?.cancel()
        subJob = lifecycleScope.launch {
            ui.subSearching = true
            ui.subResults = emptyList()
            ui.subErrors = emptyList()
            try {
                val q0 = subQuery ?: SubtitleManager.buildQuery(item).also { subQuery = it }
                // פרטי הגרסה של הקובץ (רזולוציה, קידוד, קצב פריימים, שם הגרסה מתוך הקובץ) – להתאמה מדויקת יותר של הכתובית
                if (auto && player.videoFormat == null) { var w = 0; while (player.videoFormat == null && w++ < 10) delay(500) }
                val q = q0.copy(original = q0.original + " " + releaseHints())
                if (SubtitleManager.providers.none { it.enabled() }) {
                    ui.subErrors = listOf(L("אין אתר כתוביות פעיל – הוסף מפתחות בהגדרות"))
                    if (auto && ui.embedded.none { isHebrewTrack(it) }) offerEmbeddedMt()
                    return@launch
                }
                val (results, errors) = SubtitleManager.searchAll(q)
                ui.subResults = results
                ui.subErrors = errors
                if (auto) {
                    // יש כתובית עברית מובנית בקובץ – עדיפה על הורדה
                    ui.embedded.firstOrNull { isHebrewTrack(it) }?.let { he ->
                        if (subFile == null) { if (!he.selected) selectEmbedded(he); return@launch }
                    }
                    val best = SubtitleManager.pickBest(results)
                    when {
                        // אין עברית באתרים ואין אנגלית לתרגם – אבל יש כתובית אנגלית בתוך הקובץ
                        (best == null || best.lang != "he") && offerEmbeddedMt() -> Unit
                        best == null -> toast(L("לא נמצאו כתוביות אוטומטית"))
                        best.provider.startsWith(SubtitleManager.MT_NAME) && Prefs.str("mt_mode", "ask") == "ask" ->
                            ui.mtOffer = best
                        else -> applySubtitle(best, checkFit = true)
                    }
                }
            } catch (e: Exception) {
                if (e !is kotlinx.coroutines.CancellationException)
                    ui.subErrors = listOf(e.message ?: e.javaClass.simpleName)
            } finally {
                ui.subSearching = false
            }
        }
    }

    /** פרטי הקובץ שמתנגן, כמילים להשוואה לשמות הגרסאות של הכתוביות */
    private fun releaseHints(): String {
        val t = ArrayList<String>()
        runCatching { player.mediaMetadata.title?.toString()?.let { t += it } }
        runCatching { player.mediaMetadata.displayTitle?.toString()?.let { t += it } }
        val vf = runCatching { player.videoFormat }.getOrNull()
        if (vf != null) {
            val h = vf.height
            t += when { h >= 2000 -> "2160p 4k uhd"; h >= 1000 -> "1080p"; h >= 700 -> "720p"; h > 0 -> "480p sd"; else -> "" }
            when {
                vf.sampleMimeType?.contains("hevc") == true -> t += "x265 hevc h265"
                vf.sampleMimeType?.contains("avc") == true -> t += "x264 h264 avc"
                vf.sampleMimeType?.contains("av01") == true -> t += "av1"
            }
        }
        current?.url?.substringAfterLast('/')?.substringBefore('?')?.let { t += it }
        return t.joinToString(" ")
    }

    /** האם הכתובית מתאימה לאורך הסרט (כתובית של גרסה אחרת לרוב ארוכה/קצרה בהרבה) */
    private suspend fun fitsDuration(sf: com.tbm.iptv.subs.SubtitleFile): Boolean {
        val dur = player.duration
        if (dur <= 20 * 60_000L || ui.isLive) return true
        // ניתוח הכתובית ברקע – לא לתקוע את המסך
        val last = kotlinx.coroutines.withContext(kotlinx.coroutines.Dispatchers.Default) { AutoSync.cues(sf.text).lastOrNull()?.second } ?: return true
        return last <= dur + 120_000 && last >= dur * 0.55
    }

    fun applySubtitle(first: SubResult, checkFit: Boolean = false) {
        val item = current ?: return
        lifecycleScope.launch {
            // הכתובית שנבחרה, ואחריה עד 4 חלופות באותה שפה למקרה שההורדה נכשלת (או, בבחירה אוטומטית, לא מתאימה לאורך הסרט)
            val candidates = listOf(first) + ui.subResults.filter { it !== first && it.lang == first.lang }.take(if (checkFit) 6 else 4)
            var lastErr: Exception? = null
            var misfit: com.tbm.iptv.subs.SubtitleFile? = null; var misfitR: SubResult? = null
            for (r in candidates) {
            toast(L("מוריד כתובית מ-{0}…", r.provider))
            try {
                val q = subQuery ?: SubtitleManager.buildQuery(item).also { subQuery = it }
                val sf = SubtitleManager.download(r, q)
                if (checkFit && !fitsDuration(sf)) { if (misfit == null) { misfit = sf; misfitR = r }; continue }
                stopLiveMt()
                subFile = sf
                ui.subOffset = 0; subScale = 1.0
                val label = "${r.provider} · ${langLabel(r.lang)}"
                ui.subLabel = label
                SubtitleManager.saveCache(item.key, sf, label)
                voice?.setLanguage(sf.lang)
                reloadWithSubtitle()
                toast(L("נטענה כתובית: {0}", label))
                // סנכרון אוטומטי ברקע לכל כתובית חיצונית שנטענת
                if (Prefs.bool("sub_autosync", true)) lifecycleScope.launch { delay(1500); smartSync(sf) }
                return@launch
            } catch (e: Exception) {
                if (e is kotlinx.coroutines.CancellationException) throw e
                lastErr = e
            }
            }
            // אף אחת לא התאימה לאורך הסרט – לוקחים את הראשונה שירדה (עדיף מכלום; אפשר להחליף ידנית)
            val mf = misfit; val mr = misfitR
            if (mf != null && mr != null) {
                subFile = mf; ui.subOffset = 0; subScale = 1.0
                val label = "${mr.provider} · ${langLabel(mr.lang)}"
                ui.subLabel = label
                SubtitleManager.saveCache(item.key, mf, label)
                voice?.setLanguage(mf.lang)
                reloadWithSubtitle()
                toast(L("נטענה כתובית: {0}", label))
                if (Prefs.bool("sub_autosync", true)) lifecycleScope.launch { delay(1500); smartSync(mf) }
                return@launch
            }
            toast(L("הורדת הכתובית נכשלה: {0}", lastErr?.message ?: ""))
        }
    }

    /** טעינת כתובית אנגלית במקום תרגום */
    // ------------------------------------------------------------------ תרגום מכונה חי לכתובית מובנית
    private val mtCache = java.util.concurrent.ConcurrentHashMap<String, String>()
    private var mtLast = ""

    /** כתובית אנגלית מובנית בקובץ – מציע (או מפעיל, לפי ההגדרה) תרגום לעברית. מחזיר true אם יש כזו */
    private fun offerEmbeddedMt(): Boolean {
        if (!Prefs.bool("machine_tr", true) || "he" !in Prefs.subLangs() || subFile != null) return false
        val en = ui.embedded.firstOrNull { langRank(it.lang) == 1 || Regex("(?i)english|אנגלית").containsMatchIn(it.name) }
            ?: ui.embedded.firstOrNull { it.lang.isNullOrBlank() } ?: return false
        if (Prefs.str("mt_mode", "ask") == "ask") ui.mtEmbOffer = en else startLiveMt(en)
        return true
    }

    fun startLiveMt(e: EmbeddedSub) {
        ui.mtEmbOffer = null; ui.mtOffer = null
        val g = player.currentTracks.groups.getOrNull(e.groupIndex) ?: return
        player.trackSelectionParameters = player.trackSelectionParameters.buildUpon()
            .setTrackTypeDisabled(C.TRACK_TYPE_TEXT, false)
            .setOverrideForType(androidx.media3.common.TrackSelectionOverride(g.mediaTrackGroup, 0))
            .build()
        ui.mtText = ""; mtLast = ""
        ui.mtLive = true
        ui.subLabel = L("תרגום מכונה") + " · " + e.name
        toast(L("מתרגם את הכתובית האנגלית לעברית"))
    }

    fun stopLiveMt() { ui.mtLive = false; ui.mtText = ""; ui.mtEmbOffer = null; mtLast = "" }

    private fun liveTranslate(t: String) {
        mtLast = t
        if (t.isBlank()) { ui.mtText = ""; return }
        mtCache[t]?.let { show(t, it); return }
        lifecycleScope.launch(kotlinx.coroutines.Dispatchers.IO) {
            val he = runCatching { com.tbm.iptv.subs.MachineTranslate.texts(listOf(t), "iw", "en").first() }.getOrNull() ?: return@launch
            mtCache[t] = he
            kotlinx.coroutines.withContext(kotlinx.coroutines.Dispatchers.Main) { show(t, he) }
        }
    }

    private fun show(src: String, he: String) {
        if (src != mtLast || !ui.mtLive) return
        ui.mtText = he
        if (ui.voiceOn) voice?.speak(he)
    }

    fun applyEnglishInstead() {
        ui.mtOffer = null
        ui.subResults.firstOrNull { it.lang == "en" }?.let { applySubtitle(it) } ?: toast(L("אין כתובית באנגלית"))
    }

    // ------------------------------------------------------------------ סנכרון אוטומטי לפי הקול
    private var subScale = 1.0
    private var syncJob: kotlinx.coroutines.Job? = null

    /** מקשיבים ~דקה וחצי לפס הקול ומיישרים את הכתוביות. manual = נלחץ ע"י המשתמש (מציג הודעות גם בכישלון) */
    /**
     * סנכרון אוטומטי חכם: כתובית לא באנגלית (למשל עברית) – קודם מיישרים לפי כתובית אנגלית שמתאימה לגרסה
     * (בלי לשמוע את הקול – עובד גם כשהקול עובר ישר לרסיבר). אם אין – לפי השמע.
     */
    private suspend fun smartSync(sf: com.tbm.iptv.subs.SubtitleFile) {
        if (subFile !== sf || ui.isLive) return
        if (!sf.lang.startsWith("en")) {
            val item = current ?: return
            val ok = runCatching {
                val q = subQuery ?: SubtitleManager.buildQuery(item).also { subQuery = it }
                val ens = ui.subResults.filter { it.lang.startsWith("en") }.take(2)
                val dur = player.duration
                for (r in ens) {
                    val en = runCatching { SubtitleManager.download(r, q) }.getOrNull() ?: continue
                    val res = kotlinx.coroutines.withContext(kotlinx.coroutines.Dispatchers.Default) {
                        val ref = AutoSync.cues(en.text)
                        // כתובית אנגלית של גרסה אחרת (אורך שונה מהסרט) – לא מתאימה כעוגן
                        if (dur > 20 * 60_000L && ref.isNotEmpty() && (ref.last().second > dur + 120_000 || ref.last().second < dur * 0.55)) null
                        else AutoSync.alignTo(ref, AutoSync.cues(SubtitleManager.shiftedText(sf, ui.subOffset, subScale)))
                    } ?: continue
                    if (subFile !== sf) return
                    if (abs(res.offsetMs) >= 250 || res.scale != 1.0) {
                        subScale *= res.scale
                        ui.subOffset = (ui.subOffset * res.scale).toLong() + res.offsetMs
                        reloadWithSubtitle()
                        toast(L("🎯 הכתוביות סונכרנו לפי הכתובית האנגלית ({0} שנ')", "%+.1f".format(ui.subOffset / 1000.0)))
                    }
                    return@runCatching true
                }
                false
            }.getOrDefault(false)
            if (ok) return
        }
        startAutoSync(false)
    }

    fun startAutoSync(manual: Boolean) {
        val sf = subFile ?: run { if (manual) toast(L("לא נטענה כתובית")); return }
        if (ui.isLive) return
        val off = ui.subOffset; val sc = subScale
        syncJob?.cancel()
        // ניתוח הכתובית ברקע (בסטרימר זה לקח 1.5–2 שניות ותקע את המסך)
        syncJob = lifecycleScope.launch {
            val cues = kotlinx.coroutines.withContext(kotlinx.coroutines.Dispatchers.Default) { AutoSync.cues(SubtitleManager.shiftedText(sf, off, sc)) }
            startAutoSyncWith(sf, cues, manual)
        }
    }

    private fun startAutoSyncWith(sf: com.tbm.iptv.subs.SubtitleFile, cues: List<Pair<Long, Long>>, manual: Boolean) {
        if (subFile !== sf) return
        if (cues.size < 5) { if (manual) toast(L("לא ניתן לסנכרן את הכתובית הזו")); return }
        val pos = player.currentPosition
        AudioTap.arm(pos)
        player.seekTo(pos)        // זרם חדש מנקודה ידועה – כך יודעים בדיוק איזה רגע בסרט כל דגימה
        ui.syncStatus = L("🎧 מקשיב לפס הקול לסנכרון הכתוביות…")
        syncJob = lifecycleScope.launch {
            // 15 שניות מספיקות (עם בדיקת ביטחון); פחות זמן "האזנה"
            val target = 15_000L
            var waited = 0
            while (AudioTap.collectedMs < target) {
                delay(1000); waited++
                // התקדמות גלויה – כדי שיהיה ברור שהקול באמת נקלט
                ui.syncStatus = L("🎧 מקשיב… {0}/{1} שנ'", AudioTap.collectedMs / 1000, target / 1000)
                // 10 שניות של ניגון בלי שום קול שנקלט = הקול לא עובר דרך האפליקציה (למשל ישירות למגבר)
                val noAudio = waited >= 10 && AudioTap.collectedMs == 0L && player.isPlaying
                if (AudioTap.noPcm || noAudio) {
                    AudioTap.stop(); ui.syncStatus = null
                    if (manual) toast(L("לא מתקבל קול לניתוח – כנראה הקול עובר ישירות למגבר/מקרן קול. אפשר לכוון ידנית ב-±0.5"))
                    return@launch
                }
                if (AudioTap.aborted) {
                    if (AudioTap.collectedMs >= 10_000) break
                    ui.syncStatus = null; if (manual) toast(L("הסנכרון הופסק בגלל קפיצה בסרט – נסה שוב")); return@launch
                }
                if (waited > 40) break
            }
            AudioTap.stop()
            val (base, db) = AudioTap.snapshot()
            val res = kotlinx.coroutines.withContext(kotlinx.coroutines.Dispatchers.Default) { AutoSync.solve(base, db, cues) }
            ui.syncStatus = null
            if (res == null) { if (manual) toast(L("לא הצלחתי לזהות התאמה בטוחה – אפשר לכוון ידנית ב-±0.5")); return@launch }
            if (abs(res.offsetMs) < 250 && res.scale == 1.0) { if (manual) toast(L("הכתוביות כבר מסונכרנות ✓")); return@launch }
            // ההזזה החדשה מוחלת על הזמנים הנוכחיים: t' = (t·s0 + o0)·s + o
            subScale *= res.scale
            ui.subOffset = (ui.subOffset * res.scale).toLong() + res.offsetMs
            reloadWithSubtitle()
            toast(L("🎯 הכתוביות סונכרנו לפי הקול ({0} שנ'){1}", "%+.1f".format(ui.subOffset / 1000.0),
                if (subScale != 1.0) L(" + תיקון קצב") else ""))
        }
    }

    fun shiftSubtitle(deltaMs: Long) {
        if (subFile == null) { toast(L("לא נטענה כתובית")); return }
        ui.subOffset += deltaMs
        reloadWithSubtitle()
        toast(L("סנכרון כתוביות: %+.1f שניות").format(ui.subOffset / 1000.0))
    }

    /** בחירת כתובית מובנת מהקובץ */
    fun selectEmbedded(e: EmbeddedSub) {
        stopLiveMt()
        val g = player.currentTracks.groups.getOrNull(e.groupIndex) ?: return
        player.trackSelectionParameters = player.trackSelectionParameters.buildUpon()
            .setTrackTypeDisabled(C.TRACK_TYPE_TEXT, false)
            .setOverrideForType(androidx.media3.common.TrackSelectionOverride(g.mediaTrackGroup, 0))
            .build()
        toast(L("נבחרה כתובית מובנת: {0}", e.name))
    }

    fun disableSubtitles() {
        stopLiveMt()
        subFile = null; ui.subLabel = null
        player.trackSelectionParameters = player.trackSelectionParameters.buildUpon()
            .clearOverridesOfType(C.TRACK_TYPE_TEXT)
            .setTrackTypeDisabled(C.TRACK_TYPE_TEXT, true).build()
        toast(L("הכתוביות כובו"))
    }

    private fun reloadWithSubtitle() {
        val item = current ?: return
        val sf = subFile ?: return
        val file = SubtitleManager.writeFile(sf, ui.subOffset, cacheDir, subScale)
        val pos = player.currentPosition
        val playing = player.playWhenReady
        player.setMediaItem(
            PlayerFactory.mediaItem(item.url, item.title, SubTrack(file, sf.mime, sf.lang, ui.subLabel ?: sf.lang)),
            pos,
        )
        player.trackSelectionParameters = player.trackSelectionParameters.buildUpon()
            .clearOverridesOfType(C.TRACK_TYPE_TEXT)
            .setTrackTypeDisabled(C.TRACK_TYPE_TEXT, false)
            .setPreferredTextLanguage(sf.lang)
            .build()
        player.prepare()
        player.playWhenReady = playing
        startCast()
    }

    private var castJob: kotlinx.coroutines.Job? = null
    /** הבנת עלילה ודמויות (Gemini) – פעם אחת לכל כתובית, ברקע; בינתיים הקריינות עובדת במצב הרגיל */
    private fun startCast() {
        val item = current ?: return
        val sf = subFile ?: return
        if (!ui.voiceOn || !Characters.enabled || item.kind == Kind.LIVE) return
        val id = item.key + "|" + sf.text.length + "|" + sf.text.hashCode()
        castJob?.cancel()
        castJob = lifecycleScope.launch {
            val q = runCatching { subQuery ?: SubtitleManager.buildQuery(item) }.getOrNull()
            val title = q?.title?.ifBlank { null } ?: (item.seriesName ?: item.title)
            val ep = if (item.season != null && item.episode != null) "S%02dE%02d".format(item.season, item.episode) else null
            val r = kotlinx.coroutines.withContext(kotlinx.coroutines.Dispatchers.IO) {
                if (Eleven.enabled && Eleven.cached().isEmpty()) runCatching { Eleven.cache(Eleven.voices()) }
                runCatching {
                    Characters.analyze(id, title, q?.year, item.kind == Kind.SERIES, ep, sf) { m -> runOnUiThread { toast(m) } }
                }
            }
            r.exceptionOrNull()?.let { if (it !is kotlinx.coroutines.CancellationException) toast(L("ניתוח הדמויות נכשל – ממשיך במצב רגיל ({0})", (it.message ?: "").take(80))) }
        }
    }

    // ------------------------------------------------------------------ עזר
    fun toast(msg: String) {
        ui.message = msg
        lifecycleScope.launch {
            delay(3000)
            if (ui.message == msg) ui.message = null
        }
    }

    private fun fmt(ms: Long): String {
        val s = ms / 1000
        return if (s >= 3600) "%d:%02d:%02d".format(s / 3600, (s / 60) % 60, s % 60)
        else "%d:%02d".format(s / 60, s % 60)
    }

    /** יציאה מהנגן – אם In-App PiP פעיל, ממשיך בחלון צף בתוך האפליקציה */
    fun exit() {
        // בסטרימר / טלוויזיה אין חלון מוקטן – יציאה מהנגן חוזרת לרשימה
        if (Prefs.inAppPip && !com.tbm.iptv.data.Device.isTv && player.isPlaying && !ui.casting) {
            toMini = true
            PlayerHolder.miniActive = true
        }
        finish()
    }

    override fun dispatchKeyEvent(event: KeyEvent): Boolean {
        if (event.action == KeyEvent.ACTION_DOWN && !ui.showSubs && !ui.showList && !ui.showRecord && ui.options == null) {
            val live = ui.isLive
            val code = event.keyCode
            touched()
            when (code) {
                KeyEvent.KEYCODE_MEDIA_PLAY_PAUSE, KeyEvent.KEYCODE_SPACE -> { togglePlay(); ui.controlsVisible = true; return true }
                KeyEvent.KEYCODE_MEDIA_PLAY -> { player.play(); return true }
                KeyEvent.KEYCODE_MEDIA_PAUSE -> { player.pause(); ui.controlsVisible = true; return true }
                KeyEvent.KEYCODE_MEDIA_FAST_FORWARD -> { seekBy(Prefs.seekFwdSec * 3_000L); return true }
                KeyEvent.KEYCODE_MEDIA_REWIND -> { seekBy(-Prefs.seekBackSec * 1000L); return true }
                KeyEvent.KEYCODE_DPAD_CENTER, KeyEvent.KEYCODE_ENTER ->
                    if (!ui.controlsVisible) { ui.controlsVisible = true; return true }
                KeyEvent.KEYCODE_DPAD_LEFT -> if (!live && !ui.controlsVisible) { seekBy(-Prefs.seekBackSec * 1000L); ui.gesture = "⏪ ${Prefs.seekBackSec}"; return true }
                KeyEvent.KEYCODE_DPAD_RIGHT -> if (!live && !ui.controlsVisible) { seekBy(Prefs.seekFwdSec * 1000L); ui.gesture = "⏩ ${Prefs.seekFwdSec}"; return true }
            }
            if (live && code >= KeyEvent.KEYCODE_0 && code <= KeyEvent.KEYCODE_9) {
                zapDigit(code - KeyEvent.KEYCODE_0); return true
            }
            when (code) {
                KeyEvent.KEYCODE_CHANNEL_UP, KeyEvent.KEYCODE_MEDIA_NEXT -> { next(); return true }
                KeyEvent.KEYCODE_CHANNEL_DOWN, KeyEvent.KEYCODE_MEDIA_PREVIOUS -> { prev(); return true }
                KeyEvent.KEYCODE_LAST_CHANNEL -> { lastChannel(); return true }
                KeyEvent.KEYCODE_DPAD_UP -> if (live && !ui.controlsVisible) { next(); return true }
                KeyEvent.KEYCODE_DPAD_DOWN -> if (live && !ui.controlsVisible) { prev(); return true }
                KeyEvent.KEYCODE_DPAD_LEFT, KeyEvent.KEYCODE_DPAD_RIGHT ->
                    if (live && !ui.controlsVisible) { ui.showList = true; return true }
                KeyEvent.KEYCODE_GUIDE -> if (live) { ui.showList = true; return true }
                KeyEvent.KEYCODE_CAPTIONS, KeyEvent.KEYCODE_MENU -> {
                    if (live) { ui.showList = true } else {
                        ui.showSubs = true
                        if (ui.subResults.isEmpty() && !ui.subSearching) searchSubtitles(auto = false)
                    }
                    return true
                }
            }
        }
        return super.dispatchKeyEvent(event)
    }

    // ------------------------------------------------------------------ PiP עם כפתורים (כמו יוטיוב)
    private val pipAction = "com.tbm.iptv.PIP"
    private val pipReceiver = object : android.content.BroadcastReceiver() {
        override fun onReceive(c: android.content.Context, i: Intent) {
            when (i.getIntExtra("cmd", 0)) {
                1 -> prev()
                2 -> togglePlay()
                3 -> next()
                4 -> seekBy(-Prefs.seekBackSec * 1000L)
                5 -> seekBy(Prefs.seekFwdSec * 1000L)
            }
            updatePip()
        }
    }

    private fun pipSupported() = Build.VERSION.SDK_INT >= Build.VERSION_CODES.O &&
        packageManager.hasSystemFeature(PackageManager.FEATURE_PICTURE_IN_PICTURE)

    @android.annotation.TargetApi(26)
    private fun action(cmd: Int, icon: Int, title: String): android.app.RemoteAction {
        val pi = android.app.PendingIntent.getBroadcast(
            this, cmd, Intent(pipAction).setPackage(packageName).putExtra("cmd", cmd),
            android.app.PendingIntent.FLAG_IMMUTABLE or android.app.PendingIntent.FLAG_UPDATE_CURRENT,
        )
        return android.app.RemoteAction(android.graphics.drawable.Icon.createWithResource(this, icon), title, title, pi)
    }

    @android.annotation.TargetApi(26)
    private fun pipParams(): PictureInPictureParams {
        val playing = player.isPlaying
        val live = ui.isLive || ui.inCatchup
        val actions = listOf(
            if (live) action(1, android.R.drawable.ic_media_previous, L("ערוץ קודם")) else action(4, android.R.drawable.ic_media_rew, L("10 שניות אחורה")),
            action(2, if (playing) android.R.drawable.ic_media_pause else android.R.drawable.ic_media_play, L("ניגון/השהיה")),
            if (live) action(3, android.R.drawable.ic_media_next, L("ערוץ הבא")) else action(5, android.R.drawable.ic_media_ff, L("10 שניות קדימה")),
        )
        val b = PictureInPictureParams.Builder().setAspectRatio(Rational(16, 9)).setActions(actions)
        if (Build.VERSION.SDK_INT >= 31) {
            b.setAutoEnterEnabled(Prefs.systemPip && playing)
            b.setSeamlessResizeEnabled(true)
        }
        return b.build()
    }

    fun updatePip() {
        if (!pipSupported()) return
        runCatching { setPictureInPictureParams(pipParams()) }
    }

    fun enterPip() {
        if (!pipSupported()) return
        runCatching { enterPictureInPictureMode(pipParams()) }
    }

    /** האם המשתמש התיר "תמונה בתוך תמונה" לאפליקציה (בשיאומי/HyperOS לעיתים כבוי כברירת מחדל) */
    fun pipAllowed(): Boolean = runCatching {
        val ops = getSystemService(APP_OPS_SERVICE) as android.app.AppOpsManager
        val mode = if (Build.VERSION.SDK_INT >= 29)
            ops.unsafeCheckOpNoThrow(android.app.AppOpsManager.OPSTR_PICTURE_IN_PICTURE, applicationInfo.uid, packageName)
        else @Suppress("DEPRECATION") ops.checkOpNoThrow(android.app.AppOpsManager.OPSTR_PICTURE_IN_PICTURE, applicationInfo.uid, packageName)
        mode == android.app.AppOpsManager.MODE_ALLOWED
    }.getOrDefault(true)

    /** פותח את מסך ההרשאה של תמונה בתוך תמונה לאפליקציה */
    fun openPipSettings() {
        val i = Intent("android.settings.PICTURE_IN_PICTURE_SETTINGS", android.net.Uri.parse("package:$packageName"))
        runCatching { startActivity(i) }.onFailure {
            runCatching { startActivity(Intent(android.provider.Settings.ACTION_APPLICATION_DETAILS_SETTINGS, android.net.Uri.parse("package:$packageName"))) }
        }
    }

    override fun onUserLeaveHint() {
        super.onUserLeaveHint()
        // אנדרואיד 12+ נכנס אוטומטית (setAutoEnterEnabled); אם זה לא קרה (יצרנים מסוימים) – נכנסים ידנית
        if (!Prefs.systemPip || !player.isPlaying || !pipSupported()) return
        if (Build.VERSION.SDK_INT >= 24 && isInPictureInPictureMode) return
        if (!pipAllowed()) {
            if (!Prefs.bool("pip_warned", false)) {
                Prefs.setBool("pip_warned", true)
                android.widget.Toast.makeText(this, L("החלון הקטן חסום – אפשר אותו בהגדרות: אפליקציות ← TBM Player ← תמונה בתוך תמונה"), android.widget.Toast.LENGTH_LONG).show()
            }
            return
        }
        enterPip()
    }

    override fun onStart() {
        super.onStart()
        current?.let { startSession(it) }
    }

    override fun onStop() {
        super.onStop()
        endSession()
        saveProgress()
        if (!toMini && !ui.casting) player.pause()
    }

    override fun onDestroy() {
        netCb?.let { cb -> runCatching { (getSystemService(CONNECTIVITY_SERVICE) as android.net.ConnectivityManager).unregisterNetworkCallback(cb) } }
        stallJob?.cancel(); startWatch?.cancel()
        runCatching { cell.backToDefault(notify = false) }
        runCatching { unregisterReceiver(pipReceiver) }
        saveProgress()
        player.removeListener(listener); runCatching { player.removeAnalyticsListener(loadCounter) }
        playerView?.player = null
        castPlayer?.setSessionAvailabilityListener(null)
        castPlayer?.release()
        voice?.shutdown()
        player.volume = 1f
        if (!toMini) PlayerHolder.release()
        super.onDestroy()
    }
}
