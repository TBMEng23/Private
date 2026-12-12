package com.tbm.iptv.player

import android.content.Context
import kotlinx.coroutines.cancel
import kotlinx.coroutines.launch
import android.os.Handler
import android.os.Looper
import android.speech.tts.TextToSpeech
import android.speech.tts.UtteranceProgressListener
import android.speech.tts.Voice
import com.tbm.iptv.data.Prefs
import java.util.Locale

/** הגדרות קריינות (שלב א': קולות מותקנים, סגנונות, דוברים שונים) */
object VoiceCfg {
    /** auto = לפי הדובר (גבר/אישה/ילד לפי הטקסט), narrator = קול אחד רגיל, man / woman / child = סגנון קבוע */
    var style: String
        get() = Prefs.str("voice_style", "auto")
        set(v) = Prefs.setStr("voice_style", v)
    /** קול שונה לכל צד בדיאלוג (שורות שמתחילות במקף) */
    var multi: Boolean
        get() = Prefs.bool("voice_multi", true)
        set(v) = Prefs.setBool("voice_multi", v)
    /** שם הקול לגבר / לאישה ("" = ברירת מחדל) */
    var maleVoice: String
        get() = Prefs.str("voice_male", "")
        set(v) = Prefs.setStr("voice_male", v)
    var femaleVoice: String
        get() = Prefs.str("voice_female", "")
        set(v) = Prefs.setStr("voice_female", v)
}

enum class Speaker(val pitch: Float, val rate: Float) {
    NARRATOR(1.0f, 1.0f), MAN(0.82f, 0.98f), WOMAN(1.18f, 1.0f), CHILD(1.55f, 1.08f),
    // מבוגרים (סבא / סבתא): קול נמוך ואיטי יותר מגבר/אישה רגילים
    OLD_MAN(0.70f, 0.88f), OLD_WOMAN(0.98f, 0.88f),
    // ילד (בן) – קול גברי בגובה של ילד; CHILD נשאר לילדה / ילד שמינו לא ידוע
    BOY(1.35f, 1.06f)
}

/** זיהוי מגדר הדובר מתוך הדקדוק העברי ("אני הולכת" / "אני הולך", "אני בטוחה" / "אני בטוח") */
object HebGender {
    private val neutralH = setOf("רוצה", "רואה", "עושה", "קונה", "שותה", "בוכה", "עונה", "נראה", "מנסה", "מקווה", "מצפה",
        "מודה", "נהנה", "שונה", "מסכים", "פה", "כאן", "שם", "זה", "זאת", "לה", "לו", "בה", "מה", "מתה")
    private val skip = setOf("לא", "כבר", "עוד", "גם", "רק", "פשוט", "באמת", "ממש", "בכלל", "עדיין", "כן", "די", "כל", "כך", "מאוד", "נורא")
    // מילים שקיימות רק בנקבה (פעלי ל"ה בהווה כמו מחכה/עולה/בונה זהים בזכר ובנקבה – לא נספרים)
    private val femOnly = setOf("יכולה", "צריכה", "חייבת", "מוכנה", "בטוחה", "עייפה", "שמחה", "מצטערת", "אחראית", "רעבה", "צמאה",
        "עסוקה", "מאוהבת", "נשואה", "גרושה", "בהריון", "אמא", "ילדה", "אישה", "בחורה", "חכמה", "מאושרת", "מבולבלת", "מפחדת",
        "מסוגלת", "רגילה")
    private val mascOnly = setOf("יכול", "צריך", "חייב", "מוכן", "בטוח", "עייף", "שמח", "מצטער", "אחראי", "רעב", "צמא", "עסוק",
        "מאוהב", "נשוי", "גרוש", "אבא", "ילד", "בחור", "גבר", "חכם", "מאושר", "מבולבל", "מפחד", "מסוגל", "רגיל")
    private val femVerbsPast = Regex("(?:^|\\s)(?:אני\\s+)?(?:\\S+)תי\\s+(?:מוכנה|בטוחה|עייפה|רעבה|עסוקה)")

    /** +1 אישה, -1 גבר, 0 לא ידוע */
    fun detect(text: String): Int {
        val words = text.replace(Regex("[^\\u0590-\\u05FF\\s]"), " ").split(Regex("\\s+")).filter { it.isNotBlank() }
        var score = 0
        for (i in words.indices) {
            if (words[i] != "אני" && words[i] != "שאני" && words[i] != "כשאני") continue
            var j = i + 1
            while (j < words.size && words[j] in skip) j++
            val w = words.getOrNull(j)?.removePrefix("ה") ?: continue
            if (w.length < 3) continue
            when {
                w in femOnly -> score += 2
                w in mascOnly -> score -= 2
                w in neutralH -> {}
                // הווה נקבה: הולכת, יודעת, אוהבת (לא -ות של רבים)
                w.endsWith("ת") && !w.endsWith("ות") && w.length >= 4 -> score += 1
                // -ה לבד לא מעיד על מין (מחכה / עולה / בונה זהים בזכר ובנקבה)
                w.endsWith("ה") -> {}
                w.startsWith("מ") && w.length >= 4 -> score -= 1
                w.length >= 4 && (w.startsWith("הו") || w.startsWith("יו") || w.startsWith("או")) -> score -= 1   // הולך / יודע / אוהב
            }
        }
        if (femVerbsPast.containsMatchIn(text)) score += 1
        return Integer.signum(score)
    }
}

/** קריינות AI: מקריא את הכתובית בקול ומנמיך את הקול המקורי בזמן הדיבור */
class VoiceOver(
    private val ctx: Context,
    private val onDuck: (Boolean) -> Unit,
    private val onMissingVoice: (String) -> Unit,
) : TextToSpeech.OnInitListener {
    private val main = Handler(Looper.getMainLooper())
    private val scope = kotlinx.coroutines.CoroutineScope(kotlinx.coroutines.Dispatchers.Main + kotlinx.coroutines.SupervisorJob())
    private var elJob: kotlinx.coroutines.Job? = null
    private var mp: android.media.MediaPlayer? = null
    private var elFailToast = 0L
    init { AudioTap.pitchOn = true }
    private val tts = TextToSpeech(ctx.applicationContext, this)
    private var ready = false
    private var lang = "he"
    private var last = ""
    private var speaking = 0
    private var voices: List<Voice> = emptyList()
    /** מגדר אחרון שזוהה לכל צד בדיאלוג (לרציפות כשאין רמז בטקסט) */
    private val lastGender = intArrayOf(0, 0)
    /** הדובר הנוכחי לכל צד – משנים רק כשיש סימן ברור (מונע החלפות קול מיותרות) */
    private val cur = arrayOf(Speaker.NARRATOR, Speaker.NARRATOR)
    private var lastCueAt = 0L

    override fun onInit(status: Int) {
        if (status != TextToSpeech.SUCCESS) { main.post { onMissingVoice("TTS") }; return }
        ready = true
        tts.setOnUtteranceProgressListener(object : UtteranceProgressListener() {
            override fun onStart(id: String?) { if (id?.startsWith("s") == true) return; main.post { speaking++; onDuck(true) } }
            override fun onDone(id: String?) {
                if (id?.startsWith("s") == true) { main.post { synthDone(id, true) }; return }
                main.post { speaking = (speaking - 1).coerceAtLeast(0); if (speaking == 0) onDuck(false) } }
            @Deprecated("Deprecated in Java")
            override fun onError(id: String?) {
                if (id?.startsWith("s") == true) { main.post { synthDone(id, false) }; return }
                main.post { speaking = 0; onDuck(false) } }
            override fun onStop(id: String?, interrupted: Boolean) {
                if (id?.startsWith("s") == true) { main.post { synthStopped(id) }; return }
                main.post { speaking = 0; onDuck(false) } }
        })
        applyLang()
    }

    private fun applyLang() {
        if (!ready) return
        val r = tts.setLanguage(localeOf(lang))
        if (r == TextToSpeech.LANG_MISSING_DATA || r == TextToSpeech.LANG_NOT_SUPPORTED) main.post { onMissingVoice(lang) }
        voices = voicesFor(tts, lang)
    }

    fun setLanguage(l: String) {
        if (l == lang) return
        lang = l; applyLang()
    }

    private fun voiceFor(s: Speaker): Voice? {
        val name = when (s) { Speaker.MAN, Speaker.OLD_MAN, Speaker.BOY -> VoiceCfg.maleVoice; Speaker.WOMAN, Speaker.CHILD, Speaker.OLD_WOMAN -> VoiceCfg.femaleVoice; else -> "" }
        return voices.firstOrNull { it.name == name } ?: voices.firstOrNull { !it.isNetworkConnectionRequired } ?: voices.firstOrNull()
    }

    private fun clean(s: String) = s.replace(Regex("[\\u200E\\u200F\\u202A-\\u202E\\u2066-\\u2069]"), "")
        .replace(Regex("<[^>]+>"), "").replace(Regex("\\{[^}]*\\}"), "")
        .replace(Regex("\\[[^\\]]*]|\\([^)]*\\)"), "")   // תיאורי קול לכבדי שמיעה
        .trim()

    // ================= דיבוב מתוזמן: ייצור מראש לקבצים + ניגון בזמן הכתובית =================
    class DubSource(val key: String, val text: () -> String)
    private class DCue(val start: Long, val end: Long, val text: String, val parent: String, val seg: Int, val slot: Long) {
        var file: java.io.File? = null; var dur = 0L; var lead = 0L; var state = 0   // 0 לא נוצר, 1 בייצור, 2 מוכן, 3 נכשל
    }
    private var srcFn: (() -> DubSource?)? = null
    private var posFn: () -> Long = { 0L }
    private var playFn: () -> Boolean = { false }
    private var dubKey = ""
    private var gen = 0
    private var dcues: List<DCue> = emptyList()
    private var nextIdx = 0
    private var lastPos = -1L
    private var synthIdx = -1
    private var synthAt = 0L
    private var azDownUntil = 0L
    private var azBusy = false
    private var loopJob: kotlinx.coroutines.Job? = null
    private val dubDir by lazy { java.io.File(ctx.cacheDir, "dub").apply { mkdirs() } }
    /** פעיל = יש כתובית חיצונית עם זמנים; אז הקריינות לא תלויה באירועי הכתובית */
    val timedActive get() = dcues.isNotEmpty()

    fun attachTimed(src: () -> DubSource?, pos: () -> Long, playing: () -> Boolean) {
        srcFn = src; posFn = pos; playFn = playing
        if (loopJob?.isActive == true) return
        // בדיקה כל 50ms – כדי שהשורה תיכנס בדיוק בתחילת הכתובית
        loopJob = scope.launch { while (true) { runCatching { tick() }; kotlinx.coroutines.delay(50) } }
    }

    private val tsRx = Regex("""(\d{1,2}):(\d{2}):(\d{2})[,.](\d{3})\s*-->\s*(\d{1,2}):(\d{2}):(\d{2})[,.](\d{3})""")

    /** SRT/VTT → שורות מתוזמנות; דיאלוג (שורות עם מקף) מתפצל לדוברים, הזמן מתחלק לפי אורך הטקסט */
    private fun parse(text: String): List<DCue> {
        val out = ArrayList<DCue>()
        val blocks = text.replace("\r", "").split(Regex("\n\\s*\n"))
        val raw = ArrayList<Triple<Long, Long, String>>()
        for (b in blocks) {
            val lines = b.lines()
            val ti = lines.indexOfFirst { tsRx.containsMatchIn(it) }
            if (ti < 0) continue
            val g = tsRx.find(lines[ti])!!.groupValues.drop(1).map { it.toLong() }
            val s = (g[0] * 3600 + g[1] * 60 + g[2]) * 1000 + g[3]
            val e = (g[4] * 3600 + g[5] * 60 + g[6]) * 1000 + g[7]
            val body = clean(lines.drop(ti + 1).joinToString("\n"))
            if (e > s && body.isNotBlank()) raw += Triple(s, e, body)
        }
        raw.sortBy { it.first }
        for ((k, r) in raw.withIndex()) {
            val (s, e, body) = r
            val nextStart = raw.getOrNull(k + 1)?.first ?: (e + 1500)
            val slotEnd = minOf(nextStart, e + 1200).coerceAtLeast(e)
            val lines = body.lines().map { it.trim() }.filter { it.isNotEmpty() }
            val segs = ArrayList<String>()
            if (VoiceCfg.multi && lines.size > 1 && lines.any { it.startsWith("-") || it.startsWith("–") })
                lines.forEach { l -> if (l.startsWith("-") || l.startsWith("–") || segs.isEmpty()) segs += l.trimStart('-', '–', ' ') else segs[segs.lastIndex] += " $l" }
            else segs += lines.joinToString(" ").trimStart('-', '–', ' ')
            val flat = lines.joinToString(" ")
            val total = segs.sumOf { it.length }.coerceAtLeast(1)
            var t = s
            segs.forEachIndexed { i, sg ->
                if (sg.isBlank()) return@forEachIndexed
                val span = (slotEnd - s) * sg.length / total
                out += DCue(t, if (i == segs.lastIndex) e else t + span, sg, flat, i, if (i == segs.lastIndex) slotEnd - t else span)
                t += span
            }
        }
        return out
    }

    private fun resetTimed() {
        gen++; nextIdx = 0; lastPos = -1L; synthIdx = -1
        stopMp()
        dubDir.listFiles()?.forEach { it.delete() }
    }

    private suspend fun tick() {
        if (!ready) return
        val src = srcFn?.invoke()
        if (src == null) { if (dcues.isNotEmpty()) { dcues = emptyList(); dubKey = ""; resetTimed() }; return }
        if (src.key != dubKey) {
            dubKey = src.key
            val list = kotlinx.coroutines.withContext(kotlinx.coroutines.Dispatchers.Default) { parse(src.text()) }
            val old = dcues
            if (old.size == list.size && old.isNotEmpty() && old.indices.all { old[it].text == list[it].text && old[it].seg == list[it].seg }) {
                // רק הזמנים זזו (סנכרון לפי פס הקול / הזזה ידנית): שומרים את כל מה שכבר הוכן ברקע ורק מעדכנים זמנים
                for (i in list.indices) { val o = old[i]; val n = list[i]; n.file = o.file; n.dur = o.dur; n.lead = o.lead; n.state = o.state }
                stopMp(); dcues = list
                val p0 = posFn(); nextIdx = list.indexOfFirst { it.end > p0 }.let { if (it < 0) list.size else it }; lastPos = p0
            } else {
                resetTimed(); dcues = list
                cur[0] = Speaker.NARRATOR; cur[1] = Speaker.NARRATOR
            }
        }
        val cues = dcues
        if (cues.isEmpty()) return
        val p = posFn()
        // קפיצה בזמן (דילוג/חזרה) – עוצרים ומתחילים מהמקום החדש
        if (lastPos >= 0 && (p < lastPos - 1500 || p > lastPos + 4000)) {
            stopMp(); nextIdx = cues.indexOfFirst { it.end > p }.let { if (it < 0) cues.size else it }
        }
        lastPos = p
        if (playFn()) {
            while (nextIdx < cues.size && cues[nextIdx].start + 700 < p) nextIdx++   // פספסנו (לא היה מוכן בזמן)
            val c = cues.getOrNull(nextIdx)
            if (c != null && c.start - 60 <= p && c.state == 2) {
                nextIdx++
                c.file?.let { f -> if (f.exists()) playTimed(f, ((c.dur - c.lead).toFloat() / c.slot.coerceAtLeast(400)).coerceIn(1f, 1.6f), c.lead) }
            }
        }
        // ייצור מראש: עד 2 דקות קדימה, שורה אחת בכל פעם
        if (synthIdx >= 0 && System.currentTimeMillis() - synthAt > 10_000) { cues.getOrNull(synthIdx)?.state = 3; synthIdx = -1 }
        if (synthIdx < 0) {
            for (i in nextIdx until cues.size) {
                val c = cues[i]
                if (c.start > p + 120_000) break
                if (c.state == 0) {
                    // Azure עמוס (429 – יותר מדי בקשות במסלול החינמי): מחכים כמה שניות; רק שורה שמתחילה ממש עכשיו עוברת לקול המובנה
                    if (Azure.enabled && System.currentTimeMillis() < azDownUntil && azBusy && c.start - p > 3_000) break
                    // ניקוד לפני ההקראה: מבקשים קבוצת שורות קרובות ומחכים לה עד 8 שניות (אחרת מקריאים בלי)
                    if (Nikud.pending(c.text)) {
                        Nikud.request(cues.subList(i, minOf(i + 40, cues.size)).map { it.text })
                        if (Nikud.busySince != 0L && System.currentTimeMillis() - Nikud.busySince < 8_000) break
                    }
                    synth(i, c); break
                }
            }
        }
        // ניקוי: קבצים של שורות שעברו לפני יותר מחצי דקה (נוצרים מחדש בחינם אם חוזרים אחורה)
        for (i in 0 until nextIdx) {
            val c = cues[i]
            if (c.state == 2 && c.end < p - 30_000) { c.file?.delete(); c.file = null; c.state = 0 }
        }
    }

    private fun synth(i: Int, c: DCue) {
        val who = if (VoiceCfg.style == "auto") Characters.speakersFor(c.parent) else null
        val ci = who?.let { it.getOrNull(c.seg) ?: it[0] } ?: -1
        val sp = if (ci >= 0) charSpeaker(ci) else decide(c.text, c.seg.coerceAtMost(1), null, false)
        val f = java.io.File(dubDir, "g${gen}_$i.wav")
        c.state = 1; synthIdx = i; synthAt = System.currentTimeMillis()
        if (Azure.enabled && System.currentTimeMillis() > azDownUntil) {
            // קולות Azure אמיתיים (גבר / אישה); ילד וסבא/סבתא – אותם קולות בגובה וקצב אחרים
            val g = gen; val say = Nikud.get(c.text) ?: c.text
            scope.launch {
                val err = kotlinx.coroutines.withContext(kotlinx.coroutines.Dispatchers.IO) {
                    runCatching { Azure.synth(say, sp, f) }.exceptionOrNull()
                }
                if (err == null) { azBusy = false; synthDone("s$g:$i", true) }
                else if (g == gen) {
                    val busy = err.message?.contains("429") == true
                    azBusy = busy
                    azDownUntil = System.currentTimeMillis() + if (busy) 4_000 else 60_000
                    if (synthIdx == i) synthIdx = -1
                    if (c.state == 1) c.state = 0      // ינסה שוב בקול המובנה
                    if (!busy && System.currentTimeMillis() - elFailToast > 60_000) { elFailToast = System.currentTimeMillis(); onMissingVoice(err.message ?: "Azure") }
                }
            }
            return
        }
        voiceFor(sp)?.let { runCatching { tts.voice = it } }
        tts.setPitch(sp.pitch)
        tts.setSpeechRate(Prefs.voiceRate * sp.rate)
        val r = runCatching { tts.synthesizeToFile(Nikud.get(c.text) ?: c.text, android.os.Bundle(), f, "s$gen:$i") }.getOrDefault(TextToSpeech.ERROR)
        if (r != TextToSpeech.SUCCESS) { c.state = 3; synthIdx = -1 }
    }

    private fun synthDone(id: String, ok: Boolean) {
        val (g, i) = id.removePrefix("s").split(":").map { it.toIntOrNull() ?: -1 }.let { it[0] to it.getOrElse(1) { -1 } }
        if (g != gen) return
        if (synthIdx == i) synthIdx = -1
        val c = dcues.getOrNull(i) ?: return
        val f = java.io.File(dubDir, "g${g}_$i.wav")
        if (!ok || !f.exists() || f.length() < 100) { c.state = 3; return }
        c.file = f; c.dur = wavMs(f); c.lead = leadMs(f); c.state = 2
    }

    private fun synthStopped(id: String) {
        val p = id.removePrefix("s").split(":"); if (p.getOrNull(0)?.toIntOrNull() != gen) return
        val i = p.getOrNull(1)?.toIntOrNull() ?: return
        if (synthIdx == i) synthIdx = -1
        dcues.getOrNull(i)?.let { if (it.state == 1) it.state = 0 }
    }

    private fun wavMs(f: java.io.File): Long = runCatching {
        val h = ByteArray(44); f.inputStream().use { it.read(h) }
        val bb = java.nio.ByteBuffer.wrap(h).order(java.nio.ByteOrder.LITTLE_ENDIAN)
        val ch = bb.getShort(22).toInt(); val rate = bb.getInt(24); val bits = bb.getShort(34).toInt()
        (f.length() - 44) * 1000 / (rate.toLong() * ch * (bits / 8)).coerceAtLeast(1)
    }.getOrDefault(0L)

    /** השקט שבתחילת קובץ הדיבור (מנוע הדיבור מוסיף אותו) – מדלגים עליו כדי שהמילה הראשונה תיכנס בזמן */
    private fun leadMs(f: java.io.File): Long = runCatching {
        val b = f.readBytes(); if (b.size < 46) return 0L
        val bb = java.nio.ByteBuffer.wrap(b).order(java.nio.ByteOrder.LITTLE_ENDIAN)
        val ch = bb.getShort(22).toInt().coerceAtLeast(1); val rate = bb.getInt(24); val bits = bb.getShort(34).toInt()
        if (bits != 16 || rate <= 0) return 0L
        var i = 44
        while (i + 1 < b.size && kotlin.math.abs(bb.getShort(i).toInt()) < 900) i += 2
        val ms = (i - 44).toLong() / 2 / ch * 1000 / rate
        (ms - 30).coerceIn(0L, 600L)
    }.getOrDefault(0L)

    /** ניגון שורה מוכנה; אם הקודמת עוד מדברת – החדשה גוברת */
    private fun playTimed(f: java.io.File, speed: Float, lead: Long = 0L) {
        stopMp()
        val p = android.media.MediaPlayer()
        mp = p
        runCatching {
            p.setDataSource(f.path)
            p.setOnPreparedListener {
                runCatching { it.playbackParams = it.playbackParams.setSpeed(speed) }
                if (lead > 0) runCatching { it.seekTo(lead.toInt()) }
                speaking++; onDuck(true); it.start()
            }
            p.setOnCompletionListener {
                speaking = (speaking - 1).coerceAtLeast(0); if (speaking == 0) onDuck(false)
                it.release(); if (mp === it) mp = null
            }
            p.setOnErrorListener { m, _, _ -> speaking = 0; onDuck(false); m.release(); if (mp === m) mp = null; true }
            p.prepareAsync()
        }.onFailure { runCatching { p.release() }; if (mp === p) mp = null }
    }

    /** נקרא בכל שינוי כתובית */
    fun speak(raw: String) {
        if (!ready || timedActive) return
        val body = clean(raw)
        val flat = body.replace('\n', ' ').trim()
        if (flat.isBlank() || flat == last) return
        last = flat
        // פיצול לדוברים: כל שורה שמתחילה במקף היא דובר אחר
        val lines = body.lines().map { it.trim() }.filter { it.isNotEmpty() }
        val segs = ArrayList<String>()
        if (VoiceCfg.multi && lines.count { it.startsWith("-") || it.startsWith("–") } >= 1 && lines.size > 1) {
            lines.forEach { l -> if (l.startsWith("-") || l.startsWith("–") || segs.isEmpty()) segs += l.trimStart('-', '–', ' ') else segs[segs.lastIndex] += " $l" }
        } else segs += flat.trimStart('-', '–', ' ')
        tts.stop()
        val now = System.currentTimeMillis()
        val cont = segs.size == 1 && now - lastCueAt < 2_500
        lastCueAt = now
        val who = if (VoiceCfg.style == "auto") Characters.speakersFor(flat) else null
        if (Eleven.enabled) { speakEleven(segs, who, cont); return }
        segs.forEachIndexed { i, text ->
            if (text.isBlank()) return@forEachIndexed
            val ci = who?.let { it.getOrNull(i) ?: it[0] } ?: -1
            val sp = if (ci >= 0) charSpeaker(ci) else decide(text, i.coerceAtMost(1), null, cont)
            voiceFor(sp)?.let { runCatching { tts.voice = it } }
            tts.setPitch(sp.pitch)
            tts.setSpeechRate(Prefs.voiceRate * sp.rate)
            tts.speak(Nikud.get(text) ?: text, if (i == 0) TextToSpeech.QUEUE_FLUSH else TextToSpeech.QUEUE_ADD, null, "c${System.nanoTime()}")
        }
    }

    /** סיווג לפי גובה הקול שנשמע עכשיו בסרט – רק כשהוא ברור (באזור האפור מחזיר null ושומרים על הדובר הקודם) */
    private fun pitchSpeaker(sinceMs: Long): Speaker? {
        val hz = AudioTap.pitchSince(sinceMs, 6) ?: return null
        // קול גבוה מאוד יכול להיות גם גבר צועק – לא מסיקים ממנו "ילד" (ילדים מזוהים מניתוח הדמויות)
        return when { hz < 150f -> Speaker.MAN; hz in 190f..270f -> Speaker.WOMAN; else -> null }
    }

    /** דמות שזוהתה בניתוח העלילה → סוג קול */
    private fun charSpeaker(ci: Int): Speaker {
        val ch = Characters.current?.chars?.getOrNull(ci) ?: return Speaker.NARRATOR
        return when {
            ch.age == "child" && ch.gender < 0 -> Speaker.BOY
            ch.age == "child" -> Speaker.CHILD
            ch.age == "old" && ch.gender > 0 -> Speaker.OLD_WOMAN
            ch.age == "old" && ch.gender < 0 -> Speaker.OLD_MAN
            ch.gender > 0 -> Speaker.WOMAN; ch.gender < 0 -> Speaker.MAN; else -> Speaker.NARRATOR
        }
    }

    /** קול ElevenLabs קבוע לדמות: הדמות הראשית מכל מין מקבלת את הקול שנבחר בהגדרות, האחרות – קולות אחרים מאותו מין */
    private fun charVoice(ci: Int): String {
        val cast = Characters.current ?: return ""
        cast.voice[ci]?.let { return it }
        val ch = cast.chars.getOrNull(ci) ?: return ""
        fun grp(c: Characters.Ch) = when {
            c.age == "child" -> "child"
            c.age == "old" && c.gender > 0 -> "ow"; c.age == "old" && c.gender < 0 -> "om"
            c.gender > 0 -> "f"; c.gender < 0 -> "m"; else -> "u"
        }
        val g = grp(ch)
        val role = when (g) { "child" -> "child"; "ow" -> "old_woman"; "om" -> "old_man"; "f" -> "woman"; "m" -> "man"; else -> "narrator" }
        val roleV = Eleven.voiceFor(role)
        val all = Eleven.cached()
        val pool = when (g) {
            // סבא / סבתא: קודם קולות מבוגרים מאותו מין (לפי התווית ב-ElevenLabs)
            "ow" -> all.filter { it.gender == "female" && it.age == "old" }
            "om" -> all.filter { it.gender == "male" && it.age == "old" }
            else -> all.filter { v -> when (g) { "f", "child" -> v.gender == "female" && v.age != "old"; "m" -> v.gender == "male" && v.age != "old"; else -> false } }
        }.map { it.id }.filter { it != roleV && it != Eleven.voiceFor("narrator") }
        val ordered = (listOf(roleV) + pool).filter { it.isNotBlank() }.distinct()
        val rank = cast.chars.withIndex().filter { grp(it.value) == g }.sortedByDescending { it.value.lines }.indexOfFirst { it.index == ci }
        val v = if (ordered.isEmpty()) "" else ordered[rank.coerceAtLeast(0) % ordered.size]
        cast.voice[ci] = v
        return v
    }

    /** ייצוב: דקדוק ברור → מגדר; צד שני בדיאלוג → הפוך מהראשון; קול מקורי ברור ושונה → מחליף; אחרת – אותו דובר */
    private fun decide(text: String, slot: Int, heard: Speaker?, cont: Boolean): Speaker {
        when (VoiceCfg.style) {
            "narrator" -> return Speaker.NARRATOR; "man" -> return Speaker.MAN
            "woman" -> return Speaker.WOMAN; "child" -> return Speaker.CHILD
        }
        val g = HebGender.detect(text)
        val sp = when {
            g > 0 -> if (cur[slot] == Speaker.CHILD) Speaker.CHILD else Speaker.WOMAN
            g < 0 -> if (cur[slot] == Speaker.BOY) Speaker.BOY else Speaker.MAN
            // דובר שני בדיאלוג: לא מניחים מין הפוך (שני גברים מדברים הרבה) – לפי הקול שנשמע, אחרת הקודם שלו, אחרת גבר
            slot == 1 -> heard ?: if (cur[1] == Speaker.NARRATOR) Speaker.MAN else cur[1]
            heard != null && heard != cur[slot] -> heard
            cont -> cur[slot]
            heard != null -> heard
            else -> cur[slot]
        }
        cur[slot] = sp
        return sp
    }

    /** ElevenLabs: מחכים רגע לשמוע את הקול המקורי (גובה → גבר/אישה/ילד), מייצרים ומנגנים */
    private fun speakEleven(segs: List<String>, who: IntArray?, cont: Boolean) {
        elJob?.cancel(); stopMp()
        val cueAt = System.currentTimeMillis()
        elJob = scope.launch {
            val auto = VoiceCfg.style == "auto"
            // כשהדמויות ידועות מהניתוח – לא צריך להקשיב לקול המקורי
            if (auto && who == null) kotlinx.coroutines.delay(450)
            val heard = if (auto && who == null) pitchSpeaker(cueAt - 150) else null
            for ((i, text) in segs.withIndex()) {
                if (text.isBlank()) continue
                val ci = who?.let { it.getOrNull(i) ?: it[0] } ?: -1
                val sp = if (ci >= 0) charSpeaker(ci) else decide(text, i.coerceAtMost(1), if (i == 0) heard else null, cont)
                val role = when (sp) { Speaker.MAN -> "man"; Speaker.WOMAN -> "woman"; Speaker.CHILD -> "child"; Speaker.BOY -> "child"; Speaker.OLD_MAN -> "old_man"; Speaker.OLD_WOMAN -> "old_woman"; else -> "narrator" }
                val vid = (if (ci >= 0) charVoice(ci) else "").ifBlank { Eleven.voiceFor(role) }.ifBlank { Eleven.voiceFor("narrator") }
                if (vid.isBlank()) { fallbackDevice(text, sp); continue }
                val f = try {
                    kotlinx.coroutines.withContext(kotlinx.coroutines.Dispatchers.IO) { Eleven.synth(Nikud.get(text) ?: text, vid, lang) }
                } catch (e: Exception) {
                    if (e is kotlinx.coroutines.CancellationException) throw e
                    if (System.currentTimeMillis() - elFailToast > 60_000) { elFailToast = System.currentTimeMillis(); onMissingVoice("ElevenLabs: " + (e.message ?: "")) }
                    fallbackDevice(text, sp); continue
                }
                playFile(f)
            }
        }
    }

    private fun fallbackDevice(text: String, sp: Speaker) {
        voiceFor(sp)?.let { runCatching { tts.voice = it } }
        tts.setPitch(sp.pitch); tts.setSpeechRate(Prefs.voiceRate * sp.rate)
        tts.speak(text, TextToSpeech.QUEUE_ADD, null, "c${System.nanoTime()}")
    }

    private suspend fun playFile(f: java.io.File) = kotlinx.coroutines.suspendCancellableCoroutine<Unit> { cont ->
        val p = android.media.MediaPlayer()
        mp = p
        runCatching {
            p.setDataSource(f.path)
            p.setOnPreparedListener {
                runCatching { it.playbackParams = it.playbackParams.setSpeed(Prefs.voiceRate.coerceIn(0.7f, 1.6f)) }
                speaking++; onDuck(true); it.start()
            }
            p.setOnCompletionListener {
                speaking = (speaking - 1).coerceAtLeast(0); if (speaking == 0) onDuck(false)
                it.release(); if (mp === it) mp = null
                if (cont.isActive) cont.resumeWith(Result.success(Unit))
            }
            p.setOnErrorListener { mp2, _, _ ->
                speaking = 0; onDuck(false); mp2.release(); if (mp === mp2) mp = null
                if (cont.isActive) cont.resumeWith(Result.success(Unit)); true
            }
            p.prepareAsync()
        }.onFailure { if (cont.isActive) cont.resumeWith(Result.success(Unit)) }
        cont.invokeOnCancellation { main.post { stopMp() } }
    }

    private fun stopMp() {
        mp?.let { runCatching { it.stop() }; runCatching { it.release() } }
        mp = null
        if (speaking > 0) { speaking = 0; onDuck(false) }
    }

    private fun speakerFor(text: String, slot: Int): Speaker = when (VoiceCfg.style) {
        "narrator" -> Speaker.NARRATOR
        "man" -> Speaker.MAN
        "woman" -> Speaker.WOMAN
        "child" -> Speaker.CHILD
        else -> {
            val g = HebGender.detect(text).let { if (it == 0) lastGender[slot] else it }
            lastGender[slot] = g
            when {
                g > 0 -> Speaker.WOMAN
                g < 0 -> Speaker.MAN
                // בלי רמז: בדיאלוג – הצד השני מקבל קול שונה מהראשון
                slot == 1 -> if (lastGender[0] < 0) Speaker.WOMAN else Speaker.MAN
                else -> Speaker.NARRATOR
            }
        }
    }

    fun stop() {
        last = ""
        cur[0] = Speaker.NARRATOR; cur[1] = Speaker.NARRATOR
        elJob?.cancel(); stopMp()
        if (ready) tts.stop()
        speaking = 0
        onDuck(false)
    }

    fun shutdown() {
        AudioTap.pitchOn = false
        loopJob?.cancel(); runCatching { dubDir.listFiles()?.forEach { it.delete() } }
        elJob?.cancel(); stopMp(); scope.cancel()
        runCatching { tts.stop(); tts.shutdown() }
    }

    companion object {
        fun localeOf(l: String): Locale = when (l) {
            "he", "iw" -> Locale("iw", "IL")
            "ar" -> Locale("ar")
            "en" -> Locale.US
            else -> Locale(l)
        }

        /** הקולות המותקנים לשפה (עברית: iw/he) */
        fun voicesFor(tts: TextToSpeech, l: String): List<Voice> {
            val want = if (l == "he" || l == "iw") setOf("iw", "he", "heb") else setOf(l, localeOf(l).isO3Language)
            return runCatching {
                tts.voices.orEmpty().filter { v ->
                    (v.locale.language in want || runCatching { v.locale.isO3Language }.getOrNull() in want) &&
                        !v.features.orEmpty().contains(TextToSpeech.Engine.KEY_FEATURE_NOT_INSTALLED)
                }.sortedWith(compareBy({ it.isNetworkConnectionRequired }, { it.name }))
            }.getOrDefault(emptyList())
        }

        /** שם ידידותי לקול */
        fun label(v: Voice, i: Int): String {
            val net = if (v.isNetworkConnectionRequired) " · ☁ " + com.tbm.iptv.L("רשת (איכותי יותר)") else ""
            return com.tbm.iptv.L("קול {0}", i + 1) + " (" + v.name.substringAfter("-x-", v.name).take(16) + ")" + net
        }
    }
}
