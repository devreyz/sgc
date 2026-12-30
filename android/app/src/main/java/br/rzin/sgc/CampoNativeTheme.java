package br.rzin.sgc;

import android.app.Activity;
import android.content.Context;
import android.content.Intent;
import android.content.SharedPreferences;
import android.content.res.Configuration;
import android.graphics.Color;
import android.os.Build;
import android.view.Window;

import androidx.core.view.WindowCompat;
import androidx.core.view.WindowInsetsControllerCompat;

public final class CampoNativeTheme {
    public static final String EXTRA_THEME = "campo_theme";
    private static final String PREFS = "sgc_app";
    private static final String KEY_THEME = "ui_theme";

    public final boolean isDark;
    public final String name;
    public final int statusBar;
    public final int navBar;
    public final int canvas;
    public final int surface;
    public final int surfaceSoft;
    public final int border;
    public final int text;
    public final int textSecondary;
    public final int textMuted;
    public final int headerBg;
    public final int headerText;
    public final int headerMuted;
    public final int headerButtonBg;
    public final int headerButtonBorder;
    public final int primary;
    public final int primaryText;
    public final int accent;
    public final int onAccent;
    public final int danger;
    public final int dangerSoft;
    public final int dangerBorder;
    public final int pdfBadgeBg;
    public final int pdfBadgeText;

    private CampoNativeTheme(boolean dark) {
        this.isDark = dark;
        this.name = dark ? "dark" : "light";
        if (dark) {
            this.statusBar = Color.rgb(12, 26, 20);
            this.navBar = Color.rgb(12, 23, 19);
            this.canvas = Color.rgb(12, 23, 19);
            this.surface = Color.rgb(20, 36, 30);
            this.surfaceSoft = Color.rgb(28, 49, 41);
            this.border = Color.rgb(45, 72, 60);
            this.text = Color.rgb(237, 245, 238);
            this.textSecondary = Color.rgb(191, 210, 198);
            this.textMuted = Color.rgb(148, 173, 159);
            this.headerBg = Color.rgb(17, 41, 32);
            this.headerText = Color.rgb(245, 250, 246);
            this.headerMuted = Color.rgb(184, 212, 196);
            this.headerButtonBg = Color.rgb(26, 59, 46);
            this.headerButtonBorder = Color.rgb(66, 108, 88);
            this.primary = Color.rgb(46, 128, 97);
            this.primaryText = Color.WHITE;
            this.accent = Color.rgb(207, 232, 102);
            this.onAccent = Color.rgb(22, 46, 34);
            this.danger = Color.rgb(248, 113, 113);
            this.dangerSoft = Color.rgb(62, 28, 28);
            this.dangerBorder = Color.rgb(112, 48, 48);
            this.pdfBadgeBg = Color.rgb(153, 27, 27);
            this.pdfBadgeText = Color.rgb(254, 242, 242);
        } else {
            this.statusBar = Color.rgb(19, 52, 39);
            this.navBar = Color.rgb(244, 247, 244);
            this.canvas = Color.rgb(244, 247, 244);
            this.surface = Color.WHITE;
            this.surfaceSoft = Color.rgb(237, 244, 239);
            this.border = Color.rgb(213, 224, 216);
            this.text = Color.rgb(19, 37, 29);
            this.textSecondary = Color.rgb(58, 82, 71);
            this.textMuted = Color.rgb(92, 114, 102);
            this.headerBg = Color.rgb(23, 61, 50);
            this.headerText = Color.WHITE;
            this.headerMuted = Color.rgb(214, 232, 221);
            this.headerButtonBg = Color.rgb(33, 81, 65);
            this.headerButtonBorder = Color.rgb(86, 130, 110);
            this.primary = Color.rgb(23, 61, 50);
            this.primaryText = Color.WHITE;
            this.accent = Color.rgb(207, 232, 102);
            this.onAccent = Color.rgb(23, 53, 42);
            this.danger = Color.rgb(180, 35, 24);
            this.dangerSoft = Color.rgb(254, 242, 242);
            this.dangerBorder = Color.rgb(243, 200, 198);
            this.pdfBadgeBg = Color.rgb(254, 226, 226);
            this.pdfBadgeText = Color.rgb(153, 27, 27);
        }
    }

    public static void savePreference(Context context, String theme) {
        if (context == null || theme == null) return;
        String normalized = theme.trim().toLowerCase();
        SharedPreferences prefs = context.getSharedPreferences(PREFS, Context.MODE_PRIVATE);
        if ("dark".equals(normalized) || "light".equals(normalized)) {
            prefs.edit().putString(KEY_THEME, normalized).apply();
        } else if ("system".equals(normalized)) {
            prefs.edit().remove(KEY_THEME).apply();
        }
    }

    public static CampoNativeTheme resolve(Context context, Intent intent) {
        if (intent != null) {
            String fromIntent = intent.getStringExtra(EXTRA_THEME);
            if ("dark".equalsIgnoreCase(fromIntent)) return new CampoNativeTheme(true);
            if ("light".equalsIgnoreCase(fromIntent)) return new CampoNativeTheme(false);
        }

        if (context != null) {
            String saved = context.getSharedPreferences(PREFS, Context.MODE_PRIVATE).getString(KEY_THEME, "");
            if ("dark".equalsIgnoreCase(saved)) return new CampoNativeTheme(true);
            if ("light".equalsIgnoreCase(saved)) return new CampoNativeTheme(false);

            int nightMode = context.getResources().getConfiguration().uiMode & Configuration.UI_MODE_NIGHT_MASK;
            if (nightMode == Configuration.UI_MODE_NIGHT_YES) return new CampoNativeTheme(true);
        }

        return new CampoNativeTheme(false);
    }

    public void applySystemBars(Activity activity) {
        Window window = activity.getWindow();
        WindowCompat.setDecorFitsSystemWindows(window, false);
        window.setStatusBarColor(statusBar);
        window.setNavigationBarColor(navBar);
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
            window.setNavigationBarContrastEnforced(false);
        }
        WindowInsetsControllerCompat controller = new WindowInsetsControllerCompat(window, window.getDecorView());
        controller.setAppearanceLightStatusBars(false);
        controller.setAppearanceLightNavigationBars(!isDark);
    }
}
