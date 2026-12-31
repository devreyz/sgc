package br.rzin.sgc;

import android.content.ActivityNotFoundException;
import android.content.ContentValues;
import android.content.Intent;
import android.os.Build;
import android.provider.MediaStore;
import android.util.Base64;

import androidx.core.content.FileProvider;

import com.getcapacitor.JSObject;
import com.getcapacitor.Plugin;
import com.getcapacitor.PluginCall;
import com.getcapacitor.PluginMethod;
import com.getcapacitor.annotation.CapacitorPlugin;

import java.io.File;
import java.io.FileOutputStream;
import java.io.IOException;
import java.io.OutputStream;

@CapacitorPlugin(name = "NativeDocument")
public class NativeDocumentPlugin extends Plugin {
    private static final int MAX_DOCUMENT_BYTES = 35 * 1024 * 1024;

    @PluginMethod
    public void setThemePreference(PluginCall call) {
        String theme = call.getString("theme", "system");
        CampoNativeTheme.savePreference(getContext(), theme);
        call.resolve();
    }

    @PluginMethod
    public void openPdf(PluginCall call) {
        byte[] bytes = decode(call);
        if (bytes == null) return;

        try {
            File directory = new File(getContext().getCacheDir(), "pdf-documents");
            if (!directory.exists() && !directory.mkdirs()) throw new IOException("Não foi possível criar o cache.");
            File pdf = new File(directory, safeFileName(call.getString("fileName", "documento-sgc.pdf")));
            try (FileOutputStream output = new FileOutputStream(pdf, false)) { output.write(bytes); }

            String theme = call.getString("theme", "");
            if (theme != null && !theme.isBlank()) {
                CampoNativeTheme.savePreference(getContext(), theme);
            }

            Intent intent = new Intent(getContext(), PdfViewerActivity.class);
            intent.putExtra(PdfViewerActivity.EXTRA_FILE_PATH, pdf.getAbsolutePath());
            intent.putExtra(PdfViewerActivity.EXTRA_TITLE, call.getString("title", "Documento Sinorb"));
            intent.putExtra(PdfViewerActivity.EXTRA_RELATIVE_PATH, safeRelativePath(call.getString("relativePath", "Documentos")));
            intent.putExtra(PdfViewerActivity.EXTRA_ORIGIN, call.getString("origin", ""));
            if (theme != null && !theme.isBlank()) {
                intent.putExtra(CampoNativeTheme.EXTRA_THEME, theme);
            }
            intent.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK);
            getContext().startActivity(intent);
            call.resolve();
        } catch (IOException exception) {
            call.reject("Não foi possível preparar o PDF para visualização.", "PDF_CACHE_FAILED");
        } catch (RuntimeException exception) {
            call.reject("Não foi possível abrir este PDF no aplicativo.", "PDF_OPEN_FAILED");
        }
    }

    @PluginMethod
    public void downloadPdf(PluginCall call) {
        byte[] bytes = decode(call);
        if (bytes == null) return;
        String fileName = call.getString("fileName", "documento-sgc.pdf");
        String relativePath = call.getString("relativePath", "Documentos");
        String title = call.getString("title", "Documento Sinorb");

        try {
            DownloadedFilesStore.SavedFile saved = DownloadedFilesStore.savePdf(
                getContext(),
                bytes,
                fileName,
                relativePath,
                title
            );
            DownloadNotificationHelper.showDownloadComplete(getContext(), saved);
            JSObject result = new JSObject();
            result.put("saved", true);
            result.put("uri", saved.uri().toString());
            result.put("fileName", saved.fileName());
            result.put("relativePath", saved.relativePath());
            call.resolve(result);
        } catch (IOException | SecurityException exception) {
            call.reject("Não foi possível salvar o PDF em Downloads.", "PDF_DOWNLOAD_FAILED");
        }
    }

    @PluginMethod
    public void openFileManager(PluginCall call) {
        String theme = call.getString("theme", "");
        if (theme != null && !theme.isBlank()) {
            CampoNativeTheme.savePreference(getContext(), theme);
        }
        Intent intent = new Intent(getContext(), DownloadedFilesActivity.class);
        if (theme != null && !theme.isBlank()) {
            intent.putExtra(CampoNativeTheme.EXTRA_THEME, theme);
        }
        intent.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK);
        getContext().startActivity(intent);
        call.resolve();
    }

    @PluginMethod
    public void listDownloadedFiles(PluginCall call) {
        com.getcapacitor.JSArray list = new com.getcapacitor.JSArray();
        for (DownloadedFilesStore.DownloadedItem item : DownloadedFilesStore.listAll(getContext())) {
            JSObject row = new JSObject();
            row.put("fileName", item.fileName());
            row.put("displayName", item.displayName());
            row.put("relativeFolder", item.relativeFolder());
            row.put("category", DownloadedFilesStore.categoryLabel(item.category()));
            row.put("mimeType", item.mimeType());
            row.put("sizeBytes", item.sizeBytes());
            row.put("dateModifiedSec", item.dateModifiedSec());
            list.put(row);
        }
        JSObject result = new JSObject();
        result.put("files", list);
        call.resolve(result);
    }

    @PluginMethod
    public void saveAndOpenFile(PluginCall call) {
        byte[] bytes = decode(call);
        if (bytes == null) return;
        String fileName = call.getString("fileName", "exportacao-sgc.csv");
        String mimeType = call.getString("mimeType", "");
        String relativePath = call.getString("relativePath", "Exportacoes");
        String title = call.getString("title", "");
        boolean shouldOpen = Boolean.TRUE.equals(call.getBoolean("open", true));
        boolean shouldShare = Boolean.TRUE.equals(call.getBoolean("share", false));

        try {
            DownloadedFilesStore.SavedFile saved = DownloadedFilesStore.saveFile(
                getContext(),
                bytes,
                fileName,
                mimeType,
                relativePath,
                title
            );
            DownloadNotificationHelper.showDownloadComplete(getContext(), saved);

            boolean opened = false;
            if (shouldShare) {
                Intent share = new Intent(Intent.ACTION_SEND);
                share.setType(saved.mimeType());
                share.putExtra(Intent.EXTRA_STREAM, saved.uri());
                share.addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION);
                getContext().startActivity(Intent.createChooser(share, "Compartilhar arquivo").addFlags(Intent.FLAG_ACTIVITY_NEW_TASK));
                opened = true;
            } else if (shouldOpen) {
                opened = openSavedFile(saved);
            }

            JSObject result = new JSObject();
            result.put("saved", true);
            result.put("opened", opened);
            result.put("uri", saved.uri().toString());
            result.put("fileName", saved.fileName());
            result.put("relativePath", saved.relativePath());
            result.put("mimeType", saved.mimeType());
            call.resolve(result);
        } catch (IOException | SecurityException exception) {
            call.reject("Não foi possível salvar o arquivo em Downloads.", "FILE_SAVE_FAILED");
        }
    }

    @PluginMethod
    public void shareFile(PluginCall call) {
        byte[] bytes = decode(call);
        if (bytes == null) return;

        try {
            String rawName = call.getString("fileName", "exportacao-sgc.csv");
            String mime = DownloadedFilesStore.normalizeMime(call.getString("mimeType", ""), rawName);
            String safeName = DownloadedFilesStore.safeFileNameKeepingExtension(rawName);
            File directory = new File(getContext().getCacheDir(), "shared-exports");
            if (!directory.exists() && !directory.mkdirs()) throw new IOException("Não foi possível criar o cache.");
            File file = new File(directory, safeName);
            try (FileOutputStream output = new FileOutputStream(file, false)) { output.write(bytes); }

            android.net.Uri uri = FileProvider.getUriForFile(getContext(), getContext().getPackageName() + ".fileprovider", file);
            Intent share = new Intent(Intent.ACTION_SEND);
            share.setType(mime);
            share.putExtra(Intent.EXTRA_STREAM, uri);
            share.addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION);
            getContext().startActivity(Intent.createChooser(share, "Compartilhar arquivo").addFlags(Intent.FLAG_ACTIVITY_NEW_TASK));
            call.resolve();
        } catch (IOException | SecurityException exception) {
            call.reject("Não foi possível compartilhar o arquivo.", "FILE_SHARE_FAILED");
        }
    }

    private boolean openSavedFile(DownloadedFilesStore.SavedFile saved) {
        if ("application/pdf".equalsIgnoreCase(saved.mimeType())) {
            Intent intent = new Intent(getContext(), PdfViewerActivity.class);
            intent.putExtra(PdfViewerActivity.EXTRA_CONTENT_URI, saved.uri().toString());
            intent.putExtra(PdfViewerActivity.EXTRA_FILE_NAME, saved.fileName());
            intent.putExtra(PdfViewerActivity.EXTRA_TITLE, saved.title());
            intent.putExtra(PdfViewerActivity.EXTRA_RELATIVE_PATH, saved.relativePath());
            intent.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK);
            getContext().startActivity(intent);
            return true;
        }

        try {
            Intent view = new Intent(Intent.ACTION_VIEW);
            view.setDataAndType(saved.uri(), saved.mimeType());
            view.addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION | Intent.FLAG_ACTIVITY_NEW_TASK);
            getContext().startActivity(view);
            return true;
        } catch (ActivityNotFoundException ignored) {
            String lower = saved.fileName().toLowerCase();
            if (lower.endsWith(".csv") || lower.endsWith(".xml") || lower.endsWith(".txt") || lower.endsWith(".json")) {
                try {
                    Intent viewText = new Intent(Intent.ACTION_VIEW);
                    viewText.setDataAndType(saved.uri(), "text/plain");
                    viewText.addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION | Intent.FLAG_ACTIVITY_NEW_TASK);
                    getContext().startActivity(viewText);
                    return true;
                } catch (ActivityNotFoundException ignoredAgain) {
                    // Fallback abaixo abre compartilhamento para o usuário enviar/abrir em outro app.
                }
            }
            try {
                Intent share = new Intent(Intent.ACTION_SEND);
                share.setType(saved.mimeType());
                share.putExtra(Intent.EXTRA_STREAM, saved.uri());
                share.addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION);
                getContext().startActivity(Intent.createChooser(share, "Abrir ou enviar arquivo").addFlags(Intent.FLAG_ACTIVITY_NEW_TASK));
                return true;
            } catch (RuntimeException ignoredShare) {
                return false;
            }
        }
    }

    @PluginMethod
    public void sharePdf(PluginCall call) {
        byte[] bytes = decode(call);
        if (bytes == null) return;

        try {
            File directory = new File(getContext().getCacheDir(), "pdf-documents");
            if (!directory.exists() && !directory.mkdirs()) throw new IOException("Não foi possível criar o cache.");
            File pdf = new File(directory, safeFileName(call.getString("fileName", "documento-sgc.pdf")));
            try (FileOutputStream output = new FileOutputStream(pdf, false)) { output.write(bytes); }

            android.net.Uri uri = FileProvider.getUriForFile(getContext(), getContext().getPackageName() + ".fileprovider", pdf);
            Intent share = new Intent(Intent.ACTION_SEND);
            share.setType("application/pdf");
            share.putExtra(Intent.EXTRA_STREAM, uri);
            share.addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION);
            getContext().startActivity(Intent.createChooser(share, "Compartilhar PDF").addFlags(Intent.FLAG_ACTIVITY_NEW_TASK));
            call.resolve();
        } catch (IOException | SecurityException exception) {
            call.reject("Não foi possível compartilhar o PDF.", "PDF_SHARE_FAILED");
        }
    }

    private byte[] decode(PluginCall call) {
        try {
            String value = call.getString("base64", "");
            int comma = value.indexOf(',');
            if (value.startsWith("data:") && comma >= 0) value = value.substring(comma + 1);
            byte[] bytes = Base64.decode(value, Base64.DEFAULT);
            if (bytes.length == 0 || bytes.length > MAX_DOCUMENT_BYTES) {
                call.reject("O arquivo está vazio ou excede o limite de 35 MB.", "INVALID_FILE_SIZE"); return null;
            }
            return bytes;
        } catch (IllegalArgumentException exception) {
            call.reject("O arquivo gerado é inválido.", "INVALID_FILE_DATA"); return null;
        }
    }

    private String safeFileName(String value) {
        String name = value.replaceAll("[^A-Za-z0-9._-]", "-");
        if (name.isBlank()) name = "documento-sgc.pdf";
        return name.toLowerCase().endsWith(".pdf") ? name : name + ".pdf";
    }

    private String safeRelativePath(String value) {
        String[] segments = value.replace('\\', '/').split("/");
        StringBuilder safe = new StringBuilder();
        for (String segment : segments) {
            String cleaned = segment.replaceAll("[^A-Za-z0-9._-]", "-").replaceAll("-+", "-");
            if (cleaned.isBlank() || cleaned.equals(".") || cleaned.equals("..")) continue;
            if (safe.length() > 0) safe.append('/');
            safe.append(cleaned);
        }
        return safe.length() == 0 ? "Documentos" : safe.toString();
    }
}
