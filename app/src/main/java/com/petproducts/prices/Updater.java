package com.petproducts.prices;

import android.app.Activity;
import android.app.PendingIntent;
import android.content.Context;
import android.content.Intent;
import android.content.pm.PackageInstaller;
import android.net.Uri;
import android.os.Build;
import android.provider.Settings;
import android.widget.Toast;

import java.io.BufferedReader;
import java.io.File;
import java.io.FileInputStream;
import java.io.FileOutputStream;
import java.io.InputStream;
import java.io.InputStreamReader;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;

/**
 * עדכון אוטומטי: בודק את version.txt בענף pet-prices-apk ב-GitHub,
 * ואם יש גרסה חדשה – מוריד את ה-APK ומתקין (Android מציג אישור התקנה).
 */
final class Updater {

    private static final String BASE = "https://raw.githubusercontent.com/TBMEng23/Private/pet-prices-apk/";

    static File pending;
    private static volatile boolean busy;

    private Updater() {}

    /**
     * בודק עדכון רק בפתיחת האפליקציה. אם יש – מוריד ברקע ושואל אם להתקין.
     * לפני ההתקנה שומר את השדה הפתוח באתר ומחכה שכל השמירות יסתיימו.
     */
    static void check(final Activity a, final android.webkit.WebView web, final boolean manual) {
        if (busy) {
            if (manual) Toast.makeText(a, "בודק עדכונים...", Toast.LENGTH_SHORT).show();
            return;
        }
        busy = true;
        new Thread(() -> {
            try {
                String txt = readText(BASE + "version.txt?t=" + System.currentTimeMillis());
                long code = 0;
                String name = "";
                for (String line : txt.split("\n")) {
                    line = line.trim();
                    if (line.startsWith("versionCode=")) code = Long.parseLong(line.substring(12).trim());
                    if (line.startsWith("versionName=")) name = line.substring(12).trim();
                }
                long cur = Build.VERSION.SDK_INT >= 28
                        ? a.getPackageManager().getPackageInfo(a.getPackageName(), 0).getLongVersionCode()
                        : a.getPackageManager().getPackageInfo(a.getPackageName(), 0).versionCode;
                if (code > cur) {
                    File dir = new File(a.getCacheDir(), "updates");
                    dir.mkdirs();
                    final File f = new File(dir, "PetPrices-update.apk");
                    download(BASE + "PetPrices.apk?t=" + System.currentTimeMillis(), f);
                    final String vn = name;
                    a.runOnUiThread(() -> ask(a, web, f, vn));
                } else if (manual) {
                    final String cn = a.getPackageManager().getPackageInfo(a.getPackageName(), 0).versionName;
                    a.runOnUiThread(() -> Toast.makeText(a, "האפליקציה מעודכנת (גרסה " + cn + ")", Toast.LENGTH_LONG).show());
                }
            } catch (Exception e) {
                // אין חיבור / אין קובץ גרסה – ננסה בפתיחה הבאה
                if (manual) a.runOnUiThread(() -> Toast.makeText(a, "לא ניתן לבדוק עדכונים כרגע – בדוק חיבור לאינטרנט", Toast.LENGTH_LONG).show());
            }
            busy = false;
        }).start();
    }

    private static void ask(final Activity a, final android.webkit.WebView web, final File f, String vn) {
        if (a.isFinishing()) return;
        new android.app.AlertDialog.Builder(a)
                .setTitle("עדכון לאפליקציה")
                .setMessage("גרסה " + vn + " מוכנה להתקנה.\nכל מה שהזנת נשמר באתר ולא יימחק.\nלהתקין עכשיו?")
                .setPositiveButton("התקן עכשיו", (d, w) -> flushThenInstall(a, web, f, 0))
                .setNegativeButton("אחר כך", null)
                .show();
    }

    /** שומר שדה פתוח באתר, מחכה שאין שמירות בדרך (עד 20 שניות), ואז מתקין. */
    private static void flushThenInstall(final Activity a, final android.webkit.WebView web, final File f, final int tries) {
        if (web == null) { install(a, f); return; }
        web.evaluateJavascript("(window.ppFlush?window.ppFlush():0)", res -> {
            int pend = 0;
            try { pend = (int) Double.parseDouble(res == null || "null".equals(res) ? "0" : res); } catch (Exception ignored) {}
            if (pend > 0 && tries < 28) {
                if (tries == 0) Toast.makeText(a, "שומר שינויים לפני העדכון...", Toast.LENGTH_SHORT).show();
                web.postDelayed(() -> flushThenInstall(a, web, f, tries + 1), 700);
            } else {
                web.postDelayed(() -> install(a, f), 400);
            }
        });
    }

    /** נקרא ב-onResume: אם המשתמש חזר מהגדרת "התקנת אפליקציות לא מוכרות" – ממשיכים להתקנה. */
    static void resume(Activity a) {
        if (pending != null && (Build.VERSION.SDK_INT < 26 || a.getPackageManager().canRequestPackageInstalls())) {
            File f = pending;
            pending = null;
            install(a, f);
        }
    }

    static void install(Activity a, File f) {
        try {
            if (Build.VERSION.SDK_INT >= 26 && !a.getPackageManager().canRequestPackageInstalls()) {
                pending = f;
                Toast.makeText(a, "כדי לעדכן את האפליקציה יש לאשר התקנה מהאפליקציה הזו", Toast.LENGTH_LONG).show();
                a.startActivity(new Intent(Settings.ACTION_MANAGE_UNKNOWN_APP_SOURCES, Uri.parse("package:" + a.getPackageName())));
                return;
            }
            PackageInstaller pi = a.getPackageManager().getPackageInstaller();
            PackageInstaller.SessionParams p = new PackageInstaller.SessionParams(PackageInstaller.SessionParams.MODE_FULL_INSTALL);
            p.setAppPackageName(a.getPackageName());
            if (Build.VERSION.SDK_INT >= 31) p.setRequireUserAction(PackageInstaller.SessionParams.USER_ACTION_NOT_REQUIRED);
            if (Build.VERSION.SDK_INT >= 34) p.setRequestUpdateOwnership(true);
            int id = pi.createSession(p);
            PackageInstaller.Session s = pi.openSession(id);
            try (OutputStream o = s.openWrite("app", 0, f.length()); InputStream in = new FileInputStream(f)) {
                byte[] buf = new byte[65536];
                int n;
                while ((n = in.read(buf)) > 0) o.write(buf, 0, n);
                s.fsync(o);
            }
            int flags = PendingIntent.FLAG_UPDATE_CURRENT | (Build.VERSION.SDK_INT >= 31 ? PendingIntent.FLAG_MUTABLE : 0);
            PendingIntent pend = PendingIntent.getBroadcast(a, id,
                    new Intent(a, InstallReceiver.class).setPackage(a.getPackageName()), flags);
            s.commit(pend.getIntentSender());
            s.close();
        } catch (Exception e) {
            Toast.makeText(a, "העדכון נכשל: " + e.getMessage(), Toast.LENGTH_LONG).show();
        }
    }

    private static HttpURLConnection open(String url) throws Exception {
        HttpURLConnection c = (HttpURLConnection) new URL(url).openConnection();
        c.setConnectTimeout(15000);
        c.setReadTimeout(60000);
        c.setUseCaches(false);
        c.setInstanceFollowRedirects(true);
        if (c.getResponseCode() != 200) throw new Exception("HTTP " + c.getResponseCode());
        return c;
    }

    private static String readText(String url) throws Exception {
        HttpURLConnection c = open(url);
        StringBuilder sb = new StringBuilder();
        try (BufferedReader r = new BufferedReader(new InputStreamReader(c.getInputStream(), "UTF-8"))) {
            String l;
            while ((l = r.readLine()) != null) sb.append(l).append('\n');
        }
        return sb.toString();
    }

    private static void download(String url, File out) throws Exception {
        HttpURLConnection c = open(url);
        File tmp = new File(out.getPath() + ".part");
        try (InputStream in = c.getInputStream(); OutputStream o = new FileOutputStream(tmp)) {
            byte[] buf = new byte[65536];
            int n;
            while ((n = in.read(buf)) > 0) o.write(buf, 0, n);
        }
        if (out.exists()) out.delete();
        if (!tmp.renameTo(out)) throw new Exception("rename failed");
    }
}
