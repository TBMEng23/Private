package com.tbm.iptv.data

import kotlinx.coroutines.async

import androidx.compose.runtime.getValue
import kotlinx.coroutines.launch
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue

/** מצב בקרת הורים בזמן ריצה */
object Parental {
    /** האם הוזן קוד בסשן הנוכחי (פותח תוכן נעול בפרופיל מבוגר) */
    var unlocked by mutableStateOf(false)

    class PinRequest(val title: String, val onOk: () -> Unit)

    var request by mutableStateOf<PinRequest?>(null)

    fun hasPin() = Prefs.pin.length >= 4

    /** מריץ את הפעולה אם אין קוד או שכבר נפתח – אחרת מציג חלון קוד */
    fun require(title: String, onOk: () -> Unit) {
        if (!hasPin() || unlocked) onOk() else request = PinRequest(title, onOk)
    }

    /** כמו require אבל תמיד דורש קוד (מעבר לפרופיל מבוגר) */
    fun requireAlways(title: String, onOk: () -> Unit) {
        if (!hasPin()) onOk() else request = PinRequest(title, onOk)
    }

    fun check(pin: String): Boolean = pin == Prefs.pin

    fun switchProfile(p: Profile) {
        Prefs.profileId = p.id
        unlocked = false
    }
}

/** סינון אוטומטי לפרופיל ילדים לפי גיל: קטגוריות/ערוצי ילדים מותרים, תוכן קשה חסום */
object KidsFilter {
    private val kidsRx = Regex("(?i)(\\bkids?\\b|child|cartoon|toon|junior|\\bjr\\b|bab(y|ies)|preschool|nick|disney(?!\\s*(\\+|plus|series|movies|סדרות|סרטים))|cbeebies|cbbc|boomerang|cartoonito|pbs kids|ילדים|ילד|פעוטות|(^|[^א-ת])הופ|לולי|ניקלודיאון|דיסני|זום|חינוכית|baby ?tv)")
    private val familyRx = Regex("(?i)(anim|anime|family|משפחה|משפחתי|אנימציה|אנימה|pixar|dreamworks)")
    private val teenRx = Regex("(?i)(teen|נוער|youth)")
    private val hardRx = Regex("(?i)(horror|אימה|slasher|gore|thriller|מותחן|crime|פשע|war\\b|מלחמה|erotic|ארוטי)")

    // קטגוריות "רחבות" שמכילות גם תוכן למבוגרים (Disney+ עם מארוול/Star/ריאליטי, "אנימציה" עם South Park…):
    // תוכן מהן מוצג לילדים רק אחרי שסיווג הגיל ב-TMDB אומת כמתאים
    private val platformRx = Regex("(?i)disney\\s*(\\+|plus)|דיסני\\s*(\\+|פלוס)|disney\\s*(series|movies)|hulu|\\bstar\\b")
    fun strictGroup(g: String, age: Int): Boolean =
        platformRx.containsMatchIn(g) || (!kidsRx.containsMatchIn(g) && familyRx.containsMatchIn(g)) || (age >= 13 && !kidsRx.containsMatchIn(g) && teenRx.containsMatchIn(g))

    /** פריטים מקטגוריות רחבות שממתינים לאימות גיל (נאספים בבניית רשימת הילדים, נבדקים ברקע) */
    val pendingStrict = java.util.concurrent.ConcurrentHashMap<String, Entry>()

    fun matches(s: String, age: Int): Boolean =
        kidsRx.containsMatchIn(s) || (age >= 10 && familyRx.containsMatchIn(s)) || (age >= 13 && teenRx.containsMatchIn(s))

    fun blocked(s: String, age: Int): Boolean = age < 16 && Memo.kidsBlocked.bool(s) { hardRx.containsMatchIn(s) }

    /** נושאים נוספים לפרופיל ילדים */
    val topicRx = linkedMapOf(
        "nature" to Regex("(?i)(nat ?geo|national geographic|wild|animal|planet|earth|nature|טבע|חיות|בעלי חיים)"),
        "sport" to Regex("(?i)(sport|ספורט|espn|eurosport|bein|\\bnba\\b|\\bnfl\\b|fifa|uefa|football|soccer|כדורגל|כדורסל)"),
        "docu" to Regex("(?i)(docu|documentary|science|history|discovery|דוקו|מדע|היסטוריה)"),
        "music" to Regex("(?i)(music|\\bmtv\\b|מוזיקה|קליפ)"),
        "edu" to Regex("(?i)(educat|learning|חינוכית|לימוד)"),
    )

    fun topicMatch(topics: Set<String>, s: String): Boolean = topics.any { topicRx[it]?.containsMatchIn(s) == true }

    private val arabicRx = Regex("[\\u0600-\\u06FF]")
    private val heEn = setOf("IL", "EN", "US", "GB", "CA", "AU", "IE", "NZ", Countries.OTHER)

    /** רק עברית / אנגלית: בלי כתב ערבי ומקטגוריות של מדינות דוברות עברית/אנגלית */
    fun langOk(e: Entry): Boolean =
        !arabicRx.containsMatchIn(e.name) && !arabicRx.containsMatchIn(e.group) && Countries.of(e.group) in heEn

    /** גיל מינימלי לפי סיווג (ארה"ב / ישראל) */
    fun certAge(c: String): Int? = when (c.trim().uppercase()) {
        "G", "TV-Y", "TV-G", "U", "0", "ALL" -> 0
        "TV-Y7", "TV-Y7-FV", "7" -> 7
        "PG", "TV-PG", "8" -> 8
        "12", "12+" -> 12
        "PG-13", "13" -> 13
        "TV-14", "14", "15" -> 14
        "16", "16+" -> 16
        "R", "TV-MA", "17", "NC-17", "18", "18+" -> 18
        else -> null
    }

    /** בודק ב-TMDB את סיווג הגיל של סרט/סדרה. null = לא ידוע */
    // ---- מטמון גיל לכל פריט (מקומי במכשיר) – כדי לא להציג בכלל תוכן שלא מתאים לגיל ----
    // נשמר בקובץ פשוט ונכתב פעם אחת בסוף כל סריקה (לא SharedPreferences: מאות כתיבות apply() גורמות
    // לאנדרואיד להמתין להן על ה-thread הראשי ביציאה מהמסך → "האפליקציה לא מגיבה")
    private val ageFile by lazy { java.io.File(com.tbm.iptv.App.instance.filesDir, "age_cache.tsv") }
    private val ages: java.util.concurrent.ConcurrentHashMap<String, Int> by lazy {
        val m = java.util.concurrent.ConcurrentHashMap<String, Int>()
        runCatching { if (ageFile.exists()) ageFile.forEachLine { l -> val i = l.lastIndexOf('\t'); if (i > 0) l.substring(i + 1).toIntOrNull()?.let { m[l.substring(0, i)] = it } } }
        m
    }
    @Volatile private var agesDirty = false
    /** עולה כשסריקת גילאים הסתירה פריטים – כדי שרשימת הילדים תחושב מחדש */
    @Volatile var agesVer = 0
    /** גיל סיווג ידוע לפריט, -1 = נבדק ולא נמצא סיווג, null = עוד לא נבדק */
    fun cachedAge(key: String): Int? = ages[key]
    fun cacheAge(key: String, age: Int?) { ages[key] = age ?: -1; agesDirty = true }
    fun saveAges() {
        if (!agesDirty) return
        agesDirty = false
        Repo.scope.launch(kotlinx.coroutines.Dispatchers.IO) {
            runCatching {
                val tmp = java.io.File(ageFile.path + ".tmp")
                tmp.bufferedWriter().use { w -> ages.forEach { (k, v) -> w.append(k).append('\t').append(v.toString()).append('\n') } }
                tmp.renameTo(ageFile)
            }
        }
    }

    /** מוצא את הכותר ב-TMDB לפי השם (והשנה) ומחזיר את גיל הסיווג */
    fun ageByName(name: String, tv: Boolean): Int? {
        val key = Prefs.tmdbKey
        if (key.isBlank()) return null
        val pt = TitleParser.parse(name)
        if (pt.title.length < 2) return null
        return runCatching {
            val bearer = key.length > 40
            val url = "https://api.themoviedb.org/3/search/${if (tv) "tv" else "movie"}?query=${Http.enc(pt.title)}" +
                (pt.year?.let { if (tv) "&first_air_date_year=$it" else "&year=$it" } ?: "") +
                (if (bearer) "" else "&api_key=${Http.enc(key)}")
            val hdr = if (bearer) mapOf("Authorization" to "Bearer $key") else emptyMap()
            val id = org.json.JSONObject(Http.get(url, hdr)).optJSONArray("results")?.optJSONObject(0)?.optLong("id")?.takeIf { it > 0 }
                ?: return null
            tmdbAge(id.toString(), tv)
        }.getOrNull()
    }

    private val scanning = java.util.concurrent.atomic.AtomicBoolean(false)

    /** בדיקת רקע של סיווג הגיל לפריטים שמוצגים לילדים – מסתיר את מה שמעל הגיל */
    fun scanAges(items: List<Entry>, maxAge: Int) {
        if (Prefs.tmdbKey.isBlank() || !scanning.compareAndSet(false, true)) return
        Repo.scope.launch(kotlinx.coroutines.Dispatchers.IO) {
            try {
                var hidden = 0
                // קודם הפריטים שממתינים לאימות (מוסתרים עד שיאומתו), אחר כך המוצגים
                val strict = pendingStrict.values.filter { cachedAge(it.key) == null }.take(200)
                val todo = (strict + items.filter { cachedAge(it.key) == null }.take(150)).distinctBy { it.key }
                for (e in strict) pendingStrict.remove(e.key)
                val strictKeys = strict.mapTo(HashSet()) { it.key }
                for (chunk in todo.chunked(4)) {
                    chunk.map { e ->
                        async { val a = ageByName(e.name, e is SeriesItem); cacheAge(e.key, a); a }
                    }.forEachIndexed { i, d -> val a = d.await()
                        if (a != null && a > maxAge && chunk[i].key !in strictKeys) hidden++
                        if (a != null && a in 0..maxAge && chunk[i].key in strictKeys) hidden++ }
                }
                saveAges()
                if (hidden > 0) kotlinx.coroutines.withContext(kotlinx.coroutines.Dispatchers.Main) { agesVer++; Prefs.bump() }
            } finally { scanning.set(false) }
        }
    }

    fun tmdbAge(tmdbId: String?, tv: Boolean): Int? {
        val key = Prefs.tmdbKey
        if (tmdbId.isNullOrBlank() || key.isBlank()) return null
        return runCatching {
            val bearer = key.length > 40
            val path = if (tv) "tv/$tmdbId/content_ratings" else "movie/$tmdbId/release_dates"
            val url = "https://api.themoviedb.org/3/$path" + (if (bearer) "" else "?api_key=${Http.enc(key)}")
            val hdr = if (bearer) mapOf("Authorization" to "Bearer $key") else emptyMap()
            val arr = org.json.JSONObject(Http.get(url, hdr)).optJSONArray("results") ?: return null
            val found = HashMap<String, Int>()
            for (i in 0 until arr.length()) {
                val o = arr.optJSONObject(i) ?: continue
                val cc = o.optString("iso_3166_1")
                if (tv) certAge(o.optString("rating"))?.let { found[cc] = it }
                else o.optJSONArray("release_dates")?.let { rd ->
                    for (j in 0 until rd.length()) certAge(rd.optJSONObject(j)?.optString("certification") ?: "")?.let { found[cc] = maxOf(found[cc] ?: 0, it) }
                }
            }
            found["IL"] ?: found["US"] ?: found["GB"] ?: found.values.maxOrNull()
        }.getOrNull()
    }
}

/** בניית התצוגה של כל סוג תוכן לפי פרופיל, סינונים, נעילות, שמות וסדר */
object Catalog {
    val adultRx = Regex("(?i)(adult|xxx|18 ?\\+|\\+ ?18|21 ?\\+|\\+ ?21|porn|for adults|erotic|erotik|\\bsex ?(tv|channel|hot)|playboy|penthouse|hustler|brazzers|" +
        "dorcel|vivid|private ?(tv|gold|spice)|red ?light|redlight|hot ?(club|xxx)|blue ?hustler|milf|hentai|onlyfans|" +
        "nsfw|x-rated|xrated|למבוגרים|ארוטי|סקס|פורנו)")
    /** פורנו בתוך קטגוריה רגילה של הספק – לפי שמות אולפנים/אתרים ותגיות XXX מפורשות.
     *  לא נתפסים: "xXx" (וין דיזל), "XXX: State of the Union", תיעודיים כמו "The Rise of OnlyFans" / "Hippy Porn" / "Pornhub History" (שמות אתרים ו-pornstar לא נחשבים) */
    private val adultNameRx = Regex("(?i)(brazzers|bang ?bros|reality ?kings|naughty ?america|digital ?playground|evil ?angel|" +
        "marc ?dorcel|\\bdorcel\\b|blacked(raw)?\\b|\\btushy\\b|vixen ?(\\.com|xxx)|mofos|team ?skeet|fake ?taxi|public ?agent|" +
        "\\bhentai|\\bporno? ?(movie|film|tv|channel|hub|xxx)|" +
        "\\bxxx ?(tv|channel)|x-rated ?(tv|channel|movie)|פורנו)")
    /** תגית XXX באותיות גדולות כתגית: "[XXX]", "(XXX)", "XXX | …", "… | XXX" (לא "xXx", "xXx 2" או "NF - XXX") */
    private val xxxTagRx = Regex("\\[XXX]|\\(XXX\\)|\\|\\s*XXX\\b|\\bXXX\\s*\\|")

    class View(val items: List<Entry>, val groups: List<String>, val lockedGroups: Set<String>)

    /** כשתוכן למבוגרים מותר – כולו מרוכז בקטגוריה אחת (בסוף), לא מפוזר בין קטגוריות הספק */
    const val ADULT_GROUP = "🔞 18+ למבוגרים"
    private fun toAdultGroup(e: Entry): Entry = when (e) {
        is Channel -> e.copy(group = ADULT_GROUP)
        is SeriesItem -> e.copy(group = ADULT_GROUP)
        else -> e
    }

    private val adultGroupCache = java.util.concurrent.ConcurrentHashMap<String, Boolean>()
    fun isAdult(group: String): Boolean = adultGroupCache.getOrPut(group) { adultRx.containsMatchIn(group) }
    /** פריט שהשם שלו מעיד על תוכן למבוגרים (גם בתוך קטגוריה רגילה) */
    fun isAdultItem(e: Entry) = isAdult(e.group) || isAdultName(e.name)
    /** נשמר במכשיר לכל שם – בפעם הבאה בלי regex (רק שמות חדשים נבדקים) */
    fun isAdultName(name: String): Boolean = Memo.adultName.bool(name) { adultNameRx.containsMatchIn(name) || xxxTagRx.containsMatchIn(name) }
    /** תוכן למבוגרים מוסתר? ("נעול" בלי קוד הורים = מוסתר, כדי שלא יוצג בטעות) */
    fun adultHidden() = Prefs.adultMode == "hide" || (Prefs.adultMode == "lock" && !Parental.hasPin())

    /** מסנן ההורה לקבוצה: לא מוסתרת, ארץ מותרת, לא תוכן מבוגרים מוסתר */
    fun parentGroupFilter(kind: Kind): (String) -> Boolean {
        val hidden = Prefs.hidden()
        val allowed = Prefs.allowedCountries(kind)
        val adultMode = Prefs.adultMode
        val cache = HashMap<String, Boolean>()
        return { g ->
            cache.getOrPut(g) {
                "${kind.name}|$g" !in hidden &&
                    (allowed.isEmpty() || g.startsWith("Plex · ") || Countries.of(g) in allowed) &&
                    !(adultHidden() && isAdult(g))
            }
        }
    }

    fun isGroupLocked(kind: Kind, group: String): Boolean =
        Parental.hasPin() && ("${kind.name}|$group" in Prefs.lockedGroups() ||
            (Prefs.adultMode == "lock" && isAdult(group)))

    fun isItemLocked(kind: Kind, e: Entry): Boolean =
        Parental.hasPin() && (e.key in Prefs.lockedItems() || isGroupLocked(kind, e.group))

    fun isKidsApproved(kind: Kind, e: Entry): Boolean =
        e.key in Prefs.kidsItems() || "${kind.name}|${e.group}" in Prefs.kidsGroups()

    fun rename(e: Entry, renames: Map<String, String>): Entry {
        val n = renames[e.key] ?: return e
        return when (e) {
            is Channel -> e.copy(name = n)
            is SeriesItem -> e.copy(name = n)
            else -> e
        }
    }

    /** מטמון: אותו סינון לא מחושב שוב ושוב (כמה מסכים מבקשים אותו בו-זמנית) */
    private val cache = object : LinkedHashMap<String, View>(8, 0.75f, true) {
        override fun removeEldestEntry(eldest: MutableMap.MutableEntry<String, View>?) = size > 9
    }

    fun build(kind: Kind, all: List<Entry>): View {
        val k = keyOf(kind, all)
        synchronized(cache) { cache[k] }?.let { return it }
        // זיכרון קבוע במכשיר: אם התוכן וההגדרות לא השתנו מאז הפעם הקודמת – לא מסננים מחדש את כל הקטלוג
        val dsig = DiskCache.sigOf(all) * 31 + "${Prefs.catalogSig()}|${KidsFilter.agesVer}|${Parental.unlocked}|${Prefs.profileId}|abc1".hashCode()
        val dname = "cat_${kind.name}_${Prefs.profileId}_${Parental.unlocked}"
        DiskCache.loadView(dname, dsig, all)?.let { (items, groups, locked) ->
            val v = View(items, groups, locked)
            synchronized(cache) { cache[k] = v }
            return v
        }
        val v = buildRaw(kind, all)
        synchronized(cache) { cache[k] = v }
        // פריטים שהועברו לקטגוריית 18+ הם עותקים – לא שומרים (נדיר, מחושב רגיל)
        if (v.items.none { it.group == ADULT_GROUP }) DiskCache.saveView(dname, dsig, v.items, v.groups, v.lockedGroups)
        return v
    }

    /** חישובי רשימות – אחד בכל פעם (בסטרימר חלש כמה במקביל מפילים את האפליקציה) */
    private val buildDispatcher = Work.one

    /** מתעדכן כשחישוב ברקע הסתיים – המסכים מאזינים לו */
    val ready = androidx.compose.runtime.mutableIntStateOf(0)
    /** השגיאה האחרונה בבניית רשימה (מוצגת במסך במקום "אין פריטים") */
    @Volatile var lastError: String? = null
    private val EMPTY = View(emptyList(), emptyList(), emptySet())
    private val lastByKind = HashMap<String, View>()
    private val pending = HashSet<String>()

    private fun keyOf(kind: Kind, all: List<Entry>) =
        "${kind.name}|${System.identityHashCode(all)}|${all.size}|${Prefs.catalogSig()}|${KidsFilter.agesVer}|${Parental.unlocked}|${Prefs.profileId}"

    /**
     * לשימוש במסכים: אף פעם לא מחשב על ה-UI thread.
     * אם יש תוצאה במטמון – מחזיר מיד; אחרת מחשב ברקע ובינתיים מחזיר את התוצאה הקודמת של אותו סוג.
     */
    fun get(kind: Kind, all: List<Entry>): View {
        val k = keyOf(kind, all)
        // התוצאה הקודמת רק של אותו פרופיל ואותו מצב נעילה – לא מציגים לפרופיל ילדים את הרשימה של פרופיל אחר בזמן החישוב
        val lk = "${kind.name}|${Prefs.profileId}|${Parental.unlocked}"
        synchronized(cache) { cache[k] }?.let { v -> synchronized(lastByKind) { lastByKind[lk] = v }; return v }
        if (synchronized(pending) { pending.add(k) }) {
            Repo.scope.launch(buildDispatcher) {
                runCatching { build(kind, all); lastError = null }.onFailure { e ->
                    lastError = "${kind.name}: ${e.javaClass.simpleName}: ${e.message?.take(160)} @ ${e.stackTrace.take(3).joinToString(" < ") { "${it.fileName}:${it.lineNumber}" }}"
                    com.tbm.iptv.CrashLog.saveIfNone(e, "catalog-${kind.name}") }
                Memo.flushAll()
                synchronized(pending) { pending.remove(k) }
                kotlinx.coroutines.withContext(kotlinx.coroutines.Dispatchers.Main) { ready.intValue = ready.intValue + 1 }
            }
        }
        return synchronized(lastByKind) { lastByKind[lk] } ?: EMPTY
    }

    /** פינוי זיכרון: משאירים רק את הרשימות של הפרופיל הנוכחי */
    fun trim() {
        val me = "|${Prefs.profileId}"
        synchronized(cache) { cache.keys.filter { !it.endsWith(me) }.forEach { cache.remove(it) } }
        synchronized(lastByKind) { lastByKind.keys.filter { !it.contains("|${Prefs.profileId}|") }.forEach { lastByKind.remove(it) } }
    }

    /** חישוב ברקע עדיין רץ לסוג הזה */
    fun busy(kind: Kind): Boolean = synchronized(pending) { pending.any { it.startsWith(kind.name + "|") } }

    /** מחשב מראש ברקע את שלושת סוגי התוכן (לפני מעבר פרופיל) */
    fun warm(c: Content) { build(Kind.LIVE, c.live); build(Kind.MOVIE, c.movies); build(Kind.SERIES, c.series) }

    private fun buildRaw(kind: Kind, all0: List<Entry>): View {
        // סרטים באיכות CAM/TS (צילום מהקולנוע) – מוסתרים כברירת מחדל
        val all = if (kind == Kind.MOVIE && Prefs.hideCam) all0.filter { !Sources.isCam(it) } else all0
        val renames = Prefs.renames()
        val order = Prefs.order()
        val base: List<Entry>
        val locked = HashSet<String>()

        if (Prefs.isKids) {
            val kg = Prefs.kidsGroups(); val ki = Prefs.kidsItems()
            val prof = Prefs.profile()
            val inc = Prefs.kidsInc(prof.id); val exc = Prefs.kidsExc(prof.id)
            val itemExc = Prefs.kidsItemExc(prof.id)
            val autoOk = HashMap<String, Boolean>()
            val k = kind.name
            val cset = prof.countriesFor(k)
            val pick = k in prof.pickOnly
            val ageIn = k in prof.ageInside
            val lang = k in prof.langOnly
            val plexHere = Plex.forProfile(prof.id)
            val plexLibOff = Plex.libsOff(prof.id)
            base = all.filter { e ->
                val gk = "$k|${e.group}"
                if (e.key in itemExc || gk in exc) return@filter false
                if (e.group in plexLibOff) return@filter false
                // Plex: אם ההורה הפעיל אותו לפרופיל הזה – כל התוכן שלו מוצג (חוץ ממה שסווג מעל הגיל).
                // חייב להיבדק לפני הסינון לפי שם קטגוריה: "Plex · סרטים" הוא לא שם של קטגוריית ילדים, וכל התוכן נזרק
                if (e.group.startsWith("Plex · ")) {
                    if (!plexHere || isAdultItem(e)) return@filter false
                    KidsFilter.cachedAge(e.key)?.let { a -> if (a > prof.age) return@filter false }
                    return@filter !KidsFilter.blocked(e.name, prof.age)
                }
                // סינון מהיר ברמת הקטגוריה (נשמר לכל קטגוריה) – לפני בדיקות השם לכל פריט, שהן היקרות
                val chosen0 = e.key in ki || gk in inc
                if (pick && !chosen0) return@filter false
                if (!pick && !chosen0 && kind != Kind.LIVE && gk !in kg &&
                    !(prof.auto && autoOk.getOrPut(e.group) { KidsFilter.matches(e.group, prof.age) || KidsFilter.topicMatch(prof.topics, e.group) || KidsFilter.strictGroup(e.group, prof.age) }))
                    return@filter false
                if (isAdultItem(e)) return@filter false
                // סיווג גיל ידוע (TMDB) מעל גיל הפרופיל – לא מציגים בכלל
                KidsFilter.cachedAge(e.key)?.let { a -> if (a > prof.age) return@filter false }
                // קטגוריה רחבה (Disney+, אנימציה…) – רק אם הגיל אומת כמתאים; עד אז ממתין לבדיקה ברקע
                if (!chosen0 && gk !in kg && KidsFilter.strictGroup(e.group, prof.age)) {
                    val a = KidsFilter.cachedAge(e.key)
                    if (a == null) { KidsFilter.pendingStrict[e.key] = e; return@filter false }
                    if (a < 0) return@filter false
                }
                if (KidsFilter.blocked(e.name, prof.age)) return@filter false
                if (lang && !KidsFilter.langOk(e)) return@filter false
                val chosen = e.key in ki || gk in inc
                val groupKids = autoOk.getOrPut(e.group) { KidsFilter.matches(e.group, prof.age) || KidsFilter.topicMatch(prof.topics, e.group) || KidsFilter.strictGroup(e.group, prof.age) }
                val nameKids = kind == Kind.LIVE && (KidsFilter.matches(e.name, prof.age) || KidsFilter.topicMatch(prof.topics, e.name))
                if (pick) {
                    // רק קטגוריות שההורה בחר מהשרת, ובתוכן – סינון לפי גיל (בערוצים: רק ערוצי ילדים/נושאים)
                    if (!chosen) return@filter false
                    if (!ageIn) return@filter true
                    if (kind == Kind.LIVE) return@filter groupKids || nameKids
                    return@filter !KidsFilter.blocked(e.group, prof.age)
                }
                if (chosen) return@filter true
                if (KidsFilter.blocked(e.group, prof.age)) return@filter false
                if (cset.isNotEmpty() && Countries.of(e.group) !in cset) return@filter false
                gk in kg || (prof.auto && (groupKids || nameKids))
            }
        } else {
            val hidden = Prefs.hidden()
            val hiddenItems = Prefs.hiddenItems()
            val allowed = Prefs.allowedCountries(kind)
            val adultMode = Prefs.adultMode
            val ok = HashMap<String, Boolean>()
            val plexHere = Plex.forProfile()
            val plexLibOff = Plex.libsOff()
            val adultOff = adultHidden()
            val filtered0 = all.filter { e ->
                e.key !in hiddenItems && ok.getOrPut(e.group) {
                    (!e.group.startsWith("Plex · ") || (plexHere && e.group !in plexLibOff)) &&
                    "${kind.name}|${e.group}" !in hidden &&
                        (allowed.isEmpty() || e.group.startsWith("Plex · ") || Countries.of(e.group) in allowed) &&
                        !(adultOff && isAdult(e.group))
                } && !(adultOff && isAdultName(e.name))
            }
            val filtered = if (adultOff) filtered0 else filtered0.map { if (isAdultItem(it)) toAdultGroup(it) else it }
            filtered.map { it.group }.distinct().forEach { g -> if (isGroupLocked(kind, g)) locked += g }
            base = if (Parental.hasPin() && !Parental.unlocked) {
                val li = Prefs.lockedItems()
                filtered.filter { it.group !in locked && it.key !in li }
            } else filtered
            // קבוצות נעולות נשארות ברשימת הקבוצות (מוצגות עם מנעול)
            val groups = orderGroups(kind, filtered.map { it.group }.distinct()).let { gs ->
                // קטגוריית המבוגרים בסוף – אלא אם המשתמש נעץ/סידר אותה בעצמו
                if (ADULT_GROUP in gs && ADULT_GROUP !in Prefs.pinnedGroups(kind) && ADULT_GROUP !in Prefs.groupOrder(kind)) gs - ADULT_GROUP + ADULT_GROUP else gs
            }
            return View(sortAndRename(base, order, renames, groups), groups, locked)
        }
        val groups = orderGroups(kind, base.map { it.group }.distinct())
        return View(sortAndRename(base, order, renames, groups), groups, locked)
    }

    private fun sortAndRename(
        list: List<Entry>, order: Map<String, Int>, renames: Map<String, String>, groups: List<String>,
    ): List<Entry> {
        val gi = HashMap<String, Int>(); groups.forEachIndexed { i, g -> gi[g] = i }
        val sorted = list.withIndex().sortedWith(
            compareBy<IndexedValue<Entry>>({ gi[it.value.group] ?: Int.MAX_VALUE },
                { order[it.value.key] ?: Int.MAX_VALUE }, { it.index })
        ).map { it.value }
        return if (renames.isEmpty()) sorted else sorted.map { rename(it, renames) }
    }

    /** מפתח מיון לפי א-ב: בלי קידומות כמו "EN - " / "4K-" / "IL:", אנגלית (A-Z) ואחריה עברית */
    fun abcKey(g: String): String {
        val t = g.trim().replace(Regex("^(?i)(\\d+k|uhd|fhd|hd|en|il|us|uk|vod|\\|)\\s*[-:|]\\s*"), "")
            .trimStart { !it.isLetterOrDigit() }.lowercase()
        val c = t.firstOrNull() ?: return "~"
        return (if (c in 'a'..'z' || c.isDigit()) "0" else if (c in '\u05D0'..'\u05EA') "1" else "2") + t
    }

    /** קבוצות נעוצות קודם, אחר כך סדר ידני; השאר – בפרופיל רגיל לפי א-ב, בפרופיל ילדים לפי סדר הספק */
    fun orderGroups(kind: Kind, groups: List<String>): List<String> {
        val pinned = Prefs.pinnedGroups(kind)
        val custom = Prefs.groupOrder(kind)
        val abc = !Prefs.isKids && kind != Kind.LIVE
        if (pinned.isEmpty() && custom.isEmpty() && !abc) return groups
        val pi = HashMap<String, Int>(); pinned.forEachIndexed { i, g -> pi[g] = i }
        val ci = HashMap<String, Int>(); custom.forEachIndexed { i, g -> ci[g] = i }
        return groups.withIndex().sortedWith(
            compareBy<IndexedValue<String>>({ pi[it.value] ?: Int.MAX_VALUE },
                { ci[it.value] ?: Int.MAX_VALUE }, { if (abc) abcKey(it.value) else "" }, { it.index })
        ).map { it.value }
    }

    /** הזזת קבוצה למעלה/למטה */
    fun moveGroup(kind: Kind, groups: List<String>, g: String, delta: Int) {
        val l = orderGroups(kind, groups).toMutableList()
        val i = l.indexOf(g); val j = i + delta
        if (i < 0 || j !in l.indices) return
        val t = l[i]; l[i] = l[j]; l[j] = t
        Prefs.setGroupOrder(kind, l)
    }

    /** הזזת פריט בתוך הקבוצה שלו */
    fun move(kind: Kind, all: List<Entry>, e: Entry, delta: Int) {
        val inGroup = build(kind, all).items.filter { it.group == e.group }
        val i = inGroup.indexOfFirst { it.key == e.key }
        val j = i + delta
        if (i < 0 || j !in inGroup.indices) return
        val keys = inGroup.map { it.key }.toMutableList()
        val tmp = keys[i]; keys[i] = keys[j]; keys[j] = tmp
        Prefs.setOrder(keys.withIndex().associate { it.value to it.index })
    }

    /** תור ניגון – בלי פריטים נעולים אם הקוד לא הוזן */
    fun playable(kind: Kind, list: List<Entry>): List<Entry> =
        if (!Parental.hasPin() || Parental.unlocked) list else list.filter { !isItemLocked(kind, it) }
}
