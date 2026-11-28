package com.tbm.iptv.player

import android.content.Context
import android.net.ConnectivityManager
import android.net.Network
import android.net.NetworkCapabilities
import android.net.NetworkRequest
import android.os.Build
import com.tbm.iptv.data.Prefs

/**
 * מעבר ל-data של הסים כשה-Wi-Fi מחובר אבל לא מעביר תעבורה (נתקע), וחזרה ל-Wi-Fi כשהוא שוב תקין.
 * כל החיבורים של האפליקציה (ניגון, כתוביות) עוברים דרך הרשת שנבחרה.
 */
class CellFallback(private val ctx: Context, private val onSwitched: () -> Unit) {
    private val cm = ctx.getSystemService(Context.CONNECTIVITY_SERVICE) as ConnectivityManager
    @Volatile var onCell = false; private set
    private var cellNet: Network? = null
    private var cellCb: ConnectivityManager.NetworkCallback? = null
    private var since = 0L

    val enabled get() = Prefs.bool("net_cell_fallback", true) &&
        ctx.packageManager.hasSystemFeature(android.content.pm.PackageManager.FEATURE_TELEPHONY)

    private fun caps(n: Network?) = n?.let { runCatching { cm.getNetworkCapabilities(it) }.getOrNull() }

    /** הרשת הפעילה כרגע היא Wi-Fi */
    fun onWifi(): Boolean = caps(cm.activeNetwork)?.hasTransport(NetworkCapabilities.TRANSPORT_WIFI) == true

    /** מבקש רשת סלולרית ומעביר אליה את כל התעבורה של האפליקציה */
    fun switchToCell() {
        if (onCell || cellCb != null || !enabled || !onWifi()) return
        val req = NetworkRequest.Builder()
            .addTransportType(NetworkCapabilities.TRANSPORT_CELLULAR)
            .addCapability(NetworkCapabilities.NET_CAPABILITY_INTERNET).build()
        val cb = object : ConnectivityManager.NetworkCallback() {
            override fun onAvailable(network: Network) {
                if (onCell) return
                cellNet = network
                if (runCatching { cm.bindProcessToNetwork(network) }.getOrDefault(false)) {
                    onCell = true; since = System.currentTimeMillis()
                    runCatching { com.tbm.iptv.data.Http.client.connectionPool.evictAll() }
                    onSwitched()
                }
            }
            override fun onLost(network: Network) { if (network == cellNet) backToDefault() }
            override fun onUnavailable() { cellCb = null }
        }
        cellCb = cb
        runCatching {
            if (Build.VERSION.SDK_INT >= 26) cm.requestNetwork(req, cb, 10_000) else cm.requestNetwork(req, cb)
        }.onFailure { cellCb = null }
    }

    /** חזרה לרשת הרגילה (Wi-Fi) */
    fun backToDefault(notify: Boolean = true) {
        val was = onCell
        runCatching { cm.bindProcessToNetwork(null) }
        cellCb?.let { cb -> runCatching { cm.unregisterNetworkCallback(cb) } }
        cellCb = null; cellNet = null; onCell = false
        if (was) {
            runCatching { com.tbm.iptv.data.Http.client.connectionPool.evictAll() }
            if (notify) onSwitched()
        }
    }

    /** נקרא כל כמה שניות: אחרי 5 דקות על הסים – אם יש Wi-Fi תקין (מאומת), חוזרים אליו כדי לחסוך בחבילה */
    fun maybeReturnToWifi(): Boolean {
        if (!onCell || System.currentTimeMillis() - since < 5 * 60_000L) return false
        val wifiOk = runCatching {
            cm.allNetworks.any { n ->
                val c = cm.getNetworkCapabilities(n)
                c != null && c.hasTransport(NetworkCapabilities.TRANSPORT_WIFI) && c.hasCapability(NetworkCapabilities.NET_CAPABILITY_VALIDATED)
            }
        }.getOrDefault(false)
        if (!wifiOk) { since = System.currentTimeMillis(); return false }
        backToDefault()
        return true
    }
}
