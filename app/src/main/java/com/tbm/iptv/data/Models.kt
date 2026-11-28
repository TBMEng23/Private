package com.tbm.iptv.data

import org.json.JSONObject

enum class Kind(private val he: String) {
    LIVE("טלוויזיה"), MOVIE("סרטים"), SERIES("סדרות");

    val label: String get() = com.tbm.iptv.L(he)
}

/** פריט שמוצג ברשימות – ערוץ, סרט או סדרה */
interface Entry {
    val key: String
    val name: String
    val group: String
    val logo: String?
}

/**
 * כתובות (לוגו / זרם) נשמרות דחוסות: החלק המשותף (שרת + תיקייה) נשמר פעם אחת לכל הרשימה, ולכל פריט רק שם הקובץ.
 * ברשימה של מאות אלפי פריטים זה חוסך עשרות MB בסטרימר.
 */
object Compact {
    private val pool = java.util.concurrent.ConcurrentHashMap<String, String>()
    fun head(u: String?): String? {
        if (u == null) return null
        val i = u.lastIndexOf('/')
        if (i <= 0 || i >= u.length - 1) return null
        val h = u.substring(0, i + 1)
        return pool.putIfAbsent(h, h) ?: h
    }
    fun tail(u: String?, head: String?): String? = if (u == null) null else if (head == null) u else u.substring(head.length)
    fun join(head: String?, tail: String?): String? = if (tail == null) null else if (head == null) tail else head + tail
    fun clear() = pool.clear()
}

class Channel(
    override val key: String,
    override val name: String,
    logo: String?,
    override val group: String,
    url: String,
    val kind: Kind,
    val streamId: Int? = null,
    val epgId: String? = null,
    /** ימי ארכיון (catch-up). 0 = אין */
    val archiveDays: Int = 0,
    /** M3U: catchup="default|append|shift|flussonic|xc" */
    val catchupType: String? = null,
    val catchupSource: String? = null,
    /** זמן הוספה לשרת (Xtream, מילישניות) – ל"נוספו לאחרונה" */
    val added: Long = 0,
    /** דירוג 0–10 (סרטים, 0 = אין) */
    val rating: Float = 0f,
) : Entry {
    private val lH = Compact.head(logo)
    private val lT = Compact.tail(logo, lH)
    private val uH = Compact.head(url)
    private val uT = Compact.tail(url, uH) ?: ""
    override val logo: String? get() = Compact.join(lH, lT)
    val hasLogo: Boolean get() = lT != null
    val url: String get() = Compact.join(uH, uT) ?: ""
    val hasCatchup get() = archiveDays > 0 || catchupType != null

    fun copy(name: String = this.name, group: String = this.group, url: String = this.url) =
        Channel(key, name, logo, group, url, kind, streamId, epgId, archiveDays, catchupType, catchupSource, added, rating)

    override fun equals(other: Any?) = other is Channel && other.key == key && other.name == name && other.group == group
    override fun hashCode() = key.hashCode()
    override fun toString() = "Channel($key, $name)"
}

class SeriesItem(
    override val key: String,
    override val name: String,
    logo: String?,
    override val group: String,
    val seriesId: Int? = null,
    val plot: String? = null,
    val episodesM3u: List<Episode>? = null,
    val added: Long = 0,
    val rating: Float = 0f,
) : Entry {
    private val lH = Compact.head(logo)
    private val lT = Compact.tail(logo, lH)
    override val logo: String? get() = Compact.join(lH, lT)

    fun copy(name: String = this.name, group: String = this.group) =
        SeriesItem(key, name, logo, group, seriesId, plot, episodesM3u, added, rating)

    override fun equals(other: Any?) = other is SeriesItem && other.key == key && other.name == name && other.group == group
    override fun hashCode() = key.hashCode()
    override fun toString() = "SeriesItem($key, $name)"
}

data class Episode(
    val key: String,
    val title: String,
    val season: Int,
    val episode: Int,
    val url: String,
    val plot: String? = null,
    val image: String? = null,
    /** אורך בשניות (0 = לא ידוע) */
    val durationSec: Int = 0,
)

/** פרטים מלאים לדף סדרה/סרט (כמו נטפליקס) */
data class MediaInfo(
    val plot: String? = null,
    val cast: String? = null,
    val director: String? = null,
    val genre: String? = null,
    val year: String? = null,
    val rating: Double = 0.0,
    val backdrops: List<String> = emptyList(),
    val trailer: String? = null,
    val durationSec: Int = 0,
    val tmdbId: String? = null,
)

data class Content(
    val live: List<Channel>,
    val movies: List<Channel>,
    val series: List<SeriesItem>,
    /** כתובת XMLTV מתוך כותרת ה-M3U (url-tvg) */
    val epgUrl: String? = null,
    /** בטעינה חסכונית: כל שמות הקטגוריות (כולל אלה שלא נטענו) – לניהול קבוצות */
    val allGroups: Map<Kind, List<String>> = emptyMap(),
)

data class EpgEntry(val title: String, val start: Long, val end: Long, val desc: String = "")

data class Playlist(
    val id: String,
    val name: String,
    val type: String, // "m3u" | "xtream"
    val url: String,
    val user: String = "",
    val pass: String = "",
) {
    val isXtream get() = type == "xtream"

    fun toJson(): JSONObject = JSONObject()
        .put("id", id).put("name", name).put("type", type)
        .put("url", url).put("user", user).put("pass", pass)

    companion object {
        fun fromJson(o: JSONObject) = Playlist(
            o.optString("id"), o.optString("name"), o.optString("type", "m3u"),
            o.optString("url"), o.optString("user"), o.optString("pass"),
        )
    }
}

/**
 * פרופיל צופה. ילדים: age = גיל מקסימלי לתוכן, auto = סינון אוטומטי לפי קטגוריות ילדים (בנוסף לאישורים ידניים)
 */
data class Profile(
    val id: String, val name: String, val kids: Boolean, val age: Int = 7, val auto: Boolean = true, val color: Int = 0,
    /** ילדים: מדינות מותרות (ריק = כולן) */
    val countries: Set<String> = emptySet(),
    /** ילדים: נושאים נוספים שמותרים (nature, sport, docu, music, edu) */
    val topics: Set<String> = emptySet(),
    /** ילדים: מדינות לכל סוג תוכן (LIVE/MOVIE/SERIES). חסר = לפי countries */
    val kindCountries: Map<String, Set<String>> = emptyMap(),
    /** ילדים: סוגים שבהם מוצגות רק קטגוריות שההורה בחר מהשרת */
    val pickOnly: Set<String> = emptySet(),
    /** ילדים: סוגים שבהם בתוך הקטגוריות שנבחרו מסננים גם לפי גיל (ערוצים: רק ערוצי ילדים) */
    val ageInside: Set<String> = setOf("LIVE"),
    /** ילדים: סוגים שבהם רק תוכן בעברית ובאנגלית */
    val langOnly: Set<String> = emptySet(),
    /** דמות (אימוג'י) לפרופיל – ריק = אייקון רגיל */
    val avatar: String = "",
) {
    fun countriesFor(kind: String): Set<String> = kindCountries[kind] ?: countries
    fun toJson(): JSONObject = JSONObject().put("id", id).put("name", name).put("kids", kids)
        .put("age", age).put("auto", auto).put("color", color)
        .put("countries", org.json.JSONArray(countries.toList())).put("topics", org.json.JSONArray(topics.toList()))
        .put("kc", JSONObject().apply { kindCountries.forEach { (k, v) -> put(k, org.json.JSONArray(v.toList())) } })
        .put("pick", org.json.JSONArray(pickOnly.toList())).put("ageIn", org.json.JSONArray(ageInside.toList()))
        .put("lang", org.json.JSONArray(langOnly.toList())).put("av", avatar)

    companion object {
        private fun strSet(a: org.json.JSONArray?): Set<String> = a?.let { (0 until it.length()).map { i -> it.optString(i) }.toSet() } ?: emptySet()
        fun fromJson(o: JSONObject) = Profile(o.optString("id"), o.optString("name"), o.optBoolean("kids"),
            o.optInt("age", 7), o.optBoolean("auto", true), o.optInt("color", 0),
            strSet(o.optJSONArray("countries")), strSet(o.optJSONArray("topics")),
            o.optJSONObject("kc")?.let { kc -> kc.keys().asSequence().associateWith { k -> strSet(kc.optJSONArray(k)) } } ?: emptyMap(),
            strSet(o.optJSONArray("pick")),
            if (o.has("ageIn")) strSet(o.optJSONArray("ageIn")) else setOf("LIVE"),
            strSet(o.optJSONArray("lang")), o.optString("av"))
    }
}

/** מה שנשלח לנגן */
data class PlayItem(
    val key: String,
    val title: String,
    val url: String,
    val kind: Kind,
    val logo: String? = null,
    val seriesName: String? = null,
    val season: Int? = null,
    val episode: Int? = null,
    val streamId: Int? = null,
    val epgId: String? = null,
    val channelName: String? = null,
    /** צפייה בתוכנית שכבר שודרה – בלי שמירת המשך צפייה ובלי כתוביות אוטומטיות */
    val isCatchup: Boolean = false,
    /** הקלטה מקומית */
    val isLocal: Boolean = false,
) {
    fun toJson(): JSONObject = JSONObject().apply {
        put("key", key); put("title", title); put("url", url); put("kind", kind.name)
        logo?.let { put("logo", it) }
        seriesName?.let { put("seriesName", it) }
        season?.let { put("season", it) }
        episode?.let { put("episode", it) }
        streamId?.let { put("streamId", it) }
        epgId?.let { put("epgId", it) }
        channelName?.let { put("channelName", it) }
    }

    companion object {
        fun fromJson(o: JSONObject) = PlayItem(
            key = o.optString("key"),
            title = o.optString("title"),
            url = o.optString("url"),
            kind = runCatching { Kind.valueOf(o.optString("kind")) }.getOrDefault(Kind.MOVIE),
            logo = o.optString("logo").ifBlank { null },
            seriesName = o.optString("seriesName").ifBlank { null },
            season = if (o.has("season")) o.optInt("season") else null,
            episode = if (o.has("episode")) o.optInt("episode") else null,
            streamId = if (o.has("streamId")) o.optInt("streamId") else null,
            epgId = o.optString("epgId").ifBlank { null },
            channelName = o.optString("channelName").ifBlank { null },
        )
    }
}

fun Channel.toPlay() = PlayItem(
    key, name, url, kind, logo, streamId = streamId,
    epgId = epgId, channelName = name,
)

fun Episode.toPlay(s: SeriesItem) = PlayItem(
    key = key,
    title = "${s.name} – S%02dE%02d".format(season, episode) +
        (if (title.isNotBlank() && !title.contains(s.name, true)) " · $title" else ""),
    url = url,
    kind = Kind.SERIES,
    logo = image ?: s.logo,
    seriesName = s.name,
    season = season,
    episode = episode,
)
