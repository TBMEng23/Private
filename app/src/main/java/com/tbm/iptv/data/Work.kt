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
    private val map = HashMap<Int, Int>()
    @Volatile private var loaded = false
    @Volatile private var dirty = 0
    // הגרסה בשם הקובץ: אם בעדכון שונו כללי הזיהוי – ההחלטות נבנות מחדש
    private val file get() = File(com.tbm.iptv.App.instance.filesDir, "memo_${name}_${com.tbm.iptv.BuildConfigLite.VERSION}.bin")

    private fun load() {
        if (loaded) return
        synchronized(this) {
            if (loaded) return
            runCatching {
                val f = file
                if (f.exists()) DataInputStream(f.inputStream().buffered()).use { i ->
                    val n = i.readInt()
                    repeat(n) { map[i.readInt()] = i.readInt() }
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
        synchronized(this) { map[h] }?.let { return it }
        val v = compute()
        synchronized(this) { map[h] = v; dirty++ }
        return v
    }

    fun bool(key: String, compute: () -> Boolean): Boolean = get(key) { if (compute()) 1 else 0 } == 1

    /** שמירה למכשיר אם נוספו החלטות חדשות */
    fun flush() {
        if (dirty == 0) return
        runCatching {
            val snap = synchronized(this) { dirty = 0; HashMap(map) }
            // לא לגדול בלי סוף: אם יותר מ-300 אלף – מתחילים מחדש (ייבנה שוב בהדרגה)
            if (snap.size > 300_000) { synchronized(this) { map.clear() }; file.delete(); return }
            val tmp = File(file.path + ".tmp")
            DataOutputStream(tmp.outputStream().buffered()).use { o ->
                o.writeInt(snap.size); snap.forEach { (k, v) -> o.writeInt(k); o.writeInt(v) }
            }
            tmp.renameTo(file)
        }
    }

    companion object {
        val adultName = Memo("adult_name")
        val preferred = Memo("preferred")
        val platform = Memo("platform")
        val kidsBlocked = Memo("kids_blocked")
        val hebDub = Memo("heb_dub")
        private val all get() = listOf(adultName, preferred, platform, kidsBlocked, hebDub)
        fun flushAll() { all.forEach { it.flush() } }
        /** טעינה מראש ברקע בפתיחת האפליקציה + שמירה תקופתית; ניקוי קבצים של גרסאות קודמות */
        fun start() {
            Repo.scope.launch(Work.one) {
                runCatching {
                    com.tbm.iptv.App.instance.filesDir.listFiles()?.filter { it.name.startsWith("memo_") && !it.name.contains("_${com.tbm.iptv.BuildConfigLite.VERSION}.") }?.forEach { it.delete() }
                }
                all.forEach { it.warm() }
                while (true) { kotlinx.coroutines.delay(90_000); flushAll() }
            }
        }
    }
}
