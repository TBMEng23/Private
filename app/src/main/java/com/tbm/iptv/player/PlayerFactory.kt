package com.tbm.iptv.player

import android.content.Context
import android.net.Uri
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import androidx.media3.common.AudioAttributes
import androidx.media3.common.C
import androidx.media3.common.MediaItem
import androidx.media3.common.MediaMetadata
import androidx.media3.common.MimeTypes
import androidx.media3.datasource.DefaultDataSource
import androidx.media3.datasource.okhttp.OkHttpDataSource
import androidx.media3.exoplayer.DefaultLoadControl
import androidx.media3.exoplayer.DefaultRenderersFactory
import androidx.media3.exoplayer.ExoPlayer
import androidx.media3.exoplayer.source.DefaultMediaSourceFactory
import com.tbm.iptv.data.Http
import com.tbm.iptv.data.Prefs
import java.io.File

class SubTrack(val file: File, val mime: String, val lang: String, val label: String)

object PlayerFactory {
    /** מכשיר חלש / מעט זיכרון (למשל Mi Box 3: 224MB לאפליקציה) – באפר לפי נפח ופענוח שמע בחומרה */
    fun lowMem(ctx: Context): Boolean {
        if (com.tbm.iptv.Perf.forceLow) return true
        val am = ctx.getSystemService(Context.ACTIVITY_SERVICE) as? android.app.ActivityManager
        return am?.isLowRamDevice == true || Runtime.getRuntime().maxMemory() <= 320L * 1024 * 1024
    }

    /**
     * compat = מצב תאימות: שמע מפוענח באפליקציה ל-PCM (בלי העברה ישירה של DTS/Dolby לרסיבר) ופענוח תוכנה מועדף.
     * משמש כשסרט נתקע בהתחלה בסטרימר (מפענח/רסיבר שלא מסתדרים עם סוג השמע) – כמו "Passthrough כבוי" בנגנים אחרים.
     */
    fun create(ctx: Context, compat: Boolean = false): ExoPlayer {
        val low = lowMem(ctx)
        // לקוח לזרימה: זמן קריאה קצר – אחרי מעבר Wi-Fi⇄סלולר חיבור מת מתגלה תוך שניות ולא 90 שניות
        val streamClient = Http.client.newBuilder()
            .connectTimeout(10, java.util.concurrent.TimeUnit.SECONDS)
            .readTimeout(15, java.util.concurrent.TimeUnit.SECONDS)
            .retryOnConnectionFailure(true)
            // Plex: קפיצה לאמצע קובץ גדול (או חיבור מחוץ לבית) – השרת יכול לענות לאט; זמן המתנה ארוך יותר
            .addInterceptor { ch ->
                val r = ch.request()
                if (r.url.encodedPath.startsWith("/library/parts/"))
                    ch.withReadTimeout(60, java.util.concurrent.TimeUnit.SECONDS).withConnectTimeout(20, java.util.concurrent.TimeUnit.SECONDS).proceed(r)
                else ch.proceed(r)
            }
            .build()
        val http = OkHttpDataSource.Factory(streamClient).setUserAgent(Prefs.userAgent)
        // DefaultDataSource: קבצים מקומיים (הקלטות, כתוביות) + http דרך OkHttp
        val ds = DefaultDataSource.Factory(ctx, http)
        // "אוזן" לפס הקול – לסנכרון כתוביות אוטומטי (לא משנה את הקול עצמו)
        val renderers = object : DefaultRenderersFactory(ctx) {
            override fun buildAudioSink(context: Context, enableFloatOutput: Boolean, enableAudioTrackPlaybackParams: Boolean) =
                androidx.media3.exoplayer.audio.DefaultAudioSink.Builder(context)
                    .apply { if (compat) @Suppress("DEPRECATION") setAudioCapabilities(androidx.media3.exoplayer.audio.AudioCapabilities.DEFAULT_AUDIO_CAPABILITIES) }
                    .setEnableFloatOutput(enableFloatOutput)
                    .setEnableAudioTrackPlaybackParams(enableAudioTrackPlaybackParams)
                    .setAudioProcessors(arrayOf(androidx.media3.exoplayer.audio.TeeAudioProcessor(AudioTap)))
                    .build()
        }
            // במכשיר חלש: FFmpeg רק כשאין מפענח חומרה (AC3/DTS וכו') – פענוח בתוכנה מעמיס על המעבד
            .setExtensionRendererMode(if (low && !compat) DefaultRenderersFactory.EXTENSION_RENDERER_MODE_ON else DefaultRenderersFactory.EXTENSION_RENDERER_MODE_PREFER)
            .setEnableDecoderFallback(true)
        // באפר לפי ההגדרה: (מינימום, מקסימום, להתחלת ניגון, אחרי עצירה) בשניות + באפר אחורה
        val (minB, maxB, startB, reB) = when (Prefs.str("buffer_size", "normal")) {
            "small" -> listOf(15, 60, 2, 4)
            "large" -> listOf(60, 240, 3, 8)
            "max" -> listOf(120, 600, 5, 12)
            else -> listOf(40, 150, 2, 6)
        }
        val load = if (low) {
            // מעט זיכרון: תקרה לפי נפח (רבע מהזיכרון, עד 48MB) – אחרת באפר של דקות HD ממלא את הזיכרון והתמונה נתקעת
            val bytes = (Runtime.getRuntime().maxMemory() / 4).coerceIn(16L * 1024 * 1024, 48L * 1024 * 1024).toInt()
            DefaultLoadControl.Builder()
                .setBufferDurationsMs(minOf(minB, 20) * 1000, minOf(maxB, 60) * 1000, startB * 1000, reB * 1000)
                .setTargetBufferBytes(bytes)
                .setPrioritizeTimeOverSizeThresholds(false)
                .setBackBuffer(5_000, false)
                .build()
        } else DefaultLoadControl.Builder()
            .setBufferDurationsMs(minB * 1000, maxB * 1000, startB * 1000, reB * 1000)
            .setBackBuffer(30_000, true)
            .setPrioritizeTimeOverSizeThresholds(true)
            .build()
        return ExoPlayer.Builder(ctx, renderers)
            .setMediaSourceFactory(DefaultMediaSourceFactory(ds))
            .setLoadControl(load)
            .build()
            .apply {
                setAudioAttributes(
                    AudioAttributes.Builder().setUsage(C.USAGE_MEDIA)
                        .setContentType(C.AUDIO_CONTENT_TYPE_MOVIE).build(),
                    true,
                )
                // כתוביות מובנות: עברית קודם, אחריה אנגלית
                trackSelectionParameters = trackSelectionParameters.buildUpon()
                    .setPreferredTextLanguages("he", "iw", "en").build()
                val lang = Prefs.audioLang
                if (Prefs.isKids) {
                    // ילדים: דיבוב עברי קודם, אחריו אנגלית
                    trackSelectionParameters = trackSelectionParameters.buildUpon()
                        .setPreferredAudioLanguages("he", "iw", "en").build()
                } else if (lang.isNotBlank()) {
                    trackSelectionParameters = trackSelectionParameters.buildUpon()
                        .setPreferredAudioLanguage(lang).build()
                }
            }
    }

    fun mimeFor(url: String): String? {
        val u = url.lowercase().substringBefore('?')
        return when {
            u.contains(".m3u8") -> MimeTypes.APPLICATION_M3U8
            u.endsWith(".mp4") || u.endsWith(".m4v") -> MimeTypes.VIDEO_MP4
            u.endsWith(".mkv") -> MimeTypes.VIDEO_MATROSKA
            u.endsWith(".ts") -> MimeTypes.VIDEO_MP2T
            u.endsWith(".webm") -> MimeTypes.VIDEO_WEBM
            else -> null
        }
    }

    fun mediaItem(url: String, title: String, sub: SubTrack? = null): MediaItem {
        val b = MediaItem.Builder()
            .setUri(url)
            .setMediaMetadata(MediaMetadata.Builder().setTitle(title).build())
        if (url.contains(".m3u8", true)) b.setMimeType(MimeTypes.APPLICATION_M3U8)
        if (sub != null) {
            b.setSubtitleConfigurations(
                listOf(
                    MediaItem.SubtitleConfiguration.Builder(Uri.fromFile(sub.file))
                        .setMimeType(sub.mime)
                        .setLanguage(sub.lang)
                        .setLabel(sub.label)
                        .setSelectionFlags(C.SELECTION_FLAG_DEFAULT or C.SELECTION_FLAG_FORCED)
                        .build()
                )
            )
        }
        return b.build()
    }

    /** פריט ל-Chromecast – מחייב סוג MIME. ערוץ Xtream חי עובר ל-HLS כי Chromecast לא מנגן TS */
    fun castItem(url: String, title: String): MediaItem {
        var u = url
        if (u.contains("/live/") && u.endsWith(".ts")) u = u.removeSuffix(".ts") + ".m3u8"
        return MediaItem.Builder()
            .setUri(u)
            .setMimeType(mimeFor(u) ?: MimeTypes.VIDEO_MP4)
            .setMediaMetadata(MediaMetadata.Builder().setTitle(title).build())
            .build()
    }
}

/** נגן משותף – ממשיך לנגן בחלון צף בתוך האפליקציה (In-App PiP) אחרי יציאה מהנגן */
object PlayerHolder {
    private var player: ExoPlayer? = null

    var miniActive by mutableStateOf(false)
    var miniTitle by mutableStateOf("")

    fun get(ctx: Context): ExoPlayer =
        player ?: com.tbm.iptv.data.Prefs.bool("audio_compat", false).let { c ->
            PlayerFactory.create(ctx.applicationContext, c).also { player = it; compat = c } }

    fun current(): ExoPlayer? = player

    /** האם הנגן הנוכחי במצב תאימות */
    var compat = false
        private set

    /** בונה נגן חדש במצב הנתון (משחרר את הקודם) */
    fun recreate(ctx: Context, compat: Boolean): ExoPlayer {
        player?.release()
        this.compat = compat
        return PlayerFactory.create(ctx.applicationContext, compat).also { player = it }
    }

    fun release() {
        miniActive = false
        player?.release()
        player = null
    }
}
