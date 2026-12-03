package com.tbm.iptv.data

import android.os.Process
import kotlinx.coroutines.asCoroutineDispatcher
import kotlinx.coroutines.launch
import java.io.DataInputStream
import java.io.DataOutputStream
import java.io.File
import java.util.concurrent.Executors

/**
 * עבודת רקע "בנחת": חוטים בעדיפות נמוכה של מערכת ההפעלה – המסך, השלט והנגן תמיד קודמים להם.
 *  one – חישובי קטלוג כבדים, אחד בכל פעם
 *  ui  – חישובי שורות למסכים, עד שניים במקביל
 */
object Work {
    private fun pool(n: Int, name: String) = Executors.newFixedThreadPool(n) { r ->
        Thread({ runCatching { Process.setThreadPriority(Process.THREAD_PRIORITY_BACKGROUND) }; r.run() }, name).apply { isDaemon = true }
    }.asCoroutineDispatcher()

    val one = pool(1, "tbm-catalog")
    val ui = pool(2, "tbm-rows")
}

/**
 * זיכרון החלטות לכל פריט (נשמר במכשיר): "האם מתאים", "לאיזו פלטפורמה" וכו'.
 * כשמגיעה רשימה חדשה מהספק – רק פריטים שלא נראו קודם נבדקים; השאר נשלפים מהזיכרון.
 * המפתח הוא hash של הטקסט (חסכוני בזיכרון בסטרימר).
 */
class Memo(private val name: String) {
    // מפה של מספרים בלבד (בלי אובייקטים לכל רשומה) – 12 בתים לרשומה במקום ~50; ברשימה של 280 אלף פריטים זה ההבדל בין 3MB ל-15MB לכל זיכרון
    private var keys = IntArray(1024)
    private var vals = IntArray(1024)
    private var used = BooleanArray(1024)
    private var size = 0
    @Volatile private var loaded = false
    @Volatile private var dirty = 0
    // הגרסה בשם הקובץ: אם בעדכון שונו כללי הזיהוי – ההחלטות נבנות מחדש
    private val file get() = File(com.tbm.iptv.App.instance.filesDir, "memo_${name}_${com.tbm.iptv.BuildConfigLite.RULES}.bin")

    private fun slot(k: Int): Int {
        val mask = keys.size - 1
        var i = (k * -0x61c88647) ushr 7 and mask
        while (used[i] && keys[i] != k) i = (i + 1) and mask
        return i
    }

    private fun grow() {
        val ok = keys; val ov = vals; val ou = used
        keys = IntArray(ok.size * 2); vals = IntArray(ok.size * 2); used = BooleanArray(ok.size * 2)
        for (j in ok.indices) if (ou[j]) { val i = slot(ok[j]); keys[i] = ok[j]; vals[i] = ov[j]; used[i] = true }
    }

    private fun put(k: Int, v: Int) {
        if ((size + 1) * 2 > keys.size) grow()
        val i = slot(k)
        if (!used[i]) { used[i] = true; keys[i] = k; size++ }
        vals[i] = v
    }

    private fun getOrNull(k: Int): Int? { val i = slot(k); return if (used[i]) vals[i] else null }

    private fun load() {
        if (loaded) return
        synchronized(this) {
            if (loaded) return
            runCatching {
                val f = file
                if (f.exists()) DataInputStream(f.inputStream().buffered()).use { i ->
                    val n = i.readInt()
                    repeat(n) { put(i.readInt(), i.readInt()) }
                }
            }
            loaded = true
        }
    }

    fun warm() = load()

    /** ערך שמור, או מחשב פעם אחת ושומר */
    fun get(key: String, compute: () -> Int): Int {
        load()
        val h = key.hashCode()
        synchronized(this) { getOrNull(h) }?.let { return it }
        val v = compute()
        synchronized(this) { put(h, v); dirty++ }
        return v
    }

    /** ערך שמור בלבד (בלי לחשב) */
    fun peek(key: String): Int? { load(); return synchronized(this) { getOrNull(key.hashCode()) } }
    fun set(key: String, v: Int) { load(); synchronized(this) { put(key.hashCode(), v); dirty++ } }

    fun bool(key: String, compute: () -> Boolean): Boolean = get(key) { if (compute()) 1 else 0 } == 1

    /** שמירה למכשיר אם נוספו החלטות חדשות */
    fun flush() {
        if (dirty == 0) return
        runCatching {
            // לא לגדול בלי סוף: אם יותר מ-600 אלף – מתחילים מחדש (ייבנה שוב בהדרגה)
            if (size > 600_000) { synchronized(this) { keys = IntArray(1024); vals = IntArray(1024); used = BooleanArray(1024); size = 0; dirty = 0 }; file.delete(); return }
            val tmp = File(file.path + ".tmp")
            synchronized(this) {
                dirty = 0
                DataOutputStream(tmp.outputStream().buffered()).use { o ->
                    o.writeInt(size)
                    for (j in keys.indices) if (used[j]) { o.writeInt(keys[j]); o.writeInt(vals[j]) }
                }
            }
            tmp.renameTo(file)
        }
    }

    fun count() = size

    companion object {
        val adultName = Memo("adult_name")
        val preferred = Memo("preferred")
        val platform = Memo("platform")
        val kidsBlocked = Memo("kids_blocked")
        val hebDub = Memo("heb_dub")
        /** שם מנורמל (בלי שנה/איכות/סימנים) של כל פריט, כ-hash – להתאמה מהירה לרשימות TMDB (ז'אנרים, פופולרי) */
        val normTitle = Memo("norm_title")
        /** Plex: האם יש פס קול בעברית (1/0) – נבדק פעם אחת לכל כותר מול השרת */
        val plexHeb = Memo("plex_heb")
        val isCam = Memo("is_cam")
        private val all get() = listOf(adultName, preferred, platform, kidsBlocked, hebDub, normTitle, plexHeb, isCam)
        fun flushAll() { all.forEach { it.flush() } }
        fun total() = all.sumOf { it.count() }
        /** טעינה מראש ברקע בפתיחת האפליקציה + שמירה תקופתית; ניקוי קבצים של גרסאות קודמות */
        fun start() {
            Repo.scope.launch(Work.one) {
                runCatching {
                    com.tbm.iptv.App.instance.filesDir.listFiles()?.filter { it.name.startsWith("memo_") && !it.name.contains("_${com.tbm.iptv.BuildConfigLite.RULES}.") }?.forEach { it.delete() }
                }
                all.forEach { it.warm() }
                while (true) { kotlinx.coroutines.delay(90_000); flushAll() }
            }
        }
    }
}
