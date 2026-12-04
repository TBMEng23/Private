package com.petproducts.prices;

import android.annotation.SuppressLint;
import android.app.Activity;
import android.content.Intent;
import android.net.Uri;
import android.os.Bundle;
import android.graphics.Color;
import android.os.Build;
import android.view.View;
import android.view.WindowInsets;
import android.widget.LinearLayout;
import android.webkit.CookieManager;
import android.webkit.JavascriptInterface;
import com.google.mlkit.vision.barcode.common.Barcode;
import com.google.mlkit.vision.codescanner.GmsBarcodeScannerOptions;
import com.google.mlkit.vision.codescanner.GmsBarcodeScanning;
import org.json.JSONObject;
import android.content.ContentValues;
import android.os.Environment;
import android.provider.MediaStore;
import android.print.PrintAttributes;
import android.print.PrintManager;
import android.util.Base64;
import android.widget.Toast;
import java.io.File;
import java.io.FileOutputStream;
import java.io.OutputStream;
import android.webkit.ValueCallback;
import android.webkit.WebChromeClient;
import android.webkit.WebResourceError;
import android.webkit.WebResourceRequest;
import android.webkit.WebSettings;
import android.webkit.WebView;
import android.webkit.WebViewClient;

/** עטיפה לאפליקציית המחירים של Pet Products (petproducts.co.il/pp-app). */
public class MainActivity extends Activity {

    private static final String HOST = "petproducts.co.il";
    private static final String START = "https://petproducts.co.il/wp-admin/admin.php?page=pp-app";

    private WebView web;
    private ValueCallback<Uri[]> fileCb;
    private static final int PICK = 77;

    @SuppressLint("SetJavaScriptEnabled")
    @Override
    protected void onCreate(Bundle state) {
        super.onCreate(state);
        web = new WebView(this);
        web.setLayoutDirection(View.LAYOUT_DIRECTION_RTL);

        // מרווח לשורת הסטטוס למעלה ולכפתורי הניווט / המקלדת למטה (Android 15 מצייר מתחתיהם)
        final LinearLayout root = new LinearLayout(this);
        root.setOrientation(LinearLayout.VERTICAL);
        root.setBackgroundColor(Color.WHITE);
        final View top = new View(this);
        top.setBackgroundColor(Color.parseColor("#1F6B4F"));
        final View bottom = new View(this);
        bottom.setBackgroundColor(Color.WHITE);
        root.addView(top, new LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, 0));
        root.addView(web, new LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, 0, 1f));
        root.addView(bottom, new LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, 0));
        root.setOnApplyWindowInsetsListener((v, in) -> {
            int t, b;
            if (Build.VERSION.SDK_INT >= 30) {
                android.graphics.Insets sb = in.getInsets(WindowInsets.Type.systemBars() | WindowInsets.Type.displayCutout());
                android.graphics.Insets ime = in.getInsets(WindowInsets.Type.ime());
                t = sb.top;
                b = Math.max(sb.bottom, ime.bottom);
            } else {
                t = in.getSystemWindowInsetTop();
                b = in.getSystemWindowInsetBottom();
            }
            top.getLayoutParams().height = t;
            bottom.getLayoutParams().height = b;
            top.requestLayout();
            bottom.requestLayout();
            return in;
        });
        setContentView(root);

        WebSettings s = web.getSettings();
        s.setJavaScriptEnabled(true);
        s.setDomStorageEnabled(true);
        s.setLoadWithOverviewMode(true);
        s.setUseWideViewPort(true);
        s.setSupportMultipleWindows(false);
        s.setUserAgentString(s.getUserAgentString() + " PetPricesApp");

        CookieManager cm = CookieManager.getInstance();
        cm.setAcceptCookie(true);
        cm.setAcceptThirdPartyCookies(web, true);

        // גשר לדף: גרסת האפליקציה ובדיקת עדכונים ידנית (מסך "תפריט")
        web.addJavascriptInterface(new Object() {
            @JavascriptInterface
            public String version() {
                try {
                    return getPackageManager().getPackageInfo(getPackageName(), 0).versionName;
                } catch (Exception e) {
                    return "";
                }
            }

            @JavascriptInterface
            public void checkUpdate() {
                runOnUiThread(() -> Updater.check(MainActivity.this, web, true));
            }

            // סריקת ברקוד (סורק של Google Play Services, בלי הרשאת מצלמה לאפליקציה)
            @JavascriptInterface
            public void scan() {
                runOnUiThread(() -> {
                    GmsBarcodeScannerOptions o = new GmsBarcodeScannerOptions.Builder()
                            .setBarcodeFormats(Barcode.FORMAT_EAN_13, Barcode.FORMAT_EAN_8, Barcode.FORMAT_UPC_A,
                                    Barcode.FORMAT_UPC_E, Barcode.FORMAT_CODE_128, Barcode.FORMAT_CODE_39, Barcode.FORMAT_ITF)
                            .enableAutoZoom()
                            .build();
                    GmsBarcodeScanning.getClient(MainActivity.this, o).startScan()
                            .addOnSuccessListener(b -> {
                                String v = b.getRawValue() == null ? "" : b.getRawValue();
                                web.evaluateJavascript("window.ppScanned&&ppScanned(" + JSONObject.quote(v) + ")", null);
                            })
                            .addOnFailureListener(e -> web.evaluateJavascript(
                                    "window.ppScanFail&&ppScanFail(" + JSONObject.quote("לא ניתן לפתוח את הסורק: " + e.getMessage()) + ")", null));
                });
            }

            // הדפסה / שמירה כ-PDF של הדף הפתוח (חשבון ללקוח)
            @JavascriptInterface
            public void print(String title) {
                runOnUiThread(() -> {
                    try {
                        PrintManager pm = (PrintManager) getSystemService(PRINT_SERVICE);
                        String t = (title == null || title.isEmpty()) ? "Pet Products" : title;
                        pm.print(t, web.createPrintDocumentAdapter(t), new PrintAttributes.Builder()
                                .setMediaSize(PrintAttributes.MediaSize.ISO_A4).build());
                    } catch (Exception e) {
                        Toast.makeText(MainActivity.this, "לא ניתן להדפיס: " + e.getMessage(), Toast.LENGTH_LONG).show();
                    }
                });
            }

            // שמירת קובץ (למשל אקסל גיבוי) בתיקיית ההורדות ופתיחה שלו
            @JavascriptInterface
            public void saveFile(String name, String mime, String b64) {
                runOnUiThread(() -> {
                    try {
                        byte[] data = Base64.decode(b64, Base64.DEFAULT);
                        Uri out;
                        if (Build.VERSION.SDK_INT >= 29) {
                            ContentValues cv = new ContentValues();
                            cv.put(MediaStore.Downloads.DISPLAY_NAME, name);
                            cv.put(MediaStore.Downloads.MIME_TYPE, mime);
                            out = getContentResolver().insert(MediaStore.Downloads.EXTERNAL_CONTENT_URI, cv);
                            try (OutputStream os = getContentResolver().openOutputStream(out)) { os.write(data); }
                        } else {
                            File d = getExternalFilesDir(Environment.DIRECTORY_DOWNLOADS);
                            File f = new File(d, name);
                            try (FileOutputStream os = new FileOutputStream(f)) { os.write(data); }
                            out = null;
                        }
                        Toast.makeText(MainActivity.this, "נשמר בהורדות: " + name, Toast.LENGTH_LONG).show();
                        if (out != null) {
                            Intent i = new Intent(Intent.ACTION_VIEW);
                            i.setDataAndType(out, mime);
                            i.addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION);
                            try { startActivity(i); } catch (Exception ignored) { }
                        }
                    } catch (Exception e) {
                        Toast.makeText(MainActivity.this, "שמירת הקובץ נכשלה: " + e.getMessage(), Toast.LENGTH_LONG).show();
                    }
                });
            }
        }, "PPApp");

        web.setWebChromeClient(new WebChromeClient() {
            @Override
            public boolean onShowFileChooser(WebView v, ValueCallback<Uri[]> cb, FileChooserParams p) {
                if (fileCb != null) fileCb.onReceiveValue(null);
                fileCb = cb;
                try {
                    Intent i = new Intent(Intent.ACTION_GET_CONTENT);
                    i.addCategory(Intent.CATEGORY_OPENABLE);
                    i.setType("image/*");
                    i.putExtra(Intent.EXTRA_ALLOW_MULTIPLE, p.getMode() == FileChooserParams.MODE_OPEN_MULTIPLE);
                    startActivityForResult(Intent.createChooser(i, "בחירת תמונה"), PICK);
                } catch (Exception e) {
                    fileCb = null;
                    return false;
                }
                return true;
            }
        });
        web.setWebViewClient(new WebViewClient() {
            @Override
            public boolean shouldOverrideUrlLoading(WebView v, WebResourceRequest req) {
                Uri u = req.getUrl();
                String h = u.getHost();
                if (h != null && (h.equals(HOST) || h.endsWith("." + HOST))) {
                    return false;
                }
                try {
                    startActivity(new Intent(Intent.ACTION_VIEW, u));
                } catch (Exception ignored) {
                }
                return true;
            }

            @Override
            public void onPageFinished(WebView v, String url) {
                CookieManager.getInstance().flush();
            }

            @Override
            public void onReceivedError(WebView v, WebResourceRequest req, WebResourceError err) {
                if (req.isForMainFrame()) {
                    String html = "<html dir='rtl'><body style='font-family:sans-serif;text-align:center;padding:40px 20px;color:#1d2b25'>"
                            + "<h3>אין חיבור לאינטרנט</h3><p>בדוק את החיבור ונסה שוב.</p>"
                            + "<a href='" + START + "' style='display:inline-block;margin-top:12px;padding:12px 24px;background:#1f6b4f;color:#fff;border-radius:10px;text-decoration:none'>נסה שוב</a>"
                            + "</body></html>";
                    v.loadDataWithBaseURL(START, html, "text/html", "utf-8", null);
                }
            }
        });

        if (state != null) {
            web.restoreState(state);
        } else {
            web.loadUrl(START);
        }
        if (state == null) Updater.check(this, web, false);
    }

    @Override
    protected void onActivityResult(int req, int res, Intent data) {
        super.onActivityResult(req, res, data);
        if (req != PICK || fileCb == null) return;
        Uri[] out = null;
        if (res == RESULT_OK && data != null) {
            if (data.getClipData() != null) {
                int n = data.getClipData().getItemCount();
                out = new Uri[n];
                for (int k = 0; k < n; k++) out[k] = data.getClipData().getItemAt(k).getUri();
            } else if (data.getData() != null) {
                out = new Uri[]{data.getData()};
            }
        }
        fileCb.onReceiveValue(out);
        fileCb = null;
    }

    @Override
    protected void onResume() {
        super.onResume();
        Updater.resume(this);
    }

    @Override
    protected void onSaveInstanceState(Bundle out) {
        super.onSaveInstanceState(out);
        web.saveState(out);
    }

    @Override
    protected void onPause() {
        super.onPause();
        CookieManager.getInstance().flush();
    }

    @Override
    public void onBackPressed() {
        if (web.canGoBack()) {
            web.goBack();
        } else {
            super.onBackPressed();
        }
    }
}
