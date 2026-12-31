package br.rzin.sgc;

import android.app.Activity;
import android.app.AlertDialog;
import android.content.Intent;
import android.graphics.Typeface;
import android.graphics.drawable.GradientDrawable;
import android.os.Bundle;
import android.text.Editable;
import android.text.TextWatcher;
import android.view.Gravity;
import android.view.View;
import android.view.ViewGroup;
import android.widget.EditText;
import android.widget.HorizontalScrollView;
import android.widget.LinearLayout;
import android.widget.ProgressBar;
import android.widget.ScrollView;
import android.widget.TextView;
import android.widget.Toast;

import androidx.core.graphics.Insets;
import androidx.core.view.ViewCompat;
import androidx.core.view.WindowInsetsCompat;

import java.text.SimpleDateFormat;
import java.util.ArrayList;
import java.util.Date;
import java.util.LinkedHashMap;
import java.util.List;
import java.util.Locale;
import java.util.Map;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;

public class DownloadedFilesActivity extends Activity {
    private CampoNativeTheme theme;

    private final ExecutorService executor = Executors.newSingleThreadExecutor();
    private final SimpleDateFormat dateFormat = new SimpleDateFormat("dd/MM/yyyy HH:mm", new Locale("pt", "BR"));

    private List<DownloadedFilesStore.DownloadedItem> allItems = new ArrayList<>();
    private String selectedCategory = "ALL";
    private String searchQuery = "";

    private TextView summaryLabel;
    private LinearLayout chipsContainer;
    private LinearLayout listContainer;
    private ProgressBar loadingBar;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        theme = CampoNativeTheme.resolve(this, getIntent());
        theme.applySystemBars(this);

        LinearLayout root = new LinearLayout(this);
        root.setOrientation(LinearLayout.VERTICAL);
        root.setBackgroundColor(theme.canvas);

        // Header Sinorb Campo
        LinearLayout header = new LinearLayout(this);
        header.setOrientation(LinearLayout.VERTICAL);
        header.setBackgroundColor(theme.headerBg);
        header.setPadding(dp(18), dp(14), dp(18), dp(14));
        header.setElevation(dp(3));

        LinearLayout topRow = new LinearLayout(this);
        topRow.setOrientation(LinearLayout.HORIZONTAL);
        topRow.setGravity(Gravity.CENTER_VERTICAL);

        LinearLayout titles = new LinearLayout(this);
        titles.setOrientation(LinearLayout.VERTICAL);

        TextView heading = new TextView(this);
        heading.setText("Meus arquivos Sinorb");
        heading.setTextSize(18.5f);
        heading.setTypeface(null, Typeface.BOLD);
        heading.setTextColor(theme.headerText);
        titles.addView(heading);

        summaryLabel = new TextView(this);
        summaryLabel.setText("Carregando arquivos salvos…");
        summaryLabel.setTextSize(12.5f);
        summaryLabel.setTextColor(theme.headerMuted);
        summaryLabel.setPadding(0, dp(2), 0, 0);
        titles.addView(summaryLabel);

        topRow.addView(titles, new LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1));

        TextView refreshBtn = headerButton("Atualizar", false);
        refreshBtn.setOnClickListener(v -> reloadFiles());
        LinearLayout.LayoutParams refreshParams = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.WRAP_CONTENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        refreshParams.setMarginEnd(dp(8));
        topRow.addView(refreshBtn, refreshParams);

        TextView closeBtn = headerButton("Fechar", true);
        closeBtn.setOnClickListener(v -> finish());
        topRow.addView(closeBtn);

        header.addView(topRow);

        // Campo de busca
        EditText searchInput = new EditText(this);
        searchInput.setHint("Buscar por nome ou pasta…");
        searchInput.setHintTextColor(theme.headerMuted);
        searchInput.setTextColor(theme.headerText);
        searchInput.setTextSize(14);
        searchInput.setSingleLine(true);
        searchInput.setPadding(dp(14), dp(10), dp(14), dp(10));
        GradientDrawable searchBg = new GradientDrawable();
        searchBg.setColor(theme.headerButtonBg);
        searchBg.setCornerRadius(dp(12));
        searchBg.setStroke(dp(1), theme.headerButtonBorder);
        searchInput.setBackground(searchBg);
        LinearLayout.LayoutParams searchParams = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        searchParams.topMargin = dp(12);
        header.addView(searchInput, searchParams);
        searchInput.addTextChangedListener(new TextWatcher() {
            @Override public void beforeTextChanged(CharSequence s, int start, int count, int after) {}
            @Override public void onTextChanged(CharSequence s, int start, int before, int count) {
                searchQuery = s == null ? "" : s.toString().trim().toLowerCase(Locale.ROOT);
                renderList();
            }
            @Override public void afterTextChanged(Editable s) {}
        });

        root.addView(header);

        // Chips de categoria
        HorizontalScrollView chipScroll = new HorizontalScrollView(this);
        chipScroll.setHorizontalScrollBarEnabled(false);
        chipScroll.setBackgroundColor(theme.surface);
        chipsContainer = new LinearLayout(this);
        chipsContainer.setOrientation(LinearLayout.HORIZONTAL);
        chipsContainer.setPadding(dp(14), dp(10), dp(14), dp(10));
        chipScroll.addView(chipsContainer);
        root.addView(chipScroll);

        View divider = new View(this);
        divider.setBackgroundColor(theme.border);
        root.addView(divider, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, dp(1)));

        loadingBar = new ProgressBar(this);
        LinearLayout.LayoutParams loadingParams = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.WRAP_CONTENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        loadingParams.gravity = Gravity.CENTER_HORIZONTAL;
        loadingParams.topMargin = dp(24);
        root.addView(loadingBar, loadingParams);

        ScrollView scroll = new ScrollView(this);
        listContainer = new LinearLayout(this);
        listContainer.setOrientation(LinearLayout.VERTICAL);
        listContainer.setPadding(dp(14), dp(12), dp(14), dp(28));
        scroll.addView(listContainer);
        root.addView(scroll, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, 0, 1));

        setContentView(root);

        ViewCompat.setOnApplyWindowInsetsListener(root, (view, insets) -> {
            Insets bars = insets.getInsets(WindowInsetsCompat.Type.systemBars());
            header.setPadding(dp(18), bars.top + dp(12), dp(18), dp(14));
            view.setPadding(0, 0, 0, bars.bottom);
            return insets;
        });
        ViewCompat.requestApplyInsets(root);

        reloadFiles();
    }

    private TextView headerButton(String label, boolean accent) {
        TextView btn = new TextView(this);
        btn.setText(label);
        btn.setTextSize(12.5f);
        btn.setTypeface(null, Typeface.BOLD);
        btn.setTextColor(accent ? theme.onAccent : theme.headerText);
        btn.setPadding(dp(12), dp(8), dp(12), dp(8));
        GradientDrawable bg = new GradientDrawable();
        bg.setCornerRadius(dp(10));
        bg.setColor(accent ? theme.accent : theme.headerButtonBg);
        bg.setStroke(dp(1), accent ? theme.accent : theme.headerButtonBorder);
        btn.setBackground(bg);
        btn.setClickable(true);
        btn.setFocusable(true);
        return btn;
    }

    private void reloadFiles() {
        loadingBar.setVisibility(View.VISIBLE);
        executor.execute(() -> {
            List<DownloadedFilesStore.DownloadedItem> items = DownloadedFilesStore.listAll(this);
            runOnUiThread(() -> {
                if (isFinishing() || isDestroyed()) return;
                allItems = items;
                loadingBar.setVisibility(View.GONE);
                renderChips();
                renderList();
            });
        });
    }

    private void renderChips() {
        chipsContainer.removeAllViews();
        Map<String, Integer> counts = new LinkedHashMap<>();
        counts.put("ALL", allItems.size());
        long totalBytes = 0;
        for (DownloadedFilesStore.DownloadedItem item : allItems) {
            totalBytes += item.sizeBytes();
            counts.put(item.category(), counts.getOrDefault(item.category(), 0) + 1);
        }

        summaryLabel.setText(allItems.size() + (allItems.size() == 1 ? " arquivo · " : " arquivos · ")
            + DownloadedFilesStore.formatSize(totalBytes) + " · pasta Download/SGC");

        if (!counts.containsKey(selectedCategory)) {
            selectedCategory = "ALL";
        }

        for (Map.Entry<String, Integer> entry : counts.entrySet()) {
            String key = entry.getKey();
            boolean active = key.equals(selectedCategory);
            String label = "ALL".equals(key)
                ? "Todos (" + entry.getValue() + ")"
                : DownloadedFilesStore.categoryLabel(key) + " (" + entry.getValue() + ")";

            TextView chip = new TextView(this);
            chip.setText(label);
            chip.setTextSize(12.5f);
            chip.setTypeface(null, Typeface.BOLD);
            chip.setTextColor(active ? theme.primaryText : theme.textSecondary);
            chip.setPadding(dp(13), dp(7), dp(13), dp(7));
            GradientDrawable bg = new GradientDrawable();
            bg.setCornerRadius(dp(999));
            bg.setColor(active ? theme.primary : theme.surfaceSoft);
            bg.setStroke(dp(1), active ? theme.primary : theme.border);
            chip.setBackground(bg);
            chip.setClickable(true);
            chip.setFocusable(true);
            chip.setOnClickListener(v -> {
                selectedCategory = key;
                renderChips();
                renderList();
            });
            LinearLayout.LayoutParams params = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.WRAP_CONTENT, ViewGroup.LayoutParams.WRAP_CONTENT);
            params.setMarginEnd(dp(8));
            chipsContainer.addView(chip, params);
        }
    }

    private void renderList() {
        listContainer.removeAllViews();
        Map<String, List<DownloadedFilesStore.DownloadedItem>> byFolder = new LinkedHashMap<>();
        for (DownloadedFilesStore.DownloadedItem item : allItems) {
            if (!"ALL".equals(selectedCategory) && !selectedCategory.equals(item.category())) continue;
            if (!searchQuery.isEmpty()) {
                String haystack = (item.displayName() + " " + item.fileName() + " " + item.relativeFolder()).toLowerCase(Locale.ROOT);
                if (!haystack.contains(searchQuery)) continue;
            }
            byFolder.computeIfAbsent(item.relativeFolder(), k -> new ArrayList<>()).add(item);
        }

        if (byFolder.isEmpty()) {
            LinearLayout empty = new LinearLayout(this);
            empty.setOrientation(LinearLayout.VERTICAL);
            empty.setGravity(Gravity.CENTER);
            empty.setPadding(dp(24), dp(40), dp(24), dp(40));
            GradientDrawable bg = new GradientDrawable();
            bg.setColor(theme.surface);
            bg.setCornerRadius(dp(18));
            bg.setStroke(dp(1), theme.border);
            empty.setBackground(bg);

            TextView title = new TextView(this);
            title.setText(allItems.isEmpty() ? "Nenhum arquivo baixado ainda" : "Nenhum arquivo encontrado");
            title.setTextSize(16);
            title.setTypeface(null, Typeface.BOLD);
            title.setTextColor(theme.text);
            empty.addView(title);

            TextView desc = new TextView(this);
            desc.setText(allItems.isEmpty()
                ? "Quando você baixar relatórios, comprovantes ou PDFs no Sinorb, eles aparecerão aqui organizados por pasta."
                : "Tente limpar a busca ou selecionar outra categoria.");
            desc.setTextSize(13.5f);
            desc.setTextColor(theme.textMuted);
            desc.setGravity(Gravity.CENTER);
            desc.setPadding(0, dp(6), 0, 0);
            empty.addView(desc);

            listContainer.addView(empty);
            return;
        }

        for (Map.Entry<String, List<DownloadedFilesStore.DownloadedItem>> group : byFolder.entrySet()) {
            TextView folderHeader = new TextView(this);
            folderHeader.setText(DownloadedFilesStore.formatFolderLabel(group.getKey()));
            folderHeader.setTextSize(12.5f);
            folderHeader.setTypeface(null, Typeface.BOLD);
            folderHeader.setTextColor(theme.textMuted);
            folderHeader.setPadding(dp(4), dp(14), dp(4), dp(7));
            listContainer.addView(folderHeader);

            for (DownloadedFilesStore.DownloadedItem item : group.getValue()) {
                listContainer.addView(buildFileCard(item));
            }
        }
    }

    private View buildFileCard(DownloadedFilesStore.DownloadedItem item) {
        LinearLayout card = new LinearLayout(this);
        card.setOrientation(LinearLayout.VERTICAL);
        card.setPadding(dp(14), dp(13), dp(14), dp(13));
        GradientDrawable bg = new GradientDrawable();
        bg.setColor(theme.surface);
        bg.setCornerRadius(dp(16));
        bg.setStroke(dp(1), theme.border);
        card.setBackground(bg);

        LinearLayout.LayoutParams cardParams = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        cardParams.bottomMargin = dp(10);
        card.setLayoutParams(cardParams);

        LinearLayout top = new LinearLayout(this);
        top.setOrientation(LinearLayout.HORIZONTAL);
        top.setGravity(Gravity.CENTER_VERTICAL);

        TextView badge = new TextView(this);
        String mimeLower = item.mimeType() == null ? "" : item.mimeType().toLowerCase(Locale.ROOT);
        String nameLower = item.fileName() == null ? "" : item.fileName().toLowerCase(Locale.ROOT);
        boolean isPdf = "application/pdf".equalsIgnoreCase(mimeLower) || nameLower.endsWith(".pdf");
        String badgeLabel = isPdf ? "PDF"
            : (nameLower.endsWith(".csv") || mimeLower.contains("csv")) ? "CSV"
            : (nameLower.endsWith(".xlsx") || nameLower.endsWith(".xls") || mimeLower.contains("spreadsheet") || mimeLower.contains("excel")) ? "XLS"
            : (nameLower.endsWith(".xml") || mimeLower.contains("xml")) ? "XML"
            : mimeLower.startsWith("image/") ? "IMG"
            : "ARQ";
        badge.setText(badgeLabel);
        badge.setTextSize(11);
        badge.setTypeface(null, Typeface.BOLD);
        badge.setTextColor(isPdf ? theme.pdfBadgeText : theme.primaryText);
        badge.setGravity(Gravity.CENTER);
        GradientDrawable badgeBg = new GradientDrawable();
        badgeBg.setCornerRadius(dp(10));
        badgeBg.setColor(isPdf ? theme.pdfBadgeBg : theme.primary);
        badge.setBackground(badgeBg);
        badge.setMinWidth(dp(44));
        badge.setPadding(dp(8), dp(11), dp(8), dp(11));
        LinearLayout.LayoutParams badgeParams = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.WRAP_CONTENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        badgeParams.setMarginEnd(dp(12));
        top.addView(badge, badgeParams);

        LinearLayout meta = new LinearLayout(this);
        meta.setOrientation(LinearLayout.VERTICAL);

        TextView nameView = new TextView(this);
        nameView.setText(item.displayName());
        nameView.setTextSize(14.5f);
        nameView.setTypeface(null, Typeface.BOLD);
        nameView.setTextColor(theme.text);
        meta.addView(nameView);

        String dateText = item.dateModifiedSec() > 0 ? dateFormat.format(new Date(item.dateModifiedSec() * 1000L)) : "";
        TextView details = new TextView(this);
        details.setText(DownloadedFilesStore.formatSize(item.sizeBytes()) + (dateText.isEmpty() ? "" : " · " + dateText));
        details.setTextSize(12);
        details.setTextColor(theme.textMuted);
        details.setPadding(0, dp(2), 0, 0);
        meta.addView(details);

        top.addView(meta, new LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1));
        card.addView(top);

        LinearLayout actions = new LinearLayout(this);
        actions.setOrientation(LinearLayout.HORIZONTAL);
        actions.setPadding(0, dp(11), 0, 0);

        TextView openBtn = cardAction("Abrir", true, false);
        openBtn.setOnClickListener(v -> openItem(item));
        LinearLayout.LayoutParams p1 = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.WRAP_CONTENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        p1.setMarginEnd(dp(8));
        actions.addView(openBtn, p1);

        TextView shareBtn = cardAction("Compartilhar", false, false);
        shareBtn.setOnClickListener(v -> shareItem(item));
        LinearLayout.LayoutParams p2 = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.WRAP_CONTENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        p2.setMarginEnd(dp(8));
        actions.addView(shareBtn, p2);

        TextView deleteBtn = cardAction("Excluir", false, true);
        deleteBtn.setOnClickListener(v -> confirmDelete(item));
        actions.addView(deleteBtn);

        card.addView(actions);
        card.setOnClickListener(v -> openItem(item));

        return card;
    }

    private TextView cardAction(String label, boolean primary, boolean danger) {
        TextView btn = new TextView(this);
        btn.setText(label);
        btn.setTextSize(12);
        btn.setTypeface(null, Typeface.BOLD);
        btn.setTextColor(primary ? theme.primaryText : (danger ? theme.danger : theme.textSecondary));
        btn.setPadding(dp(13), dp(8), dp(13), dp(8));
        GradientDrawable bg = new GradientDrawable();
        bg.setCornerRadius(dp(10));
        bg.setColor(primary ? theme.primary : (danger ? theme.dangerSoft : theme.surfaceSoft));
        bg.setStroke(dp(1), primary ? theme.primary : (danger ? theme.dangerBorder : theme.border));
        btn.setBackground(bg);
        btn.setClickable(true);
        btn.setFocusable(true);
        return btn;
    }

    private void openItem(DownloadedFilesStore.DownloadedItem item) {
        if ("application/pdf".equalsIgnoreCase(item.mimeType())) {
            Intent intent = new Intent(this, PdfViewerActivity.class);
            intent.putExtra(PdfViewerActivity.EXTRA_CONTENT_URI, item.uri().toString());
            intent.putExtra(PdfViewerActivity.EXTRA_FILE_NAME, item.fileName());
            intent.putExtra(PdfViewerActivity.EXTRA_TITLE, item.displayName());
            intent.putExtra(PdfViewerActivity.EXTRA_RELATIVE_PATH, item.relativeFolder());
            intent.putExtra(CampoNativeTheme.EXTRA_THEME, theme.name);
            startActivity(intent);
            return;
        }
        try {
            Intent view = new Intent(Intent.ACTION_VIEW);
            view.setDataAndType(item.uri(), item.mimeType());
            view.addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION);
            startActivity(view);
        } catch (Exception ignored) {
            String lower = item.fileName() == null ? "" : item.fileName().toLowerCase(Locale.ROOT);
            if (lower.endsWith(".csv") || lower.endsWith(".xml") || lower.endsWith(".txt") || lower.endsWith(".json")) {
                try {
                    Intent viewText = new Intent(Intent.ACTION_VIEW);
                    viewText.setDataAndType(item.uri(), "text/plain");
                    viewText.addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION);
                    startActivity(viewText);
                    return;
                } catch (Exception ignoredAgain) {
                    // Fallback para compartilhamento abaixo.
                }
            }
            Toast.makeText(this, "Nenhum editor encontrado; escolha um app para abrir ou enviar.", Toast.LENGTH_SHORT).show();
            shareItem(item);
        }
    }

    private void shareItem(DownloadedFilesStore.DownloadedItem item) {
        try {
            Intent share = new Intent(Intent.ACTION_SEND);
            share.setType(item.mimeType());
            share.putExtra(Intent.EXTRA_STREAM, item.uri());
            share.addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION);
            startActivity(Intent.createChooser(share, "Compartilhar arquivo"));
        } catch (Exception ignored) {
            Toast.makeText(this, "Não foi possível compartilhar este arquivo.", Toast.LENGTH_SHORT).show();
        }
    }

    private void confirmDelete(DownloadedFilesStore.DownloadedItem item) {
        new AlertDialog.Builder(this)
            .setTitle("Excluir arquivo?")
            .setMessage("Deseja remover \"" + item.fileName() + "\" do dispositivo?")
            .setNegativeButton("Cancelar", null)
            .setPositiveButton("Excluir", (dialog, which) -> executor.execute(() -> {
                boolean ok = DownloadedFilesStore.delete(this, item);
                runOnUiThread(() -> {
                    Toast.makeText(this, ok ? "Arquivo excluído." : "Não foi possível excluir o arquivo.", Toast.LENGTH_SHORT).show();
                    reloadFiles();
                });
            }))
            .show();
    }

    private int dp(int value) {
        return Math.round(value * getResources().getDisplayMetrics().density);
    }

    @Override
    protected void onDestroy() {
        executor.shutdownNow();
        super.onDestroy();
    }
}
