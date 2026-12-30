package br.rzin.sgc;

import android.app.Activity;
import android.content.Intent;
import android.content.res.ColorStateList;
import android.graphics.Bitmap;
import android.graphics.Color;
import android.graphics.Typeface;
import android.graphics.drawable.GradientDrawable;
import android.graphics.pdf.PdfRenderer;
import android.os.Bundle;
import android.os.CancellationSignal;
import android.os.ParcelFileDescriptor;
import android.print.PrintAttributes;
import android.print.PrintDocumentAdapter;
import android.print.PrintDocumentInfo;
import android.print.PrintManager;
import android.text.TextUtils;
import android.view.Gravity;
import android.view.ViewGroup;
import android.widget.LinearLayout;
import android.widget.ProgressBar;
import android.widget.TextView;

import androidx.appcompat.widget.AppCompatImageView;
import androidx.core.content.FileProvider;
import androidx.core.graphics.Insets;
import androidx.core.view.ViewCompat;
import androidx.core.view.WindowInsetsCompat;

import java.io.File;
import java.io.FileInputStream;
import java.io.OutputStream;
import java.util.ArrayList;
import java.util.List;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;
import java.util.concurrent.atomic.AtomicInteger;

public class PdfViewerActivity extends Activity {
    static final String EXTRA_FILE_PATH = "file_path";
    static final String EXTRA_CONTENT_URI = "content_uri";
    static final String EXTRA_FILE_NAME = "file_name";
    static final String EXTRA_TITLE = "title";
    static final String EXTRA_RELATIVE_PATH = "relative_path";
    static final String EXTRA_ORIGIN = "origin";

    private CampoNativeTheme theme;
    private final ExecutorService executor = Executors.newSingleThreadExecutor();
    private LinearLayout pages;
    private ProgressBar progress;
    private int basePageWidth;
    private int baseContentWidth;
    private String pdfPath;
    private PdfScrollView viewport;
    private final AtomicInteger qualityGeneration = new AtomicInteger();
    private final android.os.Handler renderHandler = new android.os.Handler(android.os.Looper.getMainLooper());
    private float currentZoom = 1f;
    private final Runnable renderNearby = () -> renderVisibleQuality(currentZoom);

    @Override public void onCreate(Bundle state) {
        super.onCreate(state);
        theme = CampoNativeTheme.resolve(this, getIntent());
        theme.applySystemBars(this);

        LinearLayout root = new LinearLayout(this);
        root.setOrientation(LinearLayout.VERTICAL);
        root.setBackgroundColor(theme.canvas);

        // Cabeçalho Sinorb Campo — todos os botões visíveis sem rolagem horizontal
        LinearLayout header = new LinearLayout(this);
        header.setOrientation(LinearLayout.VERTICAL);
        header.setPadding(dp(16), dp(12), dp(16), dp(12));
        header.setBackgroundColor(theme.headerBg);
        header.setElevation(dp(3));

        // Linha 1: Título + Botão Fechar
        LinearLayout topRow = new LinearLayout(this);
        topRow.setOrientation(LinearLayout.HORIZONTAL);
        topRow.setGravity(Gravity.CENTER_VERTICAL);

        LinearLayout titleWrap = new LinearLayout(this);
        titleWrap.setOrientation(LinearLayout.VERTICAL);

        TextView title = new TextView(this);
        String rawTitle = getIntent().getStringExtra(EXTRA_TITLE);
        title.setText(rawTitle == null || rawTitle.isBlank() ? "Documento Sinorb" : rawTitle);
        title.setTextSize(17);
        title.setTypeface(null, Typeface.BOLD);
        title.setTextColor(theme.headerText);
        title.setMaxLines(2);
        title.setEllipsize(TextUtils.TruncateAt.END);
        titleWrap.addView(title);

        if ("google_drive".equals(getIntent().getStringExtra(EXTRA_ORIGIN))) {
            LinearLayout origin = new LinearLayout(this);
            origin.setGravity(Gravity.CENTER_VERTICAL);
            origin.setPadding(0, dp(4), 0, 0);
            AppCompatImageView driveIcon = new AppCompatImageView(this);
            driveIcon.setImageResource(R.drawable.ic_google_drive);
            driveIcon.setContentDescription("Google Drive");
            origin.addView(driveIcon, new LinearLayout.LayoutParams(dp(15), dp(15)));
            TextView originLabel = new TextView(this);
            originLabel.setText("Disponível no Google Drive");
            originLabel.setTextSize(11.5f);
            originLabel.setTextColor(theme.headerMuted);
            originLabel.setPadding(dp(6), 0, 0, 0);
            origin.addView(originLabel);
            titleWrap.addView(origin);
        }

        LinearLayout.LayoutParams titleWrapParams = new LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1);
        titleWrapParams.setMarginEnd(dp(10));
        topRow.addView(titleWrap, titleWrapParams);

        LinearLayout closeBtn = new LinearLayout(this);
        closeBtn.setGravity(Gravity.CENTER);
        closeBtn.setClickable(true);
        closeBtn.setFocusable(true);
        closeBtn.setContentDescription("Fechar visualizador");
        GradientDrawable closeBg = new GradientDrawable();
        closeBg.setCornerRadius(dp(11));
        closeBg.setColor(theme.accent);
        closeBtn.setBackground(closeBg);
        AppCompatImageView closeIcon = new AppCompatImageView(this);
        closeIcon.setImageResource(R.drawable.ic_pdf_close);
        closeIcon.setImageTintList(ColorStateList.valueOf(theme.onAccent));
        closeBtn.addView(closeIcon, new LinearLayout.LayoutParams(dp(18), dp(18)));
        closeBtn.setOnClickListener(v -> finish());
        topRow.addView(closeBtn, new LinearLayout.LayoutParams(dp(38), dp(38)));

        header.addView(topRow);

        // Linha 2: 4 ações iguais ocupando 100% da largura (sem scroll)
        LinearLayout actions = new LinearLayout(this);
        actions.setOrientation(LinearLayout.HORIZONTAL);
        actions.setGravity(Gravity.CENTER_VERTICAL);
        LinearLayout.LayoutParams actionsParams = new LinearLayout.LayoutParams(
            ViewGroup.LayoutParams.MATCH_PARENT,
            ViewGroup.LayoutParams.WRAP_CONTENT
        );
        actionsParams.topMargin = dp(10);

        LinearLayout download = actionButton("Baixar", R.drawable.ic_pdf_download, true);
        download.setOnClickListener(v -> saveCopy());
        actions.addView(download);

        LinearLayout share = actionButton("Enviar", R.drawable.ic_pdf_share, true);
        share.setOnClickListener(v -> sharePdf());
        actions.addView(share);

        LinearLayout print = actionButton("Imprimir", R.drawable.ic_pdf_print, true);
        print.setOnClickListener(v -> printPdf());
        actions.addView(print);

        LinearLayout files = actionButton("Arquivos", R.drawable.ic_pdf_download, false);
        files.setOnClickListener(v -> {
            Intent intent = new Intent(this, DownloadedFilesActivity.class);
            intent.putExtra(CampoNativeTheme.EXTRA_THEME, theme.name);
            startActivity(intent);
        });
        actions.addView(files);

        header.addView(actions, actionsParams);
        root.addView(header);

        progress = new ProgressBar(this);
        LinearLayout.LayoutParams loading = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.WRAP_CONTENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        loading.gravity = Gravity.CENTER;
        loading.topMargin = 36;
        root.addView(progress, loading);

        basePageWidth = Math.max(getResources().getDisplayMetrics().widthPixels - dp(24), dp(280));
        baseContentWidth = getResources().getDisplayMetrics().widthPixels;
        viewport = new PdfScrollView(this);
        pages = new LinearLayout(this);
        pages.setOrientation(LinearLayout.VERTICAL);
        pages.setGravity(Gravity.CENTER_HORIZONTAL);
        pages.setPadding(0, dp(10), 0, dp(32));
        viewport.addView(pages, new PdfScrollView.LayoutParams(baseContentWidth, ViewGroup.LayoutParams.WRAP_CONTENT));
        viewport.setOnScrollChangeListener((view, x, y, oldX, oldY) -> {
            renderHandler.removeCallbacks(renderNearby);
            renderHandler.postDelayed(renderNearby, 80);
        });
        viewport.setZoomListener(new PdfScrollView.ZoomListener() {
            @Override public void onZoomChanged(float zoom) { applyDocumentZoom(zoom); }
            @Override public void onGestureSettled(float zoom) { renderVisibleQuality(zoom); }
        });
        root.addView(viewport, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, 0, 1));
        setContentView(root);

        ViewCompat.setOnApplyWindowInsetsListener(root, (view, windowInsets) -> {
            Insets bars = windowInsets.getInsets(WindowInsetsCompat.Type.systemBars());
            header.setPadding(dp(16), bars.top + dp(10), dp(16), dp(12));
            view.setPadding(0, 0, 0, bars.bottom);
            return windowInsets;
        });
        ViewCompat.requestApplyInsets(root);

        pdfPath = getIntent().getStringExtra(EXTRA_FILE_PATH);
        String contentUriStr = getIntent().getStringExtra(EXTRA_CONTENT_URI);
        if ((pdfPath == null || pdfPath.isBlank()) && contentUriStr != null && !contentUriStr.isBlank()) {
            String fallbackName = getIntent().getStringExtra(EXTRA_FILE_NAME);
            executor.execute(() -> {
                try {
                    File materialized = DownloadedFilesStore.materializeToCache(
                        this,
                        android.net.Uri.parse(contentUriStr),
                        fallbackName == null ? "documento-sgc.pdf" : fallbackName
                    );
                    pdfPath = materialized.getAbsolutePath();
                    render(pdfPath);
                } catch (Exception error) {
                    runOnUiThread(() -> {
                        progress.setVisibility(android.view.View.GONE);
                        TextView err = new TextView(this);
                        err.setText("Não foi possível abrir este PDF.");
                        err.setTextColor(theme.danger);
                        err.setPadding(24, 36, 24, 24);
                        pages.addView(err);
                    });
                }
            });
        } else {
            render(pdfPath);
        }
    }

    private LinearLayout actionButton(String label, int icon, boolean withEndMargin) {
        LinearLayout button = new LinearLayout(this);
        button.setGravity(Gravity.CENTER);
        button.setOrientation(LinearLayout.VERTICAL);
        button.setClickable(true);
        button.setFocusable(true);
        button.setContentDescription(label);
        button.setPadding(dp(4), dp(8), dp(4), dp(8));

        GradientDrawable background = new GradientDrawable();
        background.setCornerRadius(dp(12));
        background.setColor(theme.headerButtonBg);
        background.setStroke(dp(1), theme.headerButtonBorder);
        button.setBackground(background);

        AppCompatImageView image = new AppCompatImageView(this);
        image.setImageResource(icon);
        image.setImageTintList(ColorStateList.valueOf(theme.headerText));
        button.addView(image, new LinearLayout.LayoutParams(dp(18), dp(18)));

        TextView text = new TextView(this);
        text.setText(label);
        text.setTextSize(11);
        text.setTypeface(null, Typeface.BOLD);
        text.setTextColor(theme.headerText);
        text.setSingleLine(true);
        text.setEllipsize(TextUtils.TruncateAt.END);
        text.setPadding(0, dp(4), 0, 0);
        button.addView(text, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.WRAP_CONTENT, ViewGroup.LayoutParams.WRAP_CONTENT));

        LinearLayout.LayoutParams params = new LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1f);
        if (withEndMargin) {
            params.setMarginEnd(dp(6));
        }
        button.setLayoutParams(params);
        return button;
    }

    private int dp(int value) { return Math.round(value * getResources().getDisplayMetrics().density); }

    private void applyDocumentZoom(float zoom) {
        currentZoom = zoom;
        int pageWidth = Math.round(basePageWidth * zoom);
        for (int index = 0; index < pages.getChildCount(); index++) {
            android.view.View child = pages.getChildAt(index);
            if (!(child instanceof AppCompatImageView) || !(child.getTag() instanceof PageSize size)) continue;
            child.setLayoutParams(new LinearLayout.LayoutParams(pageWidth, Math.round(size.height * zoom)));
        }
        ViewGroup.LayoutParams pageParams = pages.getLayoutParams();
        pageParams.width = Math.round(baseContentWidth * zoom);
        pages.setLayoutParams(pageParams);
        pages.requestLayout();
        viewport.requestLayout();
    }

    private void renderVisibleQuality(float zoom) {
        if (isDestroyed() || isFinishing() || pdfPath == null || pages.getChildCount() == 0) return;
        int targetWidth = Math.min(2800, Math.max(basePageWidth, Math.round(basePageWidth * zoom * 1.1f)));
        int top = viewport.getScrollY() - viewport.getHeight() / 2;
        int bottom = viewport.getScrollY() + viewport.getHeight() + viewport.getHeight() / 2;
        int generation = qualityGeneration.incrementAndGet();
        List<PageTarget> targets = new ArrayList<>();
        for (int index = 0; index < pages.getChildCount(); index++) {
            android.view.View child = pages.getChildAt(index);
            if (!(child instanceof AppCompatImageView view) || !(child.getTag() instanceof PageSize size)) continue;
            if (view.getBottom() < top - viewport.getHeight() || view.getTop() > bottom + viewport.getHeight()) {
                view.setImageDrawable(null);
                size.bitmap = null;
                size.qualityWidth = 0;
                continue;
            }
            if (view.getBottom() < top || view.getTop() > bottom || size.qualityWidth >= targetWidth * 0.9f) continue;
            targets.add(new PageTarget(view, size, targetWidth));
        }
        if (targets.isEmpty()) return;
        executor.execute(() -> rerenderTargets(targets, generation));
    }

    private void rerenderTargets(List<PageTarget> targets, int generation) {
        try (ParcelFileDescriptor descriptor = ParcelFileDescriptor.open(new File(pdfPath), ParcelFileDescriptor.MODE_READ_ONLY); PdfRenderer renderer = new PdfRenderer(descriptor)) {
            for (PageTarget target : targets) {
                if (generation != qualityGeneration.get() || target.size.pageIndex >= renderer.getPageCount()) return;
                Bitmap bitmap;
                try (PdfRenderer.Page page = renderer.openPage(target.size.pageIndex)) {
                    float ratio = (float) page.getHeight() / page.getWidth();
                    int width = Math.max(1, Math.min(target.width, (int) Math.sqrt(4_000_000 / ratio)));
                    int height = Math.max(1, Math.round(ratio * width));
                    bitmap = Bitmap.createBitmap(width, height, Bitmap.Config.ARGB_8888);
                    page.render(bitmap, null, null, PdfRenderer.Page.RENDER_MODE_FOR_DISPLAY);
                }
                runOnUiThread(() -> {
                    if (generation != qualityGeneration.get() || isFinishing() || isDestroyed()) { bitmap.recycle(); return; }
                    target.view.setImageBitmap(bitmap);
                    target.size.bitmap = bitmap;
                    target.size.qualityWidth = target.width;
                });
            }
        } catch (Exception ignored) {
            // Mantém o bitmap-base se uma atualização de qualidade falhar.
        }
    }

    private void render(String path) {
        executor.execute(() -> {
            try (ParcelFileDescriptor descriptor = ParcelFileDescriptor.open(new File(path), ParcelFileDescriptor.MODE_READ_ONLY); PdfRenderer renderer = new PdfRenderer(descriptor)) {
                List<PageSize> sizes = new ArrayList<>();
                for (int index = 0; index < renderer.getPageCount(); index++) {
                    if (Thread.currentThread().isInterrupted()) return;
                    try (PdfRenderer.Page page = renderer.openPage(index)) {
                        sizes.add(new PageSize(index, Math.round((float) page.getHeight() * basePageWidth / page.getWidth()), 0));
                    }
                }
                runOnUiThread(() -> {
                    if (isDestroyed() || isFinishing()) return;
                    for (PageSize size : sizes) addPage(size);
                    pages.post(renderNearby);
                });
            } catch (Exception exception) {
                runOnUiThread(() -> {
                    TextView error = new TextView(this);
                    error.setText("Não foi possível abrir este PDF.");
                    error.setTextColor(theme.danger);
                    error.setPadding(24, 36, 24, 24);
                    pages.addView(error);
                });
            } finally {
                runOnUiThread(() -> progress.setVisibility(android.view.View.GONE));
            }
        });
    }

    private void addPage(PageSize size) {
        int number = size.pageIndex + 1;
        TextView label = new TextView(this);
        label.setText("Página " + number);
        label.setTextSize(12);
        label.setTypeface(null, Typeface.BOLD);
        label.setPadding(dp(6), dp(14), dp(6), dp(7));
        label.setTextColor(theme.textMuted);
        pages.addView(label);

        AppCompatImageView view = new AppCompatImageView(this);
        view.setContentDescription("Página " + number);
        view.setScaleType(android.widget.ImageView.ScaleType.FIT_XY);
        view.setBackgroundColor(Color.WHITE);
        view.setElevation(dp(1));
        view.setTag(size);
        pages.addView(view, new LinearLayout.LayoutParams(basePageWidth, size.height));
    }

    private static final class PageSize {
        final int pageIndex;
        final int height;
        int qualityWidth;
        Bitmap bitmap;
        PageSize(int pageIndex, int height, int qualityWidth) { this.pageIndex = pageIndex; this.height = height; this.qualityWidth = qualityWidth; }
    }

    private record PageTarget(AppCompatImageView view, PageSize size, int width) {}
    private File pdfFile() { return new File(pdfPath); }

    private void sharePdf() {
        try {
            android.net.Uri uri = FileProvider.getUriForFile(this, getPackageName() + ".fileprovider", pdfFile());
            Intent share = new Intent(Intent.ACTION_SEND);
            share.setType("application/pdf");
            share.putExtra(Intent.EXTRA_STREAM, uri);
            share.addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION);
            startActivity(Intent.createChooser(share, "Compartilhar PDF"));
        } catch (Exception error) {
            android.widget.Toast.makeText(this, "Não foi possível compartilhar o PDF.", android.widget.Toast.LENGTH_LONG).show();
        }
    }

    private void printPdf() {
        PrintManager manager = (PrintManager) getSystemService(PRINT_SERVICE);
        if (manager == null) {
            android.widget.Toast.makeText(this, "Impressão não disponível.", android.widget.Toast.LENGTH_LONG).show();
            return;
        }
        manager.print(getIntent().getStringExtra(EXTRA_TITLE), new PrintDocumentAdapter() {
            @Override public void onLayout(PrintAttributes oldAttrs, PrintAttributes newAttrs, CancellationSignal signal, LayoutResultCallback callback, Bundle extras) {
                callback.onLayoutFinished(new PrintDocumentInfo.Builder(pdfFile().getName()).setContentType(PrintDocumentInfo.CONTENT_TYPE_DOCUMENT).setPageCount(PrintDocumentInfo.PAGE_COUNT_UNKNOWN).build(), true);
            }
            @Override public void onWrite(android.print.PageRange[] pages, ParcelFileDescriptor destination, CancellationSignal signal, WriteResultCallback callback) {
                try (FileInputStream input = new FileInputStream(pdfFile()); OutputStream output = new ParcelFileDescriptor.AutoCloseOutputStream(destination)) {
                    byte[] buffer = new byte[8192]; int count;
                    while ((count = input.read(buffer)) > 0 && !signal.isCanceled()) output.write(buffer, 0, count);
                    if (signal.isCanceled()) callback.onWriteCancelled();
                    else callback.onWriteFinished(new android.print.PageRange[]{android.print.PageRange.ALL_PAGES});
                } catch (Exception error) {
                    callback.onWriteFailed("Não foi possível preparar o PDF para impressão.");
                }
            }
        }, new PrintAttributes.Builder().build());
    }

    private void saveCopy() {
        String path = pdfPath;
        if (path == null || path.isBlank()) {
            android.widget.Toast.makeText(this, "O arquivo ainda está carregando.", android.widget.Toast.LENGTH_SHORT).show();
            return;
        }
        try {
            File file = new File(path);
            String relativePath = getIntent().getStringExtra(EXTRA_RELATIVE_PATH);
            String title = getIntent().getStringExtra(EXTRA_TITLE);
            DownloadedFilesStore.SavedFile saved = DownloadedFilesStore.savePdfFromFile(
                this,
                file,
                file.getName(),
                relativePath == null ? "Documentos" : relativePath,
                title
            );
            DownloadNotificationHelper.showDownloadComplete(this, saved);
            android.widget.Toast.makeText(this, "PDF salvo em SGC/" + saved.relativePath(), android.widget.Toast.LENGTH_LONG).show();
        } catch (Exception error) {
            android.widget.Toast.makeText(this, "Não foi possível salvar o PDF.", android.widget.Toast.LENGTH_LONG).show();
        }
    }

    @Override protected void onDestroy() {
        qualityGeneration.incrementAndGet();
        renderHandler.removeCallbacksAndMessages(null);
        executor.shutdownNow();
        for (int i = 0; pages != null && i < pages.getChildCount(); i++) {
            if (pages.getChildAt(i) instanceof AppCompatImageView image) {
                image.setImageDrawable(null);
                if (image.getTag() instanceof PageSize size) size.bitmap = null;
            }
        }
        super.onDestroy();
    }
}
