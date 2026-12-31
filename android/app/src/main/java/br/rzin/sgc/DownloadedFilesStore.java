package br.rzin.sgc;

import android.content.ContentUris;
import android.content.ContentValues;
import android.content.Context;
import android.database.Cursor;
import android.net.Uri;
import android.os.Build;
import android.os.Environment;
import android.provider.MediaStore;

import androidx.core.content.FileProvider;

import java.io.File;
import java.io.FileInputStream;
import java.io.FileOutputStream;
import java.io.IOException;
import java.io.InputStream;
import java.io.OutputStream;
import java.util.ArrayList;
import java.util.Comparator;
import java.util.List;
import java.util.Locale;

final class DownloadedFilesStore {
    static final String ROOT_FOLDER = "SGC";

    record SavedFile(
        Uri uri,
        String fileName,
        String title,
        String relativePath,
        String mimeType,
        long sizeBytes
    ) {}

    record DownloadedItem(
        long id,
        Uri uri,
        String filePath,
        String fileName,
        String displayName,
        String relativeFolder,
        String category,
        String mimeType,
        long sizeBytes,
        long dateModifiedSec
    ) {}

    private DownloadedFilesStore() {}

    static SavedFile savePdf(Context context, byte[] bytes, String fileName, String relativePath, String title) throws IOException {
        return saveFile(context, bytes, safeFileName(fileName, "pdf"), "application/pdf", relativePath, title);
    }

    static SavedFile saveFile(Context context, byte[] bytes, String fileName, String mimeType, String relativePath, String title) throws IOException {
        String resolvedMime = normalizeMime(mimeType, fileName);
        String fallbackExt = extensionForMime(resolvedMime);
        String safeName = fallbackExt != null
            ? safeFileName(fileName, fallbackExt)
            : safeFileNameKeepingExtension(fileName);
        if (resolvedMime.equals("application/octet-stream")) {
            resolvedMime = guessMime(safeName);
        }
        String safeFolder = safeRelativePath(relativePath);
        String resolvedTitle = (title == null || title.isBlank()) ? humanizeFileName(safeName) : title.trim();

        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
            ContentValues values = new ContentValues();
            values.put(MediaStore.Downloads.DISPLAY_NAME, safeName);
            values.put(MediaStore.Downloads.MIME_TYPE, resolvedMime);
            values.put(MediaStore.Downloads.RELATIVE_PATH, "Download/" + ROOT_FOLDER + "/" + safeFolder);
            values.put(MediaStore.Downloads.IS_PENDING, 1);

            Uri uri = context.getContentResolver().insert(MediaStore.Downloads.EXTERNAL_CONTENT_URI, values);
            if (uri == null) {
                throw new IOException("Não foi possível reservar o arquivo em Downloads.");
            }
            try (OutputStream output = context.getContentResolver().openOutputStream(uri)) {
                if (output == null) {
                    throw new IOException("Não foi possível gravar o arquivo.");
                }
                output.write(bytes);
            } catch (IOException error) {
                context.getContentResolver().delete(uri, null, null);
                throw error;
            }
            ContentValues done = new ContentValues();
            done.put(MediaStore.Downloads.IS_PENDING, 0);
            context.getContentResolver().update(uri, done, null, null);
            return new SavedFile(uri, safeName, resolvedTitle, safeFolder, resolvedMime, bytes.length);
        }

        File targetDir = legacyDirectory(context, safeFolder);
        if (!targetDir.exists() && !targetDir.mkdirs()) {
            throw new IOException("Não foi possível criar a pasta de downloads.");
        }
        File targetFile = uniqueFile(targetDir, safeName);
        try (FileOutputStream output = new FileOutputStream(targetFile, false)) {
            output.write(bytes);
        }
        Uri uri = FileProvider.getUriForFile(context, context.getPackageName() + ".fileprovider", targetFile);
        return new SavedFile(uri, targetFile.getName(), resolvedTitle, safeFolder, resolvedMime, bytes.length);
    }

    static SavedFile savePdfFromFile(Context context, File source, String fileName, String relativePath, String title) throws IOException {
        try (FileInputStream input = new FileInputStream(source)) {
            byte[] bytes = readAllBytes(input);
            return savePdf(context, bytes, fileName, relativePath, title);
        }
    }

    static List<DownloadedItem> listAll(Context context) {
        List<DownloadedItem> items = new ArrayList<>();
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
            String[] projection = {
                MediaStore.Downloads._ID,
                MediaStore.Downloads.DISPLAY_NAME,
                MediaStore.Downloads.RELATIVE_PATH,
                MediaStore.Downloads.MIME_TYPE,
                MediaStore.Downloads.SIZE,
                MediaStore.Downloads.DATE_MODIFIED,
            };
            String selection = MediaStore.Downloads.RELATIVE_PATH + " LIKE ?";
            String[] args = {"Download/" + ROOT_FOLDER + "/%"};
            String sort = MediaStore.Downloads.DATE_MODIFIED + " DESC";
            try (Cursor cursor = context.getContentResolver().query(
                MediaStore.Downloads.EXTERNAL_CONTENT_URI,
                projection,
                selection,
                args,
                sort
            )) {
                if (cursor != null) {
                    int idCol = cursor.getColumnIndexOrThrow(MediaStore.Downloads._ID);
                    int nameCol = cursor.getColumnIndexOrThrow(MediaStore.Downloads.DISPLAY_NAME);
                    int pathCol = cursor.getColumnIndexOrThrow(MediaStore.Downloads.RELATIVE_PATH);
                    int mimeCol = cursor.getColumnIndexOrThrow(MediaStore.Downloads.MIME_TYPE);
                    int sizeCol = cursor.getColumnIndexOrThrow(MediaStore.Downloads.SIZE);
                    int dateCol = cursor.getColumnIndexOrThrow(MediaStore.Downloads.DATE_MODIFIED);
                    while (cursor.moveToNext()) {
                        long id = cursor.getLong(idCol);
                        String fileName = cursor.getString(nameCol);
                        if (fileName == null || fileName.isBlank()) continue;
                        String rawPath = cursor.getString(pathCol);
                        String folder = stripRootPrefix(rawPath);
                        String mime = cursor.getString(mimeCol);
                        if (mime == null || mime.isBlank()) mime = guessMime(fileName);
                        long size = Math.max(0L, cursor.getLong(sizeCol));
                        long modified = Math.max(0L, cursor.getLong(dateCol));
                        Uri uri = ContentUris.withAppendedId(MediaStore.Downloads.EXTERNAL_CONTENT_URI, id);
                        items.add(new DownloadedItem(
                            id,
                            uri,
                            null,
                            fileName,
                            humanizeFileName(fileName),
                            folder,
                            extractCategory(folder),
                            mime,
                            size,
                            modified
                        ));
                    }
                }
            } catch (Exception ignored) {
                // Fallback abaixo lista arquivos locais do app se houver.
            }
        } else {
            File publicRoot = new File(Environment.getExternalStoragePublicDirectory(Environment.DIRECTORY_DOWNLOADS), ROOT_FOLDER);
            collectLegacyFiles(context, publicRoot, publicRoot, items);
        }

        File appPrivate = context.getExternalFilesDir(Environment.DIRECTORY_DOWNLOADS);
        if (appPrivate != null) {
            File privateRoot = new File(appPrivate, ROOT_FOLDER);
            collectLegacyFiles(context, privateRoot, privateRoot, items);
        }

        items.sort(Comparator.comparingLong(DownloadedItem::dateModifiedSec).reversed());
        return items;
    }

    static File materializeToCache(Context context, Uri contentUri, String fileName) throws IOException {
        File cacheDir = new File(context.getCacheDir(), "pdf-documents");
        if (!cacheDir.exists() && !cacheDir.mkdirs()) {
            throw new IOException("Não foi possível preparar o cache de visualização.");
        }
        String safeName = safeFileName(fileName, "pdf");
        File outFile = new File(cacheDir, safeName);
        try (InputStream input = context.getContentResolver().openInputStream(contentUri);
             FileOutputStream output = new FileOutputStream(outFile, false)) {
            if (input == null) {
                throw new IOException("Não foi possível ler o arquivo selecionado.");
            }
            byte[] buffer = new byte[8192];
            int count;
            while ((count = input.read(buffer)) > 0) {
                output.write(buffer, 0, count);
            }
        }
        return outFile;
    }

    static boolean delete(Context context, DownloadedItem item) {
        try {
            if (item.filePath() != null) {
                return new File(item.filePath()).delete();
            }
            return context.getContentResolver().delete(item.uri(), null, null) > 0;
        } catch (Exception ignored) {
            return false;
        }
    }

    static String categoryLabel(String category) {
        if (category == null || category.isBlank()) return "Documentos";
        String key = category.toLowerCase(Locale.ROOT);
        return switch (key) {
            case "relatorios" -> "Relatórios";
            case "comprovantes" -> "Comprovantes";
            case "faturamentos" -> "Faturamentos";
            case "servicos" -> "Serviços";
            case "conferencias" -> "Conferências";
            case "exportacoes" -> "Exportações";
            case "planilhas" -> "Planilhas";
            case "documentos" -> "Documentos";
            default -> category.replace('-', ' ');
        };
    }

    static String formatFolderLabel(String folder) {
        if (folder == null || folder.isBlank()) return "Documentos";
        String[] parts = folder.split("/");
        StringBuilder out = new StringBuilder();
        for (int i = 0; i < parts.length; i++) {
            if (parts[i].isBlank()) continue;
            if (out.length() > 0) out.append(" / ");
            out.append(i == 0 ? categoryLabel(parts[i]) : parts[i].replace('-', ' '));
        }
        return out.length() == 0 ? "Documentos" : out.toString();
    }

    static String formatSize(long bytes) {
        if (bytes < 1024) return bytes + " B";
        if (bytes < 1024 * 1024) return String.format(new Locale("pt", "BR"), "%.1f KB", bytes / 1024.0);
        return String.format(new Locale("pt", "BR"), "%.1f MB", bytes / (1024.0 * 1024.0));
    }

    static String safeFileName(String value, String fallbackExt) {
        String raw = value == null ? "" : value.trim();
        String name = raw.replaceAll("[^A-Za-z0-9._-]", "-").replaceAll("-+", "-");
        if (name.isBlank() || name.equals(".") || name.equals("..")) {
            name = "documento-sgc";
        }
        String ext = "." + fallbackExt.toLowerCase(Locale.ROOT);
        return name.toLowerCase(Locale.ROOT).endsWith(ext) ? name : name + ext;
    }

    static String safeFileNameKeepingExtension(String value) {
        String raw = value == null ? "" : value.trim();
        String name = raw.replaceAll("[^A-Za-z0-9._-]", "-").replaceAll("-+", "-");
        if (name.isBlank() || name.equals(".") || name.equals("..")) {
            return "arquivo-sgc";
        }
        return name;
    }

    static String normalizeMime(String mimeType, String fileName) {
        String raw = mimeType == null ? "" : mimeType.split(";")[0].trim().toLowerCase(Locale.ROOT);
        if (raw.isEmpty() || raw.equals("application/octet-stream")) {
            return guessMime(fileName == null ? "" : fileName);
        }
        return raw;
    }

    private static String extensionForMime(String mime) {
        if (mime == null) return null;
        return switch (mime.toLowerCase(Locale.ROOT)) {
            case "application/pdf" -> "pdf";
            case "text/csv", "application/csv" -> "csv";
            case "application/xml", "text/xml" -> "xml";
            case "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" -> "xlsx";
            case "application/vnd.ms-excel" -> "xls";
            case "application/json" -> "json";
            case "text/plain" -> "txt";
            default -> null;
        };
    }

    static String safeRelativePath(String value) {
        if (value == null || value.isBlank()) return "Documentos";
        String[] segments = value.replace('\\', '/').split("/");
        StringBuilder safe = new StringBuilder();
        for (String segment : segments) {
            String cleaned = segment.trim()
                .replaceAll("[^A-Za-z0-9._-]", "-")
                .replaceAll("-+", "-");
            if (cleaned.isBlank() || cleaned.equals(".") || cleaned.equals("..")) continue;
            if (safe.length() > 0) safe.append('/');
            safe.append(cleaned);
        }
        return safe.length() == 0 ? "Documentos" : safe.toString();
    }

    private static String stripRootPrefix(String relativePath) {
        if (relativePath == null) return "Documentos";
        String normalized = relativePath.replace('\\', '/');
        String prefix = "Download/" + ROOT_FOLDER + "/";
        if (normalized.startsWith(prefix)) {
            normalized = normalized.substring(prefix.length());
        }
        while (normalized.endsWith("/")) {
            normalized = normalized.substring(0, normalized.length() - 1);
        }
        return normalized.isBlank() ? "Documentos" : normalized;
    }

    private static String extractCategory(String folder) {
        if (folder == null || folder.isBlank()) return "Documentos";
        int slash = folder.indexOf('/');
        String first = slash >= 0 ? folder.substring(0, slash) : folder;
        return first.isBlank() ? "Documentos" : first;
    }

    private static String humanizeFileName(String fileName) {
        String base = fileName.replaceFirst("(?i)\\.(pdf|png|jpe?g|webp|xlsx|xls|csv|xml|json|txt)$", "");
        base = base.replaceAll("[-_]+", " ").trim();
        if (base.isEmpty()) return fileName;
        return Character.toUpperCase(base.charAt(0)) + base.substring(1);
    }

    static String guessMime(String fileName) {
        String lower = fileName == null ? "" : fileName.toLowerCase(Locale.ROOT);
        if (lower.endsWith(".pdf")) return "application/pdf";
        if (lower.endsWith(".csv")) return "text/csv";
        if (lower.endsWith(".xlsx")) return "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet";
        if (lower.endsWith(".xls")) return "application/vnd.ms-excel";
        if (lower.endsWith(".xml")) return "application/xml";
        if (lower.endsWith(".json")) return "application/json";
        if (lower.endsWith(".txt")) return "text/plain";
        if (lower.endsWith(".png")) return "image/png";
        if (lower.endsWith(".jpg") || lower.endsWith(".jpeg")) return "image/jpeg";
        if (lower.endsWith(".webp")) return "image/webp";
        return "application/octet-stream";
    }

    private static File legacyDirectory(Context context, String safeFolder) {
        File pub = Environment.getExternalStoragePublicDirectory(Environment.DIRECTORY_DOWNLOADS);
        File candidate = new File(new File(pub, ROOT_FOLDER), safeFolder);
        if (candidate.exists() || candidate.mkdirs()) {
            return candidate;
        }
        File priv = context.getExternalFilesDir(Environment.DIRECTORY_DOWNLOADS);
        return new File(new File(priv != null ? priv : context.getFilesDir(), ROOT_FOLDER), safeFolder);
    }

    private static File uniqueFile(File dir, String fileName) {
        File file = new File(dir, fileName);
        if (!file.exists()) return file;
        int dot = fileName.lastIndexOf('.');
        String stem = dot > 0 ? fileName.substring(0, dot) : fileName;
        String ext = dot > 0 ? fileName.substring(dot) : "";
        for (int i = 1; i <= 99; i++) {
            File candidate = new File(dir, stem + "-" + i + ext);
            if (!candidate.exists()) return candidate;
        }
        return new File(dir, stem + "-" + System.currentTimeMillis() + ext);
    }

    private static void collectLegacyFiles(Context context, File root, File dir, List<DownloadedItem> out) {
        if (dir == null || !dir.exists() || !dir.isDirectory()) return;
        File[] children = dir.listFiles();
        if (children == null) return;
        for (File child : children) {
            if (child.isDirectory()) {
                collectLegacyFiles(context, root, child, out);
                continue;
            }
            if (!child.isFile()) continue;
            String folder = relativeFolder(root, child.getParentFile());
            Uri uri;
            try {
                uri = FileProvider.getUriForFile(context, context.getPackageName() + ".fileprovider", child);
            } catch (Exception ignored) {
                uri = Uri.fromFile(child);
            }
            String fileName = child.getName();
            out.add(new DownloadedItem(
                Math.abs(child.getAbsolutePath().hashCode()),
                uri,
                child.getAbsolutePath(),
                fileName,
                humanizeFileName(fileName),
                folder,
                extractCategory(folder),
                guessMime(fileName),
                child.length(),
                child.lastModified() / 1000L
            ));
        }
    }

    private static String relativeFolder(File root, File parent) {
        if (root == null || parent == null) return "Documentos";
        String rootPath = root.getAbsolutePath();
        String parentPath = parent.getAbsolutePath();
        if (parentPath.equals(rootPath)) return "Documentos";
        if (parentPath.startsWith(rootPath + File.separator)) {
            return parentPath.substring(rootPath.length() + 1).replace(File.separatorChar, '/');
        }
        return "Documentos";
    }

    private static byte[] readAllBytes(InputStream input) throws IOException {
        java.io.ByteArrayOutputStream out = new java.io.ByteArrayOutputStream();
        byte[] buffer = new byte[8192];
        int count;
        while ((count = input.read(buffer)) > 0) {
            out.write(buffer, 0, count);
        }
        return out.toByteArray();
    }
}
