package br.rzin.sgc;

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
                call.reject("O PDF está vazio ou excede o limite de 35 MB.", "INVALID_PDF_SIZE"); return null;
            }
            return bytes;
        } catch (IllegalArgumentException exception) {
            call.reject("O PDF gerado é inválido.", "INVALID_PDF_DATA"); return null;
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
