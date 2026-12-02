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
    private static final long CHECK_EVERY_MS = 3L * 60 * 60 * 1000; // כל 3 שעות לכל היותר

    static File pending;
    private static volatile boolean busy;

    private Updater() {}

    static void check(final Activity a, boolean force) {
        if (busy) return;
        final android.content.SharedPreferences sp = a.getSharedPreferences("upd", Context.MODE_PRIVATE);
        long now = System.currentTimeMillis();
        if (!force && now - sp.getLong("last", 0) < CHECK_EVERY_MS) return;
        sp.edit().putLong("last", now).apply();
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
                if (code <= cur) { busy = false; return; }
                final String vn = name;
                a.runOnUiThread(() -> Toast.makeText(a, "מוריד עדכון לגרסה " + vn + "...", Toast.LENGTH_SHORT).show());
                File dir = new File(a.getCacheDir(), "updates");
                dir.mkdirs();
                File f = new File(dir, "PetPrices-update.apk");
                download(BASE + "PetPrices.apk?t=" + System.currentTimeMillis(), f);
                a.runOnUiThread(() -> install(a, f));
            } catch (Exception ignored) {
                // אין חיבור / אין קובץ גרסה – ננסה בפעם הבאה
            }
            busy = false;
        }).start();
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
