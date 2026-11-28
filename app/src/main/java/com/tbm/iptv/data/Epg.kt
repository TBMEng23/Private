package com.tbm.iptv.data

import com.tbm.iptv.L

import android.database.sqlite.SQLiteDatabase
import android.util.Xml
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import org.xmlpull.v1.XmlPullParser
import java.io.BufferedInputStream
import java.io.File
import java.io.InputStream
import java.util.Calendar
import java.util.TimeZone
import java.util.zip.GZIPInputStream

/** מדריך שידורים מלא מ-XMLTV (Xtream xmltv.php, url-tvg של M3U, או כתובת ידנית) */
object Epg {
    /*
     * המדריך נשמר בקובץ מסד נתונים במכשיר (כמו ב-TiviMate / Kodi) ולא בזיכרון:
     *  • בזיכרון רק אינדקס קטן (איזה ערוצים יש) + מטמון של הערוצים שמוצגים עכשיו
     *  • בפתיחה הבאה – אין צורך לנתח מחדש את קובץ ה-XML הענק; נבנה מחדש רק כשהקובץ מתעדכן
     *  • הזמנים נשמרים כמו בקובץ; תיקון שעות מוחל בקריאה (שינוי תיקון לא דורש בנייה מחדש)
     */
    @Volatile private var db: SQLiteDatabase? = null
    @Volatile private var dbPath: String? = null
    /** ערוצים שיש להם תוכניות במדריך */
    @Volatile private var chans: Set<String> = emptySet()
    @Volatile private var nameIndex: Map<String, String> = emptyMap()
    /** שם "מנורמל חזק" (בלי IL:/HD/VIP/RAW/BOX/סוגריים, עברית→אנגלית) → מזהה ערוץ במדריך */
    @Volatile private var strongIndex: Map<String, String> = emptyMap()
    /** תיקון שעות (מילישניות) למדריך של הספק */
    @Volatile private var shift = 0L
    @Volatile private var rows = 0
    private val cache = android.util.LruCache<String, List<EpgEntry>>(240)

    /** לוח שידורים ציבורי לישראל (epgshare01) – משלים ערוצים שאין להם מידע אצל הספק */
    const val EXTRA_IL = "https://epgshare01.online/epgshare01/epg_ripper_IL1.xml.gz"

    val version = mutableIntStateOf(0)
    var status by mutableStateOf("")

    val isEmpty get() = chans.isEmpty()

    fun norm(s: String): String = TitleParser.parse(s).title.lowercase()
        .replace(Regex("[^\\p{L}0-9]"), "")

    private val noiseRx = Regex("(?i)\\b(il|isr|israel|hd|fhd|uhd|sd|4k|8k|hevc|h265|vip|raw|box|backup|plus|live|tv|ch|\\d{3,4}p)\\b")
    private val heb = listOf("מכאן" to "makan", "כאן" to "kan", "קשת" to "keshet", "רשת" to "reshet", "ערוץ" to "channel",
        "ספורט" to "sport", "חינוכית" to "hinuchit", "ילדים" to "kids", "הידברות" to "hidabroot", "קבלה" to "kabbalah",
        "מוזיקה" to "music", "הופ" to "hop", "ניקלודיאון" to "nickelodeon", "דיסני" to "disney", "יס" to "yes", "הוט" to "hot")
    /** "IL: KAN 11 BOX HD (WORLD…)" → "kan11"; "כאן 11" → "kan11"; "Channel 14 HD" → "channel14" */
    fun strongNorm(s0: String): String {
        var s = s0.lowercase().replace(Regex("\\(.*?\\)|\\[.*?]"), " ").substringBefore("(")
        s = s.replace(Regex("^[a-z]{2,3}\\s*[:|\\-]\\s*"), " ")   // קידומת מדינה "IL:" / "IL|"
        heb.forEach { (h, e) -> s = s.replace(h, " $e ") }
        s = noiseRx.replace(s, " ").replace("#", " ")
        return s.filter { it.isLetterOrDigit() }
    }

    private fun keyFor(epgId: String?, name: String?): String? {
        if (!epgId.isNullOrBlank()) {
            val k = epgId.lowercase()
            if (k in chans) return k
        }
        if (!name.isNullOrBlank()) {
            nameIndex[norm(name)]?.let { return it }
            strongNorm(name).takeIf { it.length >= 2 }?.let { strongIndex[it] }?.let { return it }
        }
        return null
    }

    private fun programsOf(k: String): List<EpgEntry> {
        cache.get(k)?.let { return it }
        val d = db ?: return emptyList()
        val sh = if (k.startsWith("x|")) 0L else shift
        val out = ArrayList<EpgEntry>()
        runCatching {
            d.rawQuery("SELECT s,e,t,d FROM prog WHERE ch=? ORDER BY s", arrayOf(k)).use { cu ->
                while (cu.moveToNext()) out += EpgEntry(cu.getString(2) ?: "", cu.getLong(0) + sh, cu.getLong(1) + sh, cu.getString(3) ?: "")
            }
        }
        out.trimToSize()
        cache.put(k, out)
        return out
    }

    fun forChannel(epgId: String?, name: String?): List<EpgEntry> =
        keyFor(epgId, name)?.let { programsOf(it) } ?: emptyList()

    fun forChannel(c: Channel) = forChannel(c.epgId, c.name)

    fun nowNext(epgId: String?, name: String?, now: Long = System.currentTimeMillis()): Pair<EpgEntry?, EpgEntry?> {
        val l = forChannel(epgId, name)
        val i = l.indexOfFirst { now >= it.start && now < it.end }
        if (i < 0) return null to l.firstOrNull { it.start > now }
        return l[i] to l.getOrNull(i + 1)
    }

    fun sourceUrl(p: Playlist, c: Content): String? {
        Prefs.epgUrl(p).trim().ifBlank { null }?.let { return it }
        if (p.isXtream) {
            val x = Xtream(p)
            return "${x.base}/xmltv.php?username=${Http.enc(p.user)}&password=${Http.enc(p.pass)}"
        }
        return c.epgUrl?.split(',')?.firstOrNull()?.trim()?.ifBlank { null }
    }

    private val loadLock = Any()

    /** מספר התוכניות במדריך (לדוח קריסה) – כולן בקובץ, לא בזיכרון */
    fun entryCount(): Int = rows

    private val busy = java.util.concurrent.atomic.AtomicBoolean(false)

    /** טעינה אחת בכל פעם: בקשה רגילה בזמן שטעינה כבר רצה – מדלגים */
    fun load(p: Playlist, c: Content, force: Boolean) {
        if (!force && busy.get()) return
        synchronized(loadLock) {
            busy.set(true)
            val prio = runCatching { android.os.Process.getThreadPriority(android.os.Process.myTid()) }.getOrDefault(0)
            // עבודת רקע "בנחת" – המסך והשלט תמיד קודמים
            runCatching { android.os.Process.setThreadPriority(android.os.Process.THREAD_PRIORITY_BACKGROUND) }
            try { loadLocked(p, c, force) } finally {
                busy.set(false)
                runCatching { android.os.Process.setThreadPriority(prio) }
            }
        }
    }

    @Volatile private var retryPending = false
    /** כשהצפייה תסתיים – מנסים שוב לעדכן את המדריך */
    private fun retryAfterPlayback(p: Playlist, c: Content) {
        if (retryPending) return
        retryPending = true
        Thread {
            runCatching {
                while (com.tbm.iptv.player.PlayerHolder.current() != null) Thread.sleep(15_000)
                Thread.sleep(5_000)
            }
            retryPending = false
            runCatching { load(p, c, false) }
        }.apply { isDaemon = true; priority = Thread.MIN_PRIORITY }.start()
    }

    private fun dbFile(p: Playlist) = Repo.cacheFile("epg_${p.id}.db")

    private fun loadLocked(p: Playlist, c: Content, force: Boolean) {
        val url = sourceUrl(p, c)
        if (url == null) { status = L("אין מקור EPG – אפשר להוסיף כתובת XMLTV בהגדרות"); return }
        try {
            val f = Repo.cacheFile("epg_${p.id}.xml")
            val fresh = f.exists() && System.currentTimeMillis() - f.lastModified() < Prefs.refreshHours * 3_600_000L
            val manual = ((Prefs.str("epg_off_${p.id}", "0").toFloatOrNull() ?: 0f) * 3_600_000L).toLong()
            val auto = Prefs.str("epg_auto_${p.id}", "0").toLongOrNull() ?: 0L
            shift = manual + if (manual == 0L) auto else 0L
            // פתיחה מהירה: המדריך כבר בנוי במכשיר ותואם לקובץ ולרשימת הערוצים – בלי לנתח שוב
            if (!force && fresh && openExisting(p, sig(f, c))) {
                if (com.tbm.iptv.Perf.testMode) android.util.Log.w("TBMPERF", "EPG opened from disk rows=$rows chans=${chans.size}")
                status = ""; version.intValue = version.intValue + 1
                return
            }
            status = L("טוען מדריך שידורים…")
            if (force || !fresh) {
                // הורדת מדריך (עשרות-מאות MB) לא בזמן צפייה: היא חונקת את הזרם, ויש ספקים שסופרים אותה כחיבור
                val watching = { com.tbm.iptv.player.PlayerHolder.current() != null }
                if (watching()) {
                    if (!f.exists()) { status = L("המדריך יתעדכן אחרי הצפייה"); retryAfterPlayback(p, c); return }
                } else try { Http.download(url, f, watching) } catch (e: Exception) {
                    if (e is Http.Aborted) retryAfterPlayback(p, c)
                    if (!f.exists()) { status = L("המדריך יתעדכן אחרי הצפייה"); return }
                }
                if (!fresh && watching()) retryAfterPlayback(p, c)
            }
            val t0 = System.currentTimeMillis()
            build(p, f, c)
            if (com.tbm.iptv.Perf.testMode) android.util.Log.w("TBMPERF", "EPG built rows=$rows chans=${chans.size} in ${System.currentTimeMillis() - t0}ms")
            // בדיקה עצמית מול השעון של הספק (Xtream נותן זמני Unix מדויקים) – תיקון הזזת שעות אוטומטי (בלי בנייה מחדש)
            if (manual == 0L && p.isXtream) runCatching {
                val d = calibrate(p, c)
                if (d != null && d != auto) {
                    Prefs.setStrQuiet("epg_auto_${p.id}", d.toString())
                    shift = d; cache.evictAll()
                }
            }
            runCatching { addExtra(p, c, force) }
            runCatching { db?.execSQL("INSERT OR REPLACE INTO meta(k,v) VALUES('sig',?)", arrayOf(sig(f, c))) }
            status = if (chans.isEmpty()) L("המדריך ריק") else ""
        } catch (e: OutOfMemoryError) {
            status = L("המדריך גדול מדי לזיכרון המכשיר")
        } catch (e: Throwable) {
            status = L("שגיאה בטעינת EPG: {0}", e.message ?: "")
        }
        version.intValue = version.intValue + 1
    }

    /** חתימה: הקובץ + רשימת הערוצים + הגדרות שמשפיעות על מה שנשמר */
    private fun sig(f: File, c: Content) = listOf(f.lastModified(), f.length(), DiskCache.sigOf(c.live), Prefs.epgVisibleOnly,
        Prefs.bool("epg_extra_il", true), Prefs.hiddenItems().size, Prefs.hidden().hashCode(), 3).joinToString("|")

    private fun openDb(file: File): SQLiteDatabase =
        SQLiteDatabase.openDatabase(file.path, null, SQLiteDatabase.OPEN_READWRITE)

    private fun loadIndex(d: SQLiteDatabase) {
        val cs = HashSet<String>(); val ni = HashMap<String, String>(); val si = HashMap<String, String>()
        d.rawQuery("SELECT ch FROM chans", null).use { while (it.moveToNext()) cs += it.getString(0) }
        d.rawQuery("SELECT kind,k,ch FROM idx", null).use {
            while (it.moveToNext()) (if (it.getInt(0) == 0) ni else si)[it.getString(1)] = it.getString(2)
        }
        rows = runCatching { d.rawQuery("SELECT v FROM meta WHERE k='rows'", null).use { if (it.moveToFirst()) it.getString(0).toInt() else 0 } }.getOrDefault(0)
        chans = cs; nameIndex = ni; strongIndex = si
    }

    private fun openExisting(p: Playlist, sig: String): Boolean = runCatching {
        val file = dbFile(p)
        if (!file.exists()) return false
        if (dbPath == file.path && db != null) {
            val ok = db!!.rawQuery("SELECT v FROM meta WHERE k='sig'", null).use { it.moveToFirst() && it.getString(0) == sig }
            return ok
        }
        val d = openDb(file)
        val ok = d.rawQuery("SELECT v FROM meta WHERE k='sig'", null).use { it.moveToFirst() && it.getString(0) == sig }
        if (!ok) { d.close(); return false }
        swapTo(d, file.path)
        true
    }.getOrDefault(false)

    private fun swapTo(d: SQLiteDatabase, path: String) {
        val old = db
        loadIndex(d)
        db = d; dbPath = path
        cache.evictAll()
        // סוגרים את הישן אחרי רגע (אם המסך קורא ממנו ברגע זה)
        if (old != null && old !== d) Thread { runCatching { Thread.sleep(5000); old.close() } }.start()
    }

    /** בונה את המדריך לקובץ חדש ומחליף אליו בסוף (המדריך הקודם ממשיך לעבוד בזמן הבנייה) */
    private fun build(p: Playlist, f: File, c: Content) {
        val file = dbFile(p)
        val tmp = File(file.path + ".new")
        tmp.delete(); File(tmp.path + "-journal").delete()
        val d = SQLiteDatabase.openOrCreateDatabase(tmp, null)
        try {
            d.execSQL("CREATE TABLE prog(ch TEXT NOT NULL, s INTEGER, e INTEGER, t TEXT, d TEXT)")
            d.execSQL("CREATE TABLE chans(ch TEXT PRIMARY KEY)")
            d.execSQL("CREATE TABLE idx(kind INTEGER, k TEXT, ch TEXT)")
            d.execSQL("CREATE TABLE meta(k TEXT PRIMARY KEY, v TEXT)")
            val n = parseInto(d, f, c, prefix = "", strongOnly = false)
            d.execSQL("CREATE INDEX prog_ch ON prog(ch, s)")
            d.execSQL("INSERT OR REPLACE INTO meta(k,v) VALUES('rows',?)", arrayOf(n.toString()))
        } catch (e: Throwable) { d.close(); tmp.delete(); throw e }
        d.close()
        // החלפה: הקובץ הישן נמחק (מי שעדיין קורא ממנו ממשיך עד שייסגר), החדש נכנס במקומו
        file.delete(); File(file.path + "-journal").delete()
        if (!tmp.renameTo(file)) throw java.io.IOException("epg db rename failed")
        swapTo(openDb(file), file.path)
    }

        /** תיקון אחרון שזוהה (מילישניות) – להצגה בהגדרות */
    fun autoOffsetHours(p: Playlist): Float = (Prefs.str("epg_auto_${p.id}", "0").toLongOrNull() ?: 0L) / 3_600_000f

    /**
     * משווה את זמני המדריך לזמני ה-API של הספק לכמה ערוצים.
     * מחזיר את ההזזה הכוללת הנכונה (כולל מה שכבר הוחל), מעוגלת לחצי שעה, או null אם אין מספיק נתונים.
     */
    private fun calibrate(p: Playlist, c: Content): Long? {
        val x = Xtream(p)
        val applied = Prefs.str("epg_auto_${p.id}", "0").toLongOrNull() ?: 0L
        val now = System.currentTimeMillis()
        val deltas = ArrayList<Long>()
        for (ch in c.live.asSequence().filter { it.streamId != null && it.epgId != null }.filter { forChannel(it).size > 3 }.take(8)) {
            val ref = runCatching { x.shortEpg(ch.streamId!!) }.getOrNull().orEmpty().filter { it.start > 0 }
            val mine = forChannel(ch)
            for (r in ref) {
                val t = r.title.trim().lowercase()
                val m = mine.firstOrNull { it.title.trim().lowercase() == t && kotlin.math.abs(it.start - r.start) < 14 * 3_600_000L } ?: continue
                deltas += r.start - m.start
            }
            if (deltas.size >= 6) break
        }
        if (deltas.size < 3) return null
        val med = deltas.sorted()[deltas.size / 2]
        // רוב ההתאמות צריכות להסכים (±10 דק')
        if (deltas.count { kotlin.math.abs(it - med) <= 10 * 60_000L } < deltas.size * 0.6) return null
        val half = 30 * 60_000L
        val rounded = Math.round(med.toDouble() / half) * half
        return applied + rounded
    }

    private fun open(f: File): InputStream {
        val bis = BufferedInputStream(f.inputStream(), 65536)
        bis.mark(2)
        val b1 = bis.read(); val b2 = bis.read()
        bis.reset()
        return if (b1 == 0x1f && b2 == 0x8b) GZIPInputStream(bis, 65536) else bis
    }

    /** מקסימום תוכניות במדריך */
    private const val MAX_ENTRIES = 500_000

    /** מחיקת המדריך של מקור (קבצים + זיכרון) */
    fun clear(p: Playlist) {
        runCatching { Repo.cacheFile("epg_${p.id}.xml").delete() }
        if (dbPath == dbFile(p).path) {
            val old = db; db = null; dbPath = null
            chans = emptySet(); nameIndex = emptyMap(); strongIndex = emptyMap(); rows = 0; cache.evictAll()
            runCatching { old?.close() }
        }
        runCatching { dbFile(p).delete() }
        status = L("המדריך נמחק")
        version.intValue = version.intValue + 1
    }

    /** השלמה מלוח ציבורי: רק לערוצים שנשארו בלי תוכניות. הזמנים בקובץ כוללים אזור זמן – בלי הזזה */
    private fun addExtra(p: Playlist, c: Content, force: Boolean) {
        if (!Prefs.bool("epg_extra_il", true)) return
        val d = db ?: return
        val missing = c.live.filter { keyFor(it.epgId, it.name).let { k -> k == null || k !in chans } }
        if (missing.isEmpty()) return
        val f = Repo.cacheFile("epg_extra_il.xml.gz")
        val fresh = f.exists() && System.currentTimeMillis() - f.lastModified() < 12 * 3_600_000L
        if (force || !fresh) { try { Http.download(EXTRA_IL, f) } catch (e: Exception) { if (!f.exists()) return } }
        d.execSQL("DELETE FROM prog WHERE ch LIKE 'x|%'")
        d.execSQL("DELETE FROM chans WHERE ch LIKE 'x|%'")
        d.execSQL("DELETE FROM idx WHERE ch LIKE 'x|%'")
        val n = parseInto(d, f, c.copy(live = missing), prefix = "x|", strongOnly = true)
        rows += n
        // האינדקס הראשי קודם; מהלוח הציבורי רק מה שחסר
        val base = Triple(chans, nameIndex, strongIndex)
        loadIndex(d)
        chans = base.first + chans
        nameIndex = base.second
        strongIndex = HashMap(strongIndex).apply { putAll(base.third) }
        cache.evictAll()
    }

    /** מנתח XMLTV וכותב את התוכניות לקובץ המדריך. מחזיר כמה תוכניות נשמרו */
    private fun parseInto(d: SQLiteDatabase, f: File, c: Content, prefix: String, strongOnly: Boolean): Int {
        val now = System.currentTimeMillis()
        val hour = 3_600_000L
        val day = 86_400_000L
        // לכל ערוץ: מאיזה זמן לשמור (ארכיון רק לערוצים עם catch-up)
        val fromById = HashMap<String, Long>()
        val wantNames = HashMap<String, Long>()
        val wantStrong = HashMap<String, Long>()
        val vis = if (Prefs.epgVisibleOnly) Catalog.parentGroupFilter(Kind.LIVE) else null
        val hiddenItems = if (vis != null) Prefs.hiddenItems() else emptySet()
        c.live.forEach { ch ->
            if (vis != null && (!vis(ch.group) || ch.key in hiddenItems)) return@forEach
            val days = if (ch.archiveDays > 0) minOf(ch.archiveDays, 7) else if (ch.catchupType != null) 7 else 0
            val from = if (days > 0) now - days * day else now - 3 * hour
            ch.epgId?.lowercase()?.let { id -> if ((fromById[id] ?: Long.MAX_VALUE) > from) fromById[id] = from }
            val n = norm(ch.name)
            if (!strongOnly && n.isNotEmpty() && (wantNames[n] ?: Long.MAX_VALUE) > from) wantNames[n] = from
            val sn = strongNorm(ch.name)
            if (sn.length >= 2 && (wantStrong[sn] ?: Long.MAX_VALUE) > from) wantStrong[sn] = from
        }
        // תיקון השעות מוחל בקריאה – כאן מרחיבים מעט את החלון כדי שתיקון של עד 12 שעות לא יחתוך תוכניות
        val slack = 12 * hour
        val to = now + 2 * day + slack
        val descFrom = now - 3 * hour - slack
        val descTo = now + day + slack

        val chNames = HashMap<String, String>() // normName -> channel id
        val chStrong = HashMap<String, String>()
        val have = HashSet<String>()
        var count = 0
        val ins = d.compileStatement("INSERT INTO prog(ch,s,e,t,d) VALUES(?,?,?,?,?)")
        d.beginTransaction()
        try {
            open(f).use { input ->
                val xp = Xml.newPullParser()
                xp.setFeature(XmlPullParser.FEATURE_PROCESS_NAMESPACES, false)
                xp.setInput(input, null)
                var ev = xp.eventType
                var curChannel: String? = null
                var pStart = 0L; var pEnd = 0L; var pCh: String? = null
                var pTitle = ""; var pDesc = ""
                var inProg = false
                var keep = false
                while (ev != XmlPullParser.END_DOCUMENT && count < MAX_ENTRIES) {
                    if (ev == XmlPullParser.START_TAG) {
                        when (xp.name) {
                            "channel" -> curChannel = xp.getAttributeValue(null, "id")?.lowercase()?.let { prefix + it }
                            "display-name" -> if (curChannel != null && !inProg) {
                                val txt = xp.nextText()
                                val n = norm(txt)
                                val fr = if (strongOnly) null else wantNames[n]
                                if (fr != null && chNames.putIfAbsent(n, curChannel!!) == null) {
                                    if ((fromById[curChannel!!] ?: Long.MAX_VALUE) > fr) fromById[curChannel!!] = fr
                                }
                                val sn = strongNorm(txt)
                                val fs = wantStrong[sn]
                                if (fs != null && chStrong.putIfAbsent(sn, curChannel!!) == null) {
                                    if ((fromById[curChannel!!] ?: Long.MAX_VALUE) > fs) fromById[curChannel!!] = fs
                                }
                            }
                            "programme" -> {
                                pCh = xp.getAttributeValue(null, "channel")?.lowercase()?.let { prefix + it }
                                pStart = parseTime(xp.getAttributeValue(null, "start"))
                                pEnd = parseTime(xp.getAttributeValue(null, "stop"))
                                val fr = pCh?.let { fromById[it] }
                                keep = fr != null && pEnd > fr - slack && pStart < to && pEnd > pStart
                                pTitle = ""; pDesc = ""; inProg = true
                            }
                            "title" -> if (inProg && keep && pTitle.isEmpty()) pTitle = xp.nextText().trim()
                            "desc" -> if (inProg && keep && pDesc.isEmpty() && pStart in descFrom..descTo)
                                pDesc = xp.nextText().trim().take(300)
                        }
                    } else if (ev == XmlPullParser.END_TAG) {
                        when (xp.name) {
                            "channel" -> curChannel = null
                            "programme" -> {
                                inProg = false
                                val ch = pCh
                                if (keep && ch != null) {
                                    ins.clearBindings()
                                    ins.bindString(1, ch); ins.bindLong(2, pStart); ins.bindLong(3, pEnd)
                                    ins.bindString(4, pTitle); ins.bindString(5, pDesc)
                                    ins.executeInsert()
                                    have += ch
                                    count++
                                    // מתחייבים לדיסק בקבוצות – לא מחזיקים עסקה ענקית בזיכרון
                                    if (count % 20_000 == 0) { d.setTransactionSuccessful(); d.endTransaction(); d.beginTransaction() }
                                }
                            }
                        }
                    }
                    ev = xp.next()
                }
            }
            val ci = d.compileStatement("INSERT OR IGNORE INTO chans(ch) VALUES(?)")
            have.forEach { ci.clearBindings(); ci.bindString(1, it); ci.executeInsert() }
            val ii = d.compileStatement("INSERT INTO idx(kind,k,ch) VALUES(?,?,?)")
            fun idx(kind: Long, m: Map<String, String>) = m.forEach { (k, v) ->
                if (v in have) { ii.clearBindings(); ii.bindLong(1, kind); ii.bindString(2, k); ii.bindString(3, v); ii.executeInsert() }
            }
            idx(0, chNames); idx(1, chStrong)
            d.setTransactionSuccessful()
        } finally { d.endTransaction() }
        return count
    }

    /** "20231015120000 +0300" */
    fun parseTime(s: String?): Long {
        if (s == null || s.length < 12) return 0
        return try {
            val cal = Calendar.getInstance(TimeZone.getTimeZone("UTC"))
            cal.clear()
            cal.set(
                s.substring(0, 4).toInt(), s.substring(4, 6).toInt() - 1, s.substring(6, 8).toInt(),
                s.substring(8, 10).toInt(), s.substring(10, 12).toInt(),
                if (s.length >= 14) s.substring(12, 14).toIntOrNull() ?: 0 else 0,
            )
            var t = cal.timeInMillis
            val tz = s.substringAfter(' ', "").trim()
            if (tz.length >= 5 && (tz[0] == '+' || tz[0] == '-')) {
                val sign = if (tz[0] == '-') -1 else 1
                val off = (tz.substring(1, 3).toInt() * 60 + tz.substring(3, 5).toInt()) * 60_000L
                t -= sign * off
            }
            t
        } catch (e: Exception) { 0 }
    }
}
