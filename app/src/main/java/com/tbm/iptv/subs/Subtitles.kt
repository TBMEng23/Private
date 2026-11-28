package com.tbm.iptv.subs

import com.tbm.iptv.L

import androidx.media3.common.MimeTypes
import com.tbm.iptv.data.Http
import com.tbm.iptv.data.PlayItem
import com.tbm.iptv.data.Prefs
import com.tbm.iptv.data.TitleParser
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.async
import kotlinx.coroutines.awaitAll
import kotlinx.coroutines.coroutineScope
import kotlinx.coroutines.withContext
import kotlinx.coroutines.withTimeout
import org.json.JSONObject
import java.io.ByteArrayInputStream
import java.io.File
import java.io.IOException
import java.nio.ByteBuffer
import java.nio.charset.CharacterCodingException
import java.nio.charset.Charset
import java.nio.charset.CodingErrorAction
import java.util.Collections
import java.util.concurrent.ConcurrentHashMap
import java.util.zip.ZipInputStream
import kotlin.math.abs

data class SubQuery(
    val title: String,
    val year: Int?,
    val season: Int?,
    val episode: Int?,
    val imdb: String?,
    val langs: List<String>,
    val original: String,
) {
    val isSeries get() = season != null && episode != null
}

class RawSub(val bytes: ByteArray, val name: String)

class SubResult(
    val provider: String,
    val lang: String,
    val release: String,
    val score: Int = 0,
    val fetch: suspend () -> RawSub,
)

class SubtitleFile(val text: String, val ext: String, val lang: String) {
    val mime: String
        get() = when (ext) {
            "ass", "ssa" -> MimeTypes.TEXT_SSA
            "vtt" -> MimeTypes.TEXT_VTT
            else -> MimeTypes.APPLICATION_SUBRIP
        }
}

interface SubProvider {
    val name: String
    fun enabled(): Boolean
    suspend fun search(q: SubQuery): List<SubResult>
}

fun langLabel(code: String) = when (code) {
    "he" -> L("עברית"); "en" -> L("אנגלית"); "ar" -> L("ערבית"); "ru" -> L("רוסית"); "fr" -> L("צרפתית")
    "es" -> L("ספרדית"); "de" -> L("גרמנית"); "it" -> L("איטלקית"); "pt" -> L("פורטוגזית"); "tr" -> L("טורקית")
    else -> code
}

object SubtitleManager {
    val providers: List<SubProvider> = listOf(
        WizdomProvider, KtuvitProvider, OpenSubtitlesProvider, OpenSubtitlesV3Provider, OpenSubtitlesOrgProvider, SubDlProvider,
        SubSourceProvider, PodnapisiProvider, YifyProvider,
    )

    const val MT_NAME = "תרגום מכונה"

    /** חיפוש לפי שם שהמשתמש הקליד (למשל שם מקורי בשפה אחרת) */
    suspend fun buildQueryFor(title: String, item: PlayItem): SubQuery = withContext(Dispatchers.IO) {
        val p = TitleParser.parse(title)
        val base = TitleParser.parse(item.seriesName ?: item.title)
        val season = item.season ?: base.season
        val ep = item.episode ?: base.episode
        val year = p.year ?: base.year
        val imdb = if (p.title.matches(Regex("tt\\d{5,}"))) p.title
        else runCatching { Imdb.find(p.title, year, season != null) }.getOrNull()
        SubQuery(p.title, year, season, ep, imdb, Prefs.subLangs(), item.title)
    }

    suspend fun buildQuery(item: PlayItem): SubQuery = withContext(Dispatchers.IO) {
        val p = TitleParser.parse(item.seriesName ?: item.title)
        val season = item.season ?: p.season
        val ep = item.episode ?: p.episode
        val imdb = runCatching { Imdb.find(p.title, p.year, season != null) }.getOrNull()
        SubQuery(p.title, p.year, season, ep, imdb, Prefs.subLangs(), item.title)
    }

    /** חיפוש מקבילי בכל האתרים. מחזיר תוצאות ממוינות + רשימת שגיאות לכל אתר */
    suspend fun searchAll(q: SubQuery): Pair<List<SubResult>, List<String>> = coroutineScope {
        val errors = Collections.synchronizedList(mutableListOf<String>())
        val lists = providers.filter { it.enabled() }.map { pr ->
            async(Dispatchers.IO) {
                try {
                    withTimeout(25_000) { pr.search(q) }
                } catch (e: Exception) {
                    errors += "${pr.name}: ${e.message ?: e.javaClass.simpleName}"
                    emptyList()
                }
            }
        }.awaitAll()
        val all = lists.flatten().filter { it.lang in q.langs }.toMutableList()
        // אין עברית בשום אתר → תרגום אוטומטי של הכתובית האנגלית הטובה ביותר
        if ("he" in q.langs && all.none { it.lang == "he" } && Prefs.bool("machine_tr", true)) {
            all.filter { it.lang == "en" }
                .sortedByDescending { it.score + releaseScore(it.release, q.original) }
                .take(3)
                .forEach { en ->
                    all += SubResult("$MT_NAME (${en.provider})", "he", en.release, -50) {
                        val src = download(en, q)
                        RawSub(MachineTranslate.srt(src.text, "en", "iw").toByteArray(Charsets.UTF_8), "mt.${src.ext}")
                    }
                }
        }
        val sorted = all.sortedWith(
            compareBy<SubResult> { q.langs.indexOf(it.lang) }
                .thenByDescending { it.score + releaseScore(it.release, q.original) }
        )
        sorted to errors.toList()
    }

    private val splitRx = Regex("[^\\p{L}0-9]+")
    private fun tokens(s: String) = s.lowercase().replace("web-dl", "webdl").replace("web dl", "webdl")
        .split(splitRx).filter { it.length >= 2 }.toSet()
    // מילים שמזהות גרסה מסוימת של הקובץ (מקור, שירות, עריכה) – שוות יותר מכל מילה אחרת
    private val strong = setOf("bluray", "bdrip", "brrip", "remux", "webdl", "webrip", "web", "hdtv", "dvdrip", "hdrip", "cam", "ts",
        "amzn", "nf", "dsnp", "hmax", "atvp", "pcok", "hulu", "max", "proper", "repack", "extended", "imax", "uncut", "directors")
    private val resol = setOf("2160p", "4k", "uhd", "1080p", "720p", "480p")
    private val codec = setOf("x265", "hevc", "h265", "x264", "h264", "avc", "av1")

    private fun releaseScore(release: String, original: String): Int {
        val a = tokens(release); val b = tokens(original)
        var s = 0
        for (t in a.intersect(b)) s += when (t) { in strong -> 3; in resol -> 2; in codec -> 2; else -> if (t.length >= 3) 1 else 0 }
        // קבוצת השחרור (המילה אחרי המקף האחרון, למשל -YTS / -RARBG) – כמעט תמיד אותו תזמון
        val grpA = release.substringAfterLast('-', "").lowercase().split(splitRx).firstOrNull().orEmpty()
        if (grpA.length >= 2 && grpA in b && grpA !in resol && grpA !in codec) s += 4
        return s
    }

    fun pickBest(results: List<SubResult>): SubResult? = results.firstOrNull()

    suspend fun download(r: SubResult, q: SubQuery): SubtitleFile = withContext(Dispatchers.IO) {
        var raw = r.fetch()
        if (raw.bytes.size > 2 && raw.bytes[0] == 'P'.code.toByte() && raw.bytes[1] == 'K'.code.toByte()) {
            raw = unzip(raw.bytes, q)
        }
        if (raw.bytes.isEmpty()) throw IOException(L("קובץ ריק"))
        var ext = raw.name.substringAfterLast('.', "srt").lowercase()
        if (ext !in setOf("srt", "ass", "ssa", "vtt")) ext = "srt"
        var text = decode(raw.bytes, r.lang)
        if (ext == "srt" || ext == "vtt") {
            text = text.replace("\r\n", "\n").replace('\r', '\n')
            if (r.lang == "he" || r.lang == "ar") text = fixRtl(text)
        }
        SubtitleFile(text, ext, r.lang)
    }

    private fun unzip(bytes: ByteArray, q: SubQuery): RawSub {
        val entries = mutableListOf<Pair<String, ByteArray>>()
        ZipInputStream(ByteArrayInputStream(bytes)).use { z ->
            var e = z.nextEntry
            while (e != null) {
                if (!e.isDirectory) {
                    val ext = e.name.substringAfterLast('.', "").lowercase()
                    if (ext in setOf("srt", "ass", "ssa", "vtt")) entries += e.name to z.readBytes()
                }
                e = z.nextEntry
            }
        }
        if (entries.isEmpty()) throw IOException(L("אין קובץ כתוביות בארכיון"))
        if (q.isSeries && entries.size > 1) {
            val s = q.season ?: 1; val ep = q.episode ?: 1
            val pats = listOf("s%02de%02d".format(s, ep), "%dx%02d".format(s, ep), "e%02d".format(ep))
            for (p in pats) {
                entries.firstOrNull { it.first.lowercase().contains(p) }?.let { return RawSub(it.second, it.first) }
            }
        }
        val best = entries.sortedBy {
            when (it.first.substringAfterLast('.').lowercase()) { "srt" -> 0; "vtt" -> 1; else -> 2 }
        }.first()
        return RawSub(best.second, best.first)
    }

    /** UTF-8 אם תקין, אחרת קידוד אזורי (windows-1255 לעברית) */
    fun decode(b: ByteArray, lang: String): String {
        if (b.size >= 3 && b[0] == 0xEF.toByte() && b[1] == 0xBB.toByte() && b[2] == 0xBF.toByte())
            return String(b, 3, b.size - 3, Charsets.UTF_8)
        if (b.size >= 2 && b[0] == 0xFF.toByte() && b[1] == 0xFE.toByte())
            return String(b, 2, b.size - 2, Charsets.UTF_16LE)
        if (b.size >= 2 && b[0] == 0xFE.toByte() && b[1] == 0xFF.toByte())
            return String(b, 2, b.size - 2, Charsets.UTF_16BE)
        try {
            return Charsets.UTF_8.newDecoder()
                .onMalformedInput(CodingErrorAction.REPORT)
                .onUnmappableCharacter(CodingErrorAction.REPORT)
                .decode(ByteBuffer.wrap(b)).toString()
        } catch (e: CharacterCodingException) {
            // לא UTF-8 – ננסה קידוד אזורי
        }
        val cs = when (lang) {
            "he" -> "windows-1255"; "ar" -> "windows-1256"; "ru" -> "windows-1251"; "tr" -> "windows-1254"
            else -> "windows-1252"
        }
        return String(b, Charset.forName(cs))
    }

    private val rtlChars = Regex("[\\u0590-\\u05FF\\u0600-\\u06FF]")

    /** מתקן פיסוק בכתוביות עבריות (נקודה בתחילת שורה וכו') ע"י סימון כיווניות RTL */
    private const val PUNCT = ".,!?:;…"
    private val nikud = Regex("[\\u0591-\\u05BD\\u05BF\\u05C1\\u05C2\\u05C4\\u05C5\\u05C7]")
    private val tagRx = Regex("<[^>]*>|\\{[^}]*\\}")

    /**
     * עברית מימין לשמאל:
     * 1. קבצים רבים (קטעים/וויזדום ישנים) שמורים ב"סדר חזותי" לנגנים ישנים – הפיסוק בתחילת השורה
     *    ("!שלום לך") והמקף של דיאלוג בסוף. מזהים קובץ כזה ומעבירים את הפיסוק לסוף ואת המקף להתחלה.
     * 2. עוטפים כל שורה עברית ב-RLE…PDF כדי שתוצג תמיד מימין לשמאל.
     */
    fun fixRtl(text: String): String {
        // ניקוד לא מוצג על המסך (אם ינוקד – רק ברקע לקריינות)
        val lines = text.lines().map { it.replace("\u202B", "").replace("\u202C", "").replace(nikud, "") }
        val heb = lines.filter { rtlChars.containsMatchIn(it) }.map { tagRx.replace(it, "").trim() }.filter { it.isNotEmpty() }
        val startP = heb.count { it[0] in PUNCT }
        val endP = heb.count { it.last() in PUNCT }
        val visual = startP >= 3 && startP > endP
        return lines.joinToString("\n") { l ->
            if (!rtlChars.containsMatchIn(l)) l
            else "\u202B" + (if (visual) flipPunct(l) else l) + "\u202C"
        }
    }

    /** "!שלום לך" → "שלום לך!" ; "שלום -" → "- שלום" (שומר תגיות <i> בקצוות) */
    private fun flipPunct(line: String): String {
        var i = 0
        val pre = StringBuilder()
        while (true) {   // תגיות ורווחים בתחילה
            val m = tagRx.find(line, i)
            if (m != null && m.range.first == i) { pre.append(m.value); i = m.range.last + 1 }
            else if (i < line.length && line[i] == ' ') { pre.append(' '); i++ }
            else break
        }
        var j = line.length
        val sufParts = ArrayList<String>()
        while (j > i) {   // תגיות בסוף
            val tail = line.substring(i, j)
            val m = Regex("(<[^>]*>|\\{[^}]*\\})\\s*$").find(tail)
            if (m != null) { sufParts.add(0, tail.substring(m.range.first)); j = i + m.range.first } else break
        }
        var core = line.substring(i, j)
        val lead = core.takeWhile { it in PUNCT }
        core = core.drop(lead.length)
        var dash = false
        val t = core.trimEnd()
        if (t.endsWith("-") && t.length > 1) { dash = true; core = t.dropLast(1).trimEnd() }
        return pre.toString() + (if (dash) "- " else "") + core.trimEnd() + lead.reversed() + sufParts.joinToString("")
    }

    private val tsRx = Regex("""(\d{1,2}):(\d{2}):(\d{2})([,.])(\d{3})""")

    /** הטקסט אחרי הזזה/קצב – לחישוב זמני הכתוביות כפי שהם מוצגים */
    fun shiftedText(sf: SubtitleFile, offsetMs: Long, scale: Double): String =
        if (offsetMs == 0L && scale == 1.0) sf.text else shift(sf.text, offsetMs, scale)

    private fun shift(text: String, ms: Long, scale: Double = 1.0): String = tsRx.replace(text) { m ->
        val g = m.groupValues
        val t = (((g[1].toLong() * 3600 + g[2].toLong() * 60 + g[3].toLong()) * 1000 + g[5].toLong()) * scale).toLong().plus(ms)
            .coerceAtLeast(0)
        "%02d:%02d:%02d%s%03d".format(t / 3_600_000, (t / 60_000) % 60, (t / 1000) % 60, g[4], t % 1000)
    }

    // ---------- מטמון כתוביות: כתובית שנבחרה נשמרת לכל פריט ----------
    private fun cacheDir() = File(com.tbm.iptv.App.instance.filesDir, "subcache").apply { mkdirs() }
    private fun cacheFile(key: String) = File(cacheDir(), "${key.hashCode().toUInt()}.json")

    fun saveCache(key: String, sf: SubtitleFile, label: String) {
        runCatching {
            cacheFile(key).writeText(
                JSONObject().put("text", sf.text).put("ext", sf.ext).put("lang", sf.lang).put("label", label).toString()
            )
        }
    }

    fun loadCache(key: String): Pair<SubtitleFile, String>? = runCatching {
        val f = cacheFile(key)
        if (!f.exists()) return null
        val o = JSONObject(f.readText())
        val lang = o.optString("lang", "he")
        val txt = o.getString("text").let { if (lang == "he" || lang == "ar") fixRtl(it) else it }
        SubtitleFile(txt, o.optString("ext", "srt"), lang) to o.optString("label")
    }.getOrNull()

    fun clearCache(): Int {
        val files = cacheDir().listFiles() ?: return 0
        files.forEach { it.delete() }
        return files.size
    }

    /** בדיקת חיבור: חיפוש אמיתי של The Matrix (1999). מחזיר (הצלחה, הודעה) */
    suspend fun test(p: SubProvider): Pair<Boolean, String> = withContext(Dispatchers.IO) {
        if (!p.enabled()) return@withContext false to com.tbm.iptv.L("לא פעיל – חסר מפתח/התחברות או כבוי")
        val q = SubQuery("The Matrix", 1999, null, null, "tt0133093", listOf("he", "en"), "The.Matrix.1999.1080p.BluRay")
        val t0 = System.currentTimeMillis()
        try {
            val r = withTimeout(25_000) { p.search(q) }
            val ms = System.currentTimeMillis() - t0
            val he = r.count { it.lang == "he" }; val en = r.count { it.lang == "en" }
            if (r.isEmpty()) true to com.tbm.iptv.L("מחובר, אבל לא הוחזרו תוצאות ({0} מ\"ש)", ms)
            else true to com.tbm.iptv.L("מחובר ✓ – עברית: {0}, אנגלית: {1} ({2} מ\"ש)", he, en, ms)
        } catch (e: Exception) {
            val m = e.message ?: e.javaClass.simpleName
            false to when {
                e is kotlinx.coroutines.TimeoutCancellationException -> com.tbm.iptv.L("אין תגובה מהאתר (חריגת זמן)")
                e is java.net.UnknownHostException || m.contains("resolve host", true) -> com.tbm.iptv.L("האתר לא זמין ברשת שלך (DNS)")
                m.contains("401") || m.contains("403") -> com.tbm.iptv.L("נדחה – בדוק מפתח/סיסמה ({0})", m)
                m.contains("429") -> com.tbm.iptv.L("חרגת ממכסת הבקשות – נסה מאוחר יותר")
                else -> m
            }
        }
    }

    /** כותב את הכתובית לקובץ זמני (עם היסט זמן אם נדרש) */
    fun writeFile(sf: SubtitleFile, offsetMs: Long, dir: File, scale: Double = 1.0): File {
        dir.listFiles()?.filter { it.name.startsWith("sub_") }?.forEach { it.delete() }
        val text = if ((offsetMs != 0L || scale != 1.0) && sf.ext != "ass" && sf.ext != "ssa") shift(sf.text, offsetMs, scale) else sf.text
        return File(dir, "sub_${System.nanoTime()}.${sf.ext}").apply { writeText(text, Charsets.UTF_8) }
    }
}

/** חיפוש מזהה IMDb ללא מפתח API (שירות ההשלמה האוטומטית של IMDb) */
object Imdb {
    private val cache = ConcurrentHashMap<String, String>()

    fun find(title: String, year: Int?, series: Boolean): String? {
        if (title.isBlank()) return null
        val key = "$title|$year|$series"
        cache[key]?.let { return it }
        val clean = title.lowercase().replace(Regex("[^\\p{L}0-9 ]"), " ").replace(Regex("\\s+"), " ").trim()
        val variants = linkedSetOf(clean)
        listOf(':', '-', '–', '(').forEach { c ->
            val i = title.indexOf(c)
            if (i > 2) variants += title.substring(0, i).lowercase().replace(Regex("[^\\p{L}0-9 ]"), " ").replace(Regex("\\s+"), " ").trim()
        }
        for (v in variants) {
            if (v.isBlank()) continue
            val id = runCatching { findOne(v, title, year, series) }.getOrNull()
            if (id != null) { cache[key] = id; return id }
        }
        return null
    }

    private fun findOne(q: String, title: String, year: Int?, series: Boolean): String? {
        val first = q.first().let { if (it in 'a'..'z') it else 'x' }
        val url = "https://v3.sg.media-imdb.com/suggestion/$first/${Http.enc(q)}.json"
        val arr = JSONObject(Http.get(url)).optJSONArray("d") ?: return null
        var best: String? = null
        var bestScore = Int.MIN_VALUE
        for (i in 0 until arr.length()) {
            val o = arr.optJSONObject(i) ?: continue
            val id = o.optString("id")
            if (!id.startsWith("tt")) continue
            val type = o.optString("q").lowercase()
            val isSer = "series" in type
            val y = o.optInt("y", 0)
            var sc = 0
            if (isSer == series) sc += 40
            if (year != null && y != 0 && abs(y - year) <= 1) sc += 30
            if (o.optString("l").equals(title, true)) sc += 20
            sc -= i
            if (sc > bestScore) { bestScore = sc; best = id }
        }
        return best
    }
}
