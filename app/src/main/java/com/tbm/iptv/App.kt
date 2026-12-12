package com.tbm.iptv

import android.app.Application
import com.tbm.iptv.data.Prefs

class App : Application(), coil.ImageLoaderFactory {
    override fun onCreate() {
        super.onCreate()
        instance = this
        CrashLog.install(this)
        CrashLog.watchdog()
        CrashLog.census = {
            val c = com.tbm.iptv.data.Repo.content
            "live=${c?.live?.size} movies=${c?.movies?.size} series=${c?.series?.size} epg=${com.tbm.iptv.data.Epg.entryCount()} [${com.tbm.iptv.data.Epg.status}] " +
                "memo=${runCatching { com.tbm.iptv.data.Memo.total() }.getOrNull()} img=${runCatching { coil.Coil.imageLoader(this).memoryCache?.size?.div(1024) }.getOrNull()}K"
        }
        Prefs.init(this)
        // סופרים מסכים פתוחים – עדכון ברקע מותקן רק כשלא משתמשים באפליקציה (גם לא בנגן)
        registerActivityLifecycleCallbacks(object : ActivityLifecycleCallbacks {
            override fun onActivityStarted(a: android.app.Activity) { com.tbm.iptv.data.Updater.visible++ }
            override fun onActivityStopped(a: android.app.Activity) { com.tbm.iptv.data.Updater.visible = (com.tbm.iptv.data.Updater.visible - 1).coerceAtLeast(0) }
            override fun onActivityCreated(a: android.app.Activity, b: android.os.Bundle?) {}
            override fun onActivityResumed(a: android.app.Activity) {}
            override fun onActivityPaused(a: android.app.Activity) {}
            override fun onActivitySaveInstanceState(a: android.app.Activity, b: android.os.Bundle) {}
            override fun onActivityDestroyed(a: android.app.Activity) {}
        })
        com.tbm.iptv.data.UpdateJob.schedule(this)
        Perf.seedIfRequested()
        Perf.startMonitor()
        I18n.init()
        runCatching { com.tbm.iptv.data.Memo.start() }
        runCatching { com.tbm.iptv.data.Cloud.init() }
        if (!Perf.testMode) runCatching { com.tbm.iptv.data.Devices.register(this) }
        warmStateHolders()
    }

    /** יוצר מראש אובייקטים גלובליים עם Compose state, על ה-main thread ומחוץ לציור מסך (מונע את קריסת ה-snapshot) */
    private fun warmStateHolders() {
        runCatching {
            com.tbm.iptv.data.Catalog.ready.intValue
            com.tbm.iptv.data.Parental.unlocked
            com.tbm.iptv.data.Epg.version.intValue
            com.tbm.iptv.data.Updater.status
            com.tbm.iptv.player.PlayerHolder.miniActive
        }
    }

    /**
     * טוען התמונות (פוסטרים/לוגואים) – מותאם לסטרימר חלש, כמו באפליקציות הגדולות:
     *  • כל תמונה מפוענחת רק בגודל שבו היא מוצגת (פוסטר 2000x3000 מהספק → ~240x360) ולא בגודל המקור
     *  • במכשיר חלש: מטמון זיכרון קטן וקבוע, צבע 16-bit (חצי זיכרון), עד 2 פענוחים במקביל
     *  • מטמון קבוע בדיסק – גלילה חוזרת לא מורידה ולא מפענחת שוב מהרשת
     */
    override fun newImageLoader(): coil.ImageLoader {
        val low = com.tbm.iptv.player.PlayerFactory.lowMem(this)
        return coil.ImageLoader.Builder(this)
            .okHttpClient { com.tbm.iptv.data.Http.client }
            .memoryCache {
                coil.memory.MemoryCache.Builder(this)
                    .apply { if (low) maxSizeBytes(14 * 1024 * 1024) else maxSizePercent(0.15) }
                    .build()
            }
            .diskCache {
                coil.disk.DiskCache.Builder().directory(cacheDir.resolve("img")).maxSizeBytes(250L * 1024 * 1024).build()
            }
            .respectCacheHeaders(false)
            .crossfade(false)
            .allowRgb565(low)
            // במכשיר חלש: בלי תמונות "חומרה" – זיכרון הגרפיקה בסטרימר קטן ומוגבל, ומילוי שלו מפיל את האפליקציה בלי הודעה
            .allowHardware(!low)
            .apply {
                if (low) {
                    decoderDispatcher(kotlinx.coroutines.Dispatchers.IO.limitedParallelism(2))
                    fetcherDispatcher(kotlinx.coroutines.Dispatchers.IO.limitedParallelism(4))
                }
            }
            .build()
    }

    companion object {
        lateinit var instance: App
            private set
    }

    override fun onTrimMemory(level: Int) {
        super.onTrimMemory(level)
        // המערכת מבקשת לפנות זיכרון – זורקים מטמונים של המסכים (יחושבו מחדש ברקע כשצריך)
        runCatching { com.tbm.iptv.data.Memo.flushAll() }
        if (level >= android.content.ComponentCallbacks2.TRIM_MEMORY_RUNNING_LOW) {
            runCatching { com.tbm.iptv.ui.clearUiCaches() }
            runCatching { com.tbm.iptv.data.Catalog.trim() }
            runCatching { coil.Coil.imageLoader(this).memoryCache?.clear() }
        }
    }
}
