package com.tbm.iptv.player

import com.tbm.iptv.data.Prefs
import org.json.JSONArray
import java.io.File
import java.util.concurrent.ConcurrentHashMap

/**
 * ניקוד לשורות הדיבוב: לפני ההקראה שולחים ל-Gemini קבוצת שורות קרובות (עם ההקשר של הדיאלוג)
 * ומקבלים אותן מנוקדות, כדי שמנוע הדיבור יקרא נכון (סָפַר / סֵפֶר / סַפָּר).
 * נשמר בזיכרון ובקובץ – צפייה חוזרת לא שולחת שוב.
 */
object Nikud {
    var on: Boolean
        get() = Prefs.bool("voice_nikud", true)
        set(v) = Prefs.setBool("voice_nikud", v)

    private val map = ConcurrentHashMap<String, String>()
    private val failed = ConcurrentHashMap.newKeySet<String>()
    @Volatile private var loaded = false
    @Volatile var busySince = 0L; private set
    @Volatile private var errUntil = 0L
    private val file get() = File(com.tbm.iptv.App.instance.filesDir, "nikud.tsv")
    private val heb = Regex("[\\u05D0-\\u05EA]")
    private val marks = Regex("[\\u0591-\\u05C7]")

    /** אפשר לנקד עכשיו (יש מפתח Gemini, מופעל, ולא בהפסקה אחרי שגיאה) */
    val usable get() = on && Characters.key.isNotBlank() && System.currentTimeMillis() > errUntil

    fun needs(text: String) = heb.containsMatchIn(text) && !marks.containsMatchIn(text)

    /** הטקסט המנוקד, או null אם עוד לא קיים */
    fun get(text: String): String? { load(); return map[text] }

    /** כדאי לחכות לניקוד של השורה הזו (נשלחה בקשה, עוד לא חזרה) */
    fun pending(text: String) = usable && needs(text) && text !in failed && map[text] == null

    private fun load() {
        if (loaded) return
        synchronized(this) {
            if (loaded) return
            runCatching {
                val f = file
                if (f.length() > 4_000_000) f.delete()
                if (f.exists()) f.forEachLine { l -> val t = l.indexOf('\t'); if (t > 0) map[l.substring(0, t)] = l.substring(t + 1) }
            }
            loaded = true
        }
    }

    /** שולח ברקע קבוצה של שורות שעוד אין להן ניקוד (בסדר הופעתן, עד 40) */
    fun request(lines: List<String>) {
        if (!usable || busySince != 0L) return
        load()
        val todo = lines.filter { needs(it) && map[it] == null && it !in failed }.distinct().take(40)
        if (todo.isEmpty()) return
        busySince = System.currentTimeMillis()
        Thread({
            try {
                val prompt = buildString {
                    append("אלה שורות רצופות מכתוביות של סרט/סדרה בעברית. הוסף לכל שורה ניקוד מלא ומדויק לפי ההקשר, כדי שמנוע הקראה יקרא אותה נכון. ")
                    append("אל תשנה, תוסיף או תשמיט מילים, סימני פיסוק או סדר. מילים לועזיות השאר כמו שהן. ")
                    append("החזר JSON בלבד בצורה {\"l\":[...]} עם אותו מספר שורות ובאותו סדר.\n\n")
                    append(JSONArray(todo).toString())
                }
                val arr = Characters.ask(prompt).optJSONArray("l") ?: throw RuntimeException("no l")
                val out = StringBuilder()
                for (i in todo.indices) {
                    val src = todo[i]
                    val v = arr.optString(i, "")
                    // בדיקה: אחרי הסרת הניקוד חייבים לקבל את אותן אותיות (אחרת לא סומכים על התשובה)
                    if (v.isNotBlank() && letters(v) == letters(src)) { map[src] = v; out.append(src.replace('\n', ' ')).append('\t').append(v.replace('\n', ' ')).append('\n') }
                    else failed += src
                }
                runCatching { file.appendText(out.toString()) }
            } catch (e: Exception) {
                errUntil = System.currentTimeMillis() + 60_000
            } finally { busySince = 0L }
        }, "tbm-nikud").apply { priority = Thread.MIN_PRIORITY; isDaemon = true }.start()
    }

    private fun letters(s: String) = s.replace(marks, "").replace(Regex("[^\\u05D0-\\u05EA\\p{L}\\p{N}]"), "")
}
