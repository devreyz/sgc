package br.rzin.sgc;

import android.Manifest;
import android.app.Notification;
import android.app.NotificationChannel;
import android.app.NotificationManager;
import android.app.PendingIntent;
import android.content.Context;
import android.content.Intent;
import android.content.pm.PackageManager;
import android.os.Build;

import androidx.core.app.NotificationCompat;
import androidx.core.app.NotificationManagerCompat;
import androidx.core.content.ContextCompat;

final class DownloadNotificationHelper {
    static final String CHANNEL_ID = "sinorb_downloads_v1";

    private DownloadNotificationHelper() {}

    static void createChannel(Context context) {
        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.O) return;
        NotificationManager manager = context.getSystemService(NotificationManager.class);
        if (manager == null || manager.getNotificationChannel(CHANNEL_ID) != null) return;

        NotificationChannel channel = new NotificationChannel(
            CHANNEL_ID,
            "Downloads de documentos",
            NotificationManager.IMPORTANCE_DEFAULT
        );
        channel.setDescription("Avisos quando um relatório, comprovante ou PDF é baixado no aparelho.");
        channel.setLockscreenVisibility(Notification.VISIBILITY_PRIVATE);
        manager.createNotificationChannel(channel);
    }

    static void showDownloadComplete(Context context, DownloadedFilesStore.SavedFile saved) {
        if (context == null || saved == null) return;
        createChannel(context);

        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU
            && ContextCompat.checkSelfPermission(context, Manifest.permission.POST_NOTIFICATIONS) != PackageManager.PERMISSION_GRANTED) {
            return;
        }

        int notificationId = Math.abs((saved.uri().toString() + ":" + System.currentTimeMillis()).hashCode());
        int flags = PendingIntent.FLAG_UPDATE_CURRENT | PendingIntent.FLAG_IMMUTABLE;

        Intent openFileIntent;
        if ("application/pdf".equalsIgnoreCase(saved.mimeType())) {
            openFileIntent = new Intent(context, PdfViewerActivity.class);
            openFileIntent.putExtra(PdfViewerActivity.EXTRA_CONTENT_URI, saved.uri().toString());
            openFileIntent.putExtra(PdfViewerActivity.EXTRA_FILE_NAME, saved.fileName());
            openFileIntent.putExtra(PdfViewerActivity.EXTRA_TITLE, saved.title());
            openFileIntent.putExtra(PdfViewerActivity.EXTRA_RELATIVE_PATH, saved.relativePath());
            openFileIntent.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_CLEAR_TOP);
        } else {
            openFileIntent = new Intent(Intent.ACTION_VIEW);
            openFileIntent.setDataAndType(saved.uri(), saved.mimeType());
            openFileIntent.addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION | Intent.FLAG_ACTIVITY_NEW_TASK);
        }

        Intent managerIntent = new Intent(context, DownloadedFilesActivity.class);
        managerIntent.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_CLEAR_TOP);

        PendingIntent openPending = PendingIntent.getActivity(context, notificationId, openFileIntent, flags);
        PendingIntent managerPending = PendingIntent.getActivity(context, notificationId + 1, managerIntent, flags);

        String folderLabel = DownloadedFilesStore.formatFolderLabel(saved.relativePath());
        String sizeLabel = DownloadedFilesStore.formatSize(saved.sizeBytes());

        Notification notification = new NotificationCompat.Builder(context, CHANNEL_ID)
            .setSmallIcon(android.R.drawable.stat_sys_download_done)
            .setContentTitle(saved.title())
            .setContentText("Download concluído · " + folderLabel)
            .setStyle(new NotificationCompat.BigTextStyle().bigText(
                saved.fileName() + " (" + sizeLabel + ")\nSalvo em SGC/" + saved.relativePath() + "\nToque para abrir diretamente."
            ))
            .setPriority(NotificationCompat.PRIORITY_DEFAULT)
            .setVisibility(NotificationCompat.VISIBILITY_PRIVATE)
            .setAutoCancel(true)
            .setContentIntent(openPending)
            .addAction(android.R.drawable.ic_menu_view, "Abrir arquivo", openPending)
            .addAction(android.R.drawable.ic_menu_agenda, "Meus arquivos", managerPending)
            .build();

        try {
            NotificationManagerCompat.from(context).notify(notificationId, notification);
        } catch (SecurityException ignored) {
            // Sem permissão de notificação em tempo de execução.
        }
    }
}
