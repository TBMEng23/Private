package com.tbm.iptv

import android.content.Context
import android.os.Build
import java.io.File
import java.io.PrintWriter
import java.io.StringWriter

/** שומר את סיבת הקריסה לקובץ, ומציג אותה בפתיחה הבאה כדי שאפשר לשלוח אותה */
object CrashLog {
    private var file: File? = null
    /** תמונת מצב של מה שתופס זיכרון (נאסף ברגע הקריסה) */
    var census: () -> String = { "" }

    fun install(ctx: Context) {
        file = File(ctx.filesDir, "last_crash.txt")
        val prev = Thread.getDefaultUncaughtExceptionHandler()
        Thread.setDefaultUncaughtExceptionHandler { t, e ->
            save(e, t.name)
            prev?.uncaughtException(t, e)
        }
    }

    fun save(e: Throwable, thread: String = Thread.currentThread().name) {
        runCatching {
            val sw = StringWriter()
            e.printStackTrace(PrintWriter(sw))
            val rt = Runtime.getRuntime()
            file?.writeText(
                "TBM Player ${appVersion(App.instance)} | Android ${Build.VERSION.RELEASE} (${Build.VERSION.SDK_INT}) | " +
                    "${Build.MANUFACTURER} ${Build.MODEL}\n" +
                    "thread=$thread | maxMem=${rt.maxMemory() / 1_048_576}MB | used=${(rt.totalMemory() - rt.freeMemory()) / 1_048_576}MB\n" +
                    runCatching { census() }.getOrDefault("") + "\n\n" + sw.toString().take(12000)
            )
        }
    }

    /** גלאי תקיעות: אם ה-UI לא מגיב 4 שניות – שומר את מצב ה-thread הראשי לדוח (מוצג בפתיחה הבאה) */
    fun watchdog() {
        val main = android.os.Handler(android.os.Looper.getMainLooper())
        Thread({
            var reported = false
            while (true) {
                val done = java.util.concurrent.atomic.AtomicBoolean(false)
                main.post { done.set(true) }
                Thread.sleep(4000)
                // דוח קודם עוד לא נקרא – לא דורסים אותו (אחרת הדוח מתאר רק את מה שקרה הכי מאוחר)
                if (!done.get() && !reported && file?.exists() != true) {
                    reported = true
                    runCatching {
                        // שלוש דגימות (שנייה בין כל אחת) – כדי לראות מה באמת תוקע ולא רק רגע אקראי, ומצב הזיכרון
                        val mainT = android.os.Looper.getMainLooper().thread
                        val samples = ArrayList<Array<StackTraceElement>>()
                        samples += mainT.stackTrace
                        repeat(2) { if (!done.get()) { Thread.sleep(1000); samples += mainT.stackTrace } }
                        val rt = Runtime.getRuntime()
                        fun mb(b: Long) = b / (1024 * 1024)
                        val gc = runCatching { android.os.Debug.getRuntimeStat("art.gc.gc-count") + " GCs, " +
                            android.os.Debug.getRuntimeStat("art.gc.gc-time") + "ms; blocking " +
                            android.os.Debug.getRuntimeStat("art.gc.blocking-gc-count") + " / " + android.os.Debug.getRuntimeStat("art.gc.blocking-gc-time") + "ms" }.getOrDefault("")
                        val mem = "mem: used ${mb(rt.totalMemory() - rt.freeMemory())}MB / max ${mb(rt.maxMemory())}MB · $gc · stillFrozen=${!done.get()}\n" + runCatching { census() }.getOrDefault("")
                        val parts = samples.mapIndexed { i, tr ->
                            val ours = tr.filter { it.className.startsWith("com.tbm") }.take(6).joinToString("\n") { "  > $it" }
                            val top = tr.take(5).joinToString("\n") { "  at $it" }
                            "#${i + 1}\n$ours\n$top"
                        }
                        val full = samples.first().joinToString("\n") { "  at $it" }
                        file?.writeText("ANR (UI frozen >4s) – TBM Player ${BuildConfigLite.VERSION}\n$mem\n" + parts.joinToString("\n") + "\n---\n$full")
                    }
                }
                if (done.get()) reported = false
            }
        }, "tbm-watchdog").apply { isDaemon = true }.start()
    }

    /** שגיאה שנבלעה ברקע (למשל בניית רשימת התוכן) – נשמרת לדוח רק אם אין דוח אחר */
    fun saveIfNone(e: Throwable, where: String) { if (file?.exists() != true) save(e, where) }

    fun read(): String? = file?.takeIf { it.exists() }?.readText()

    fun clear() { file?.delete() }
}

object BuildConfigLite {
    const val VERSION = "5.2.4"
    /** גרסת כללי הסינון/זיהוי – מוחלפת רק כשהכללים משתנים, ולא בכל עדכון (אחרת כל עדכון גורם לבנייה מחדש איטית של הכל בסטרימר) */
    const val RULES = "r2"
}

/** הגרסה האמיתית מתוך ה-APK (versionName + versionCode) */
fun appVersion(ctx: android.content.Context): String = runCatching {
    val pi = ctx.packageManager.getPackageInfo(ctx.packageName, 0)
    @Suppress("DEPRECATION")
    val code = if (android.os.Build.VERSION.SDK_INT >= 28) pi.longVersionCode else pi.versionCode.toLong()
    "${pi.versionName} (build $code)"
}.getOrDefault(BuildConfigLite.VERSION)
