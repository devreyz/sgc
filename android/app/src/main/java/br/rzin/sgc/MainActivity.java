package br.rzin.sgc;

import android.content.Intent;
import android.content.res.Configuration;
import android.net.Uri;
import android.os.Bundle;
import android.os.Build;
import android.graphics.Color;
import android.graphics.Typeface;
import android.graphics.drawable.ColorDrawable;
import android.graphics.drawable.GradientDrawable;
import android.graphics.drawable.LayerDrawable;
import android.view.Gravity;
import android.view.View;
import android.view.ViewGroup;
import android.webkit.CookieManager;
import android.webkit.URLUtil;
import android.webkit.WebBackForwardList;
import android.webkit.WebHistoryItem;
import android.webkit.WebView;
import android.widget.FrameLayout;
import android.widget.LinearLayout;
import android.widget.ProgressBar;
import android.widget.TextView;
import android.widget.Toast;

import java.io.ByteArrayOutputStream;
import java.io.InputStream;
import java.net.HttpURLConnection;
import java.net.URL;

import androidx.activity.OnBackPressedCallback;
import androidx.core.content.ContextCompat;
import androidx.core.graphics.Insets;
import androidx.core.view.ViewCompat;
import androidx.core.view.WindowCompat;
import androidx.core.view.WindowInsetsCompat;
import androidx.core.view.WindowInsetsControllerCompat;

import com.getcapacitor.BridgeActivity;

public class MainActivity extends BridgeActivity {
    private static final String APP_ORIGIN = "https://sgc.rzin.com.br";
    static final String APP_ENTRY_URL = "https://sgc.rzin.com.br/app";
    private static final String APP_PREFERENCES = "sgc_app";
    private static final String ONBOARDING_COMPLETE = "onboarding_complete";
    private final PathNavigationEngine navigationEngine = new PathNavigationEngine();
    private View navigationLoading;
    private TextView navigationLoadingLabel;
    private ColorDrawable navigationBarBackground;

    private void applySystemBarTheme() {
        if (navigationBarBackground != null) {
            navigationBarBackground.setColor(ContextCompat.getColor(this, R.color.campo_system_bar));
        }
        getWindow().setStatusBarColor(Color.TRANSPARENT);
        getWindow().setNavigationBarColor(Color.TRANSPARENT);
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
            getWindow().setNavigationBarContrastEnforced(false);
        }
        WindowInsetsControllerCompat controller =
            new WindowInsetsControllerCompat(getWindow(), getWindow().getDecorView());
        controller.setAppearanceLightStatusBars(false);
        controller.setAppearanceLightNavigationBars(false);
    }

    private void installSystemBarInsets() {
        WindowCompat.setDecorFitsSystemWindows(getWindow(), false);
        View content = findViewById(android.R.id.content);
        navigationBarBackground = new ColorDrawable();
        ColorDrawable statusBarBackground = new ColorDrawable(ContextCompat.getColor(this, R.color.campo_status_bar));
        LayerDrawable background = new LayerDrawable(new ColorDrawable[]{navigationBarBackground, statusBarBackground});
        background.setLayerGravity(1, Gravity.TOP | Gravity.FILL_HORIZONTAL);
        background.setLayerHeight(1, 0);
        content.setBackground(background);

        int systemArea = WindowInsetsCompat.Type.systemBars() | WindowInsetsCompat.Type.displayCutout();
        ViewCompat.setOnApplyWindowInsetsListener(content, (view, insets) -> {
            Insets safeArea = insets.getInsets(systemArea);
            int bottom = insets.isVisible(WindowInsetsCompat.Type.ime()) ? 0 : safeArea.bottom;
            view.setPadding(safeArea.left, safeArea.top, safeArea.right, bottom);
            background.setLayerHeight(1, safeArea.top);
            // Capacitor still receives IME insets and adjusts the WebView for the keyboard.
            return new WindowInsetsCompat.Builder(insets)
                .setInsets(systemArea, Insets.NONE)
                .setInsetsIgnoringVisibility(systemArea, Insets.NONE)
                .setDisplayCutout(null)
                .build();
        });
        ViewCompat.requestApplyInsets(content);
        applySystemBarTheme();
    }

    @Override
    public void onConfigurationChanged(Configuration newConfig) {
        super.onConfigurationChanged(newConfig);
        applySystemBarTheme();
    }

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        registerPlugin(NativeAuthPlugin.class);
        registerPlugin(NativeSharePlugin.class);
        registerPlugin(NativeDocumentPlugin.class);
        registerPlugin(NativeNavigationPlugin.class);
        registerPlugin(NativeCameraPlugin.class);
        registerPlugin(LumeSpeechPlugin.class);
        registerPlugin(NativeQrScannerPlugin.class);
        registerPlugin(NotificationSoundsPlugin.class);
        super.onCreate(savedInstanceState);
        NotificationSoundsPlugin.createChannels(this);
        installSystemBarInsets();

        if (getBridge() != null) {
            WebView webView = getBridge().getWebView();
            String userAgent = webView.getSettings().getUserAgentString();
            if (!userAgent.contains("SGCAndroid/")) {
                webView.getSettings().setUserAgentString(userAgent + " SGCAndroid/1.0");
            }

            getBridge().setWebViewClient(new NavigationWebViewClient(getBridge(), navigationEngine, this));

            webView.setDownloadListener((url, downloadUserAgent, contentDisposition, mimetype, contentLength) -> {
                if (url == null || !url.startsWith(APP_ORIGIN)) return;
                String guessedName = URLUtil.guessFileName(url, contentDisposition, mimetype);
                String resolvedMime = DownloadedFilesStore.normalizeMime(mimetype, guessedName);
                showNavigationLoading("Baixando arquivo…");
                new Thread(() -> {
                    HttpURLConnection conn = null;
                    try {
                        conn = (HttpURLConnection) new URL(url).openConnection();
                        conn.setInstanceFollowRedirects(true);
                        conn.setConnectTimeout(15000);
                        conn.setReadTimeout(30000);
                        String cookie = CookieManager.getInstance().getCookie(url);
                        if (cookie != null && !cookie.isBlank()) conn.setRequestProperty("Cookie", cookie);
                        if (downloadUserAgent != null && !downloadUserAgent.isBlank()) conn.setRequestProperty("User-Agent", downloadUserAgent);
                        int code = conn.getResponseCode();
                        if (code < 200 || code >= 300) throw new IllegalStateException("HTTP " + code);
                        ByteArrayOutputStream out = new ByteArrayOutputStream();
                        byte[] buf = new byte[8192];
                        int total = 0;
                        try (InputStream in = conn.getInputStream()) {
                            int n;
                            while ((n = in.read(buf)) > 0) {
                                total += n;
                                if (total > 35 * 1024 * 1024) throw new IllegalStateException("Arquivo excede 35 MB.");
                                out.write(buf, 0, n);
                            }
                        }
                        String headerMime = conn.getContentType();
                        String headerDisp = conn.getHeaderField("Content-Disposition");
                        String finalName = URLUtil.guessFileName(url, headerDisp != null ? headerDisp : contentDisposition, headerMime != null ? headerMime : resolvedMime);
                        String finalMime = DownloadedFilesStore.normalizeMime(headerMime != null ? headerMime : resolvedMime, finalName);
                        String folder = "application/pdf".equalsIgnoreCase(finalMime) ? "Documentos" : "Exportacoes";
                        DownloadedFilesStore.SavedFile saved = DownloadedFilesStore.saveFile(this, out.toByteArray(), finalName, finalMime, folder, null);
                        DownloadNotificationHelper.showDownloadComplete(this, saved);
                        runOnUiThread(() -> {
                            hideNavigationLoading();
                            Toast.makeText(this, "Arquivo salvo em Downloads/SGC", Toast.LENGTH_SHORT).show();
                            openDownloadedFromListener(saved);
                        });
                    } catch (Exception ignored) {
                        runOnUiThread(() -> {
                            hideNavigationLoading();
                            Toast.makeText(this, "Não foi possível baixar o arquivo.", Toast.LENGTH_SHORT).show();
                        });
                    } finally {
                        if (conn != null) conn.disconnect();
                    }
                }).start();
            });

            boolean openedLink = openAppLink(webView, getIntent()) || openNotificationRoute(webView, getIntent());
            if (!openedLink && savedInstanceState == null && !isOnboardingComplete()) {
                webView.loadUrl("file:///android_asset/onboarding.html");
            }
        }

        getOnBackPressedDispatcher().addCallback(this, new OnBackPressedCallback(true) {
            @Override
            public void handleOnBackPressed() {
                WebView webView = getBridge() == null ? null : getBridge().getWebView();

                if (webView != null) {
                    webView.evaluateJavascript(
                        "(() => { if (window.SgcKeyboard && typeof window.SgcKeyboard.handleBack === 'function' && window.SgcKeyboard.handleBack()) return true; "
                            + "if (window.sgcRouteNavigation) { const result = window.sgcRouteNavigation.back(); "
                            + "return result === false && document.body?.hasAttribute('data-sgc-card-session') ? 'close-card' : result; } "
                            + "if (window.sgcOverlayBack) return window.sgcOverlayBack() || null; "
                            + "const dialog = Array.from(document.querySelectorAll('dialog[open]')).pop(); "
                            + "if (!dialog) return null; "
                            + "if (typeof dialog.requestClose === 'function') dialog.requestClose(); "
                            + "else if (dialog.dispatchEvent(new Event('cancel', {cancelable:true}))) dialog.close(); "
                            + "return true; })()",
                        result -> {
                            if ("\"close-card\"".equals(result)) finish();
                            else if ("false".equals(result)) navigateBack(null);
                            else if (!"true".equals(result)) navigateBack(webView);
                        }
                    );
                } else {
                    navigateBack(null);
                }
            }

            private void navigateBack(WebView webView) {
                if (webView != null && webView.canGoBack()) {
                    WebBackForwardList list = webView.copyBackForwardList();
                    int currentIndex = list == null ? -1 : list.getCurrentIndex();
                    if (currentIndex > 0) {
                        WebHistoryItem currentItem = list.getItemAtIndex(currentIndex);
                        String currentUrl = currentItem == null ? null : currentItem.getUrl();
                        int targetIndex = currentIndex - 1;
                        while (targetIndex > 0 && currentUrl != null && currentUrl.equals(list.getItemAtIndex(targetIndex).getUrl())) {
                            targetIndex--;
                        }
                        int steps = targetIndex - currentIndex;
                        if (webView.canGoBackOrForward(steps)) {
                            webView.goBackOrForward(steps);
                            return;
                        }
                    }
                    webView.goBack();
                    return;
                }

                setEnabled(false);
                try {
                    getOnBackPressedDispatcher().onBackPressed();
                } finally {
                    setEnabled(true);
                }
            }
        });
    }

    @Override public void onNewIntent(Intent intent) {
        super.onNewIntent(intent);
        setIntent(intent);

        if (getBridge() != null) {
            WebView webView = getBridge().getWebView();
            if (!openAppLink(webView, intent)) openNotificationRoute(webView, intent);
        }
    }

    private boolean openAppLink(WebView webView, Intent intent) {
        if (webView == null || intent == null || !Intent.ACTION_VIEW.equals(intent.getAction())) return false;
        Uri uri = intent.getData();
        if (uri == null || !"https".equals(uri.getScheme()) || !"sgc.rzin.com.br".equals(uri.getHost())
            || uri.getUserInfo() != null || (uri.getPort() != -1 && uri.getPort() != 443)) return false;

        String path = uri.getEncodedPath();
        if (path == null || !path.matches("/(?:app|login|member-access(?:/[a-f0-9]{64}(?:/scan)?)?|c/[A-Za-z0-9_-]{43}|mcp/preview/mcpf_[a-f0-9]{64}|mcp/upload/mcpu_[a-f0-9]{64})")) return false;

        intent.setData(null);
        String query = path.startsWith("/c/") ? "?scan=1" : path.endsWith("/scan") ? "?start=1" : "";
        if (path.startsWith("/mcp/preview/")) {
            showNavigationLoading("Abrindo documento…");
        }
        webView.loadUrl(APP_ORIGIN + path + query);
        return true;
    }

    void completeOnboarding(WebView webView) {
        getSharedPreferences(APP_PREFERENCES, MODE_PRIVATE)
            .edit()
            .putBoolean(ONBOARDING_COMPLETE, true)
            .apply();
        webView.loadUrl(APP_ENTRY_URL);
    }

    void showNavigationLoading(String message) {
        runOnUiThread(() -> {
            if (isFinishing()) return;
            if (navigationLoading != null) {
                navigationLoadingLabel.setText(message);
                return;
            }

            FrameLayout host = findViewById(android.R.id.content);
            if (host == null) return;
            FrameLayout overlay = new FrameLayout(this);
            overlay.setClickable(true);
            overlay.setBackgroundColor(Color.argb(28, 6, 37, 25));
            int surface = Color.parseColor("#14251e");
            int ink = Color.parseColor("#eff5ed");
            LinearLayout indicator = new LinearLayout(this);
            indicator.setOrientation(LinearLayout.VERTICAL);
            indicator.setPadding(dp(16), dp(10), dp(16), dp(10));
            GradientDrawable background = new GradientDrawable();
            background.setColor(surface);
            background.setCornerRadius(dp(12));
            background.setStroke(dp(1), Color.parseColor("#345548"));
            indicator.setBackground(background);
            indicator.setElevation(dp(5));

            TextView label = new TextView(this);
            label.setText(message);
            label.setTextColor(ink);
            label.setTextSize(13);
            label.setTypeface(null, Typeface.BOLD);
            label.setAccessibilityLiveRegion(View.ACCESSIBILITY_LIVE_REGION_POLITE);
            indicator.addView(label);
            ProgressBar progress = new ProgressBar(this, null, android.R.attr.progressBarStyleHorizontal);
            progress.setIndeterminate(true);
            progress.setIndeterminateTintList(android.content.res.ColorStateList.valueOf(Color.parseColor("#cfe866")));
            progress.setImportantForAccessibility(View.IMPORTANT_FOR_ACCESSIBILITY_NO);
            LinearLayout.LayoutParams progressParams = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, dp(2));
            progressParams.topMargin = dp(6);
            indicator.addView(progress, progressParams);

            FrameLayout.LayoutParams indicatorParams = new FrameLayout.LayoutParams(dp(235), ViewGroup.LayoutParams.WRAP_CONTENT, Gravity.BOTTOM | Gravity.CENTER_HORIZONTAL);
            WindowInsetsCompat insets = ViewCompat.getRootWindowInsets(host);
            indicatorParams.bottomMargin = dp(22) + (insets == null ? 0 : insets.getInsets(WindowInsetsCompat.Type.systemBars()).bottom);
            overlay.addView(indicator, indicatorParams);
            host.addView(overlay, new FrameLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.MATCH_PARENT));
            navigationLoading = overlay;
            navigationLoadingLabel = label;
            overlay.postDelayed(() -> {
                if (navigationLoading == overlay) hideNavigationLoading();
            }, 20000);
        });
    }

    void hideNavigationLoading() {
        runOnUiThread(() -> {
            View overlay = navigationLoading;
            navigationLoading = null;
            navigationLoadingLabel = null;
            if (overlay == null) return;
            if (overlay.getParent() instanceof ViewGroup host) host.removeView(overlay);
        });
    }

    @Override public void onResume() {
        super.onResume();
        // Ao retornar do visualizador de PDF, nenhuma tela de carregamento
        // pode permanecer por cima do WebView.
        hideNavigationLoading();
    }

    private void openDownloadedFromListener(DownloadedFilesStore.SavedFile saved) {
        if ("application/pdf".equalsIgnoreCase(saved.mimeType())) {
            Intent intent = new Intent(this, PdfViewerActivity.class);
            intent.putExtra(PdfViewerActivity.EXTRA_CONTENT_URI, saved.uri().toString());
            intent.putExtra(PdfViewerActivity.EXTRA_FILE_NAME, saved.fileName());
            intent.putExtra(PdfViewerActivity.EXTRA_TITLE, saved.title());
            intent.putExtra(PdfViewerActivity.EXTRA_RELATIVE_PATH, saved.relativePath());
            startActivity(intent);
            return;
        }
        try {
            Intent view = new Intent(Intent.ACTION_VIEW);
            view.setDataAndType(saved.uri(), saved.mimeType());
            view.addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION);
            startActivity(view);
        } catch (Exception ignored) {
            try {
                Intent viewText = new Intent(Intent.ACTION_VIEW);
                viewText.setDataAndType(saved.uri(), "text/plain");
                viewText.addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION);
                startActivity(viewText);
            } catch (Exception ignoredAgain) {
                Intent share = new Intent(Intent.ACTION_SEND);
                share.setType(saved.mimeType());
                share.putExtra(Intent.EXTRA_STREAM, saved.uri());
                share.addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION);
                startActivity(Intent.createChooser(share, "Abrir ou enviar arquivo"));
            }
        }
    }

    private int dp(int value) {
        return Math.round(value * getResources().getDisplayMetrics().density);
    }

    private boolean openNotificationRoute(WebView webView, Intent intent) {
        if (webView == null || intent == null) return false;

        String route = intent.getStringExtra("route");
        if (route == null) route = intent.getStringExtra("notification_route");
        if (route == null || !route.matches("^/[A-Za-z0-9_-]+/notifications/[0-9a-fA-F-]{36}/open$")) return false;

        intent.removeExtra("route");
        intent.removeExtra("notification_route");
        showNavigationLoading("Abrindo notificação...");
        webView.loadUrl(APP_ORIGIN + route);

        return true;
    }

    private boolean isOnboardingComplete() {
        return getSharedPreferences(APP_PREFERENCES, MODE_PRIVATE)
            .getBoolean(ONBOARDING_COMPLETE, false);
    }
}
