package com.tbm.iptv.data

import java.io.File

/**
 * זיכרון קבוע במכשיר לתוצאות של חישובים כבדים על הקטלוג (סינון לפרופיל, מומלצים, ז'אנרים, פלטפורמות…).
 * נשמרים רק מפתחות הפריטים; בפתיחה הבאה הם מוחזרים לפריטים עצמם מתוך הרשימה הנוכחית – בלי לחשב מחדש.
 * החתימה כוללת את תוכן הרשימה (גודל + דגימה של מפתחות) ואת ההגדרות הרלוונטיות, כך שכשמשהו משתנה – מחשבים מחדש.
 */
object DiskCache {
    private val dir by lazy { File(com.tbm.iptv.App.instance.filesDir, "dc").apply { mkdirs() } }
    private const val SEP = '\u0001'
    private const val TSEP = '\u0002'

    /** חתימה יציבה בין הפעלות לרשימה (לא תלויה בזהות האובייקט בזיכרון) */
    fun sigOf(list: List<Entry>): Long {
        var h = list.size.toLong() * 1_000_003L + com.tbm.iptv.BuildConfigLite.VERSION.hashCode()
        if (list.isEmpty()) return h
        val step = maxOf(1, list.size / 256)
        var i = 0
        while (i < list.size) { val e = list[i]; h = h * 31 + e.key.hashCode() + e.group.hashCode() * 7; i += step }
        h = h * 31 + list.last().key.hashCode()
        return h
    }

    private fun file(name: String) = File(dir, name.replace(Regex("[^A-Za-z0-9_.-]"), "_").take(80) + ".txt")

    // מפתח → פריט, לרשימה האחרונה שנשאלה (בונים פעם אחת לכל רשימה)
    private var idxSrc: List<Entry>? = null
    private var idx: Map<String, Entry> = emptyMap()
    @Synchronized private fun index(src: List<Entry>): Map<String, Entry> {
        if (idxSrc !== src) { idx = src.associateBy { it.key }; idxSrc = src }
        return idx
    }

    @Synchronized fun clearIndex() { idxSrc = null; idx = emptyMap() }

    /** טעינת רשימת פריטים שמורה (null אם אין או שהחתימה השתנתה) */
    fun loadEntries(name: String, sig: Long, src: List<Entry>): List<Entry>? = runCatching {
        val f = file(name); if (!f.exists()) return null
        val lines = f.readLines()
        if (lines.firstOrNull() != sig.toString()) return null
        val m = index(src)
        val body = lines.getOrNull(1).orEmpty()
        if (body.isEmpty()) emptyList() else body.split(SEP).mapNotNull { m[it] }
    }.getOrNull()

    fun saveEntries(name: String, sig: Long, list: List<Entry>) = runCatching {
        file(name).writeText(sig.toString() + "\n" + list.joinToString(SEP.toString()) { it.key })
    }

    /** שורות עם כותרת (ז'אנרים, פלטפורמות…) */
    fun loadRows(name: String, sig: Long, src: List<Entry>): List<Pair<String, List<Entry>>>? = runCatching {
        val f = file(name); if (!f.exists()) return null
        val lines = f.readLines()
        if (lines.firstOrNull() != sig.toString()) return null
        val m = index(src)
        lines.drop(1).filter { it.isNotEmpty() }.map { l ->
            val t = l.substringBefore(TSEP); val ks = l.substringAfter(TSEP, "")
            t to (if (ks.isEmpty()) emptyList() else ks.split(SEP).mapNotNull { m[it] })
        }
    }.getOrNull()

    fun saveRows(name: String, sig: Long, rows: List<Pair<String, List<Entry>>>) = runCatching {
        file(name).writeText(sig.toString() + "\n" + rows.joinToString("\n") { (t, l) ->
            t.replace("\n", " ") + TSEP + l.joinToString(SEP.toString()) { it.key } })
    }

    /** תצוגת קטלוג שלמה (פריטים + סדר קטגוריות + נעולות + אילו פריטים הועברו לקטגוריית 18+) */
    fun loadView(name: String, sig: Long, src: List<Entry>): Triple<List<Entry>, List<String>, Set<String>>? = runCatching {
        val f = file(name); if (!f.exists()) return null
        val lines = f.readLines()
        if (lines.size < 4 || lines[0] != sig.toString()) return null
        val m = index(src)
        val items = if (lines[1].isEmpty()) emptyList() else lines[1].split(SEP).mapNotNull { m[it] }
        val groups = if (lines[2].isEmpty()) emptyList() else lines[2].split(SEP)
        val locked = if (lines[3].isEmpty()) emptySet() else lines[3].split(SEP).toSet()
        Triple(items, groups, locked)
    }.getOrNull()

    fun saveView(name: String, sig: Long, items: List<Entry>, groups: List<String>, locked: Set<String>) = runCatching {
        file(name).writeText(sig.toString() + "\n" + items.joinToString(SEP.toString()) { it.key } + "\n" +
            groups.joinToString(SEP.toString()) + "\n" + locked.joinToString(SEP.toString()))
    }
}
