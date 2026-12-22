package br.rzin.sgc;

import android.app.Notification;
import android.app.NotificationChannel;
import android.app.NotificationManager;
import android.content.Context;
import android.media.AudioAttributes;
import android.media.AudioManager;
import android.media.Ringtone;
import android.media.RingtoneManager;
import android.net.Uri;
import android.os.Build;

import com.getcapacitor.Plugin;
import com.getcapacitor.PluginCall;
import com.getcapacitor.PluginMethod;
import com.getcapacitor.annotation.CapacitorPlugin;

import java.util.Map;
import java.util.List;

@CapacitorPlugin(name = "NotificationSounds")
public class NotificationSoundsPlugin extends Plugin {
    private record Sound(int resource, String label) {}

    private static final Map<String, Sound> NOTICES = Map.of(
        "notification", new Sound(R.raw.sinorb_notification, "Notificações gerais"),
        "message", new Sound(R.raw.sinorb_message, "Mensagens"),
        "payment", new Sound(R.raw.sinorb_payment, "Pagamentos e recebimentos"),
        "reminder", new Sound(R.raw.sinorb_reminder, "Lembretes e vencimentos"),
        "update", new Sound(R.raw.sinorb_update, "Atualizações discretas"),
        "warning", new Sound(R.raw.sinorb_warning, "Avisos importantes"),
        "delivery", new Sound(R.raw.sinorb_delivery, "Entregas aprovadas"),
        "announcement", new Sound(R.raw.sinorb_announcement, "Comunicados da organização")
    );
    private static final Map<String, Integer> EFFECTS = Map.of(
        "scan", R.raw.sinorb_scan, "error", R.raw.sinorb_error, "sync", R.raw.sinorb_sync
    );
    private static final List<String> LEGACY_CHANNELS = List.of(
        "general", "general_high_v2", "operations", "operations_high_v2",
        "documents", "documents_high_v2", "financial", "financial_high_v2"
    );
    private static final AudioAttributes ATTRIBUTES = new AudioAttributes.Builder()
        .setUsage(AudioAttributes.USAGE_NOTIFICATION)
        .setContentType(AudioAttributes.CONTENT_TYPE_SONIFICATION)
        .build();

    private Ringtone playing;

    static void createChannels(Context context) {
        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.O) return;
        DownloadNotificationHelper.createChannel(context);
        NotificationManager manager = context.getSystemService(NotificationManager.class);
        if (manager == null) return;

        NOTICES.forEach((type, sound) -> {
            if (manager.getNotificationChannel(channelId(type)) != null) return;
            String legacy = switch (type) {
                case "payment", "reminder" -> "financial";
                case "delivery", "warning" -> "operations";
                case "update" -> "documents";
                default -> "general";
            };
            NotificationChannel previous = manager.getNotificationChannel(legacy + "_high_v2");
            if (previous == null) previous = manager.getNotificationChannel(legacy);
            int importance = "warning".equals(type) ? NotificationManager.IMPORTANCE_HIGH : NotificationManager.IMPORTANCE_DEFAULT;
            if (previous != null && previous.getImportance() < NotificationManager.IMPORTANCE_DEFAULT) {
                importance = previous.getImportance();
            }
            NotificationChannel channel = new NotificationChannel(channelId(type), sound.label(),
                importance);
            channel.setSound(previous != null && previous.getSound() == null ? null : resourceUri(context, sound.resource()), ATTRIBUTES);
            channel.setLockscreenVisibility(Notification.VISIBILITY_PRIVATE);
            manager.createNotificationChannel(channel);
        });
        if (NOTICES.keySet().stream().allMatch(type -> manager.getNotificationChannel(channelId(type)) != null)) {
            LEGACY_CHANNELS.stream().filter(id -> manager.getNotificationChannel(id) != null)
                .forEach(manager::deleteNotificationChannel);
        }
    }

    private static String channelId(String type) {
        return "sinorb_" + type + "_v1";
    }

    private static Uri resourceUri(Context context, int resource) {
        return Uri.parse("android.resource://" + context.getPackageName() + "/raw/"
            + context.getResources().getResourceEntryName(resource));
    }

    @PluginMethod
    public void play(PluginCall call) {
        String type = call.getString("type", "");
        Sound sound = NOTICES.get(type);
        Integer effect = EFFECTS.get(type);
        getActivity().runOnUiThread(() -> {
            if (getActivity().hasWindowFocus() && (sound != null || effect != null)) {
                playIfAllowed(type, sound, effect);
            }
            call.resolve();
        });
    }

    private void playIfAllowed(String type, Sound sound, Integer effect) {
        Context context = getContext();
        AudioManager audio = context.getSystemService(AudioManager.class);
        NotificationManager manager = context.getSystemService(NotificationManager.class);
        if (audio == null || manager == null || audio.getRingerMode() != AudioManager.RINGER_MODE_NORMAL
            || audio.getStreamVolume(AudioManager.STREAM_NOTIFICATION) == 0
            || manager.getCurrentInterruptionFilter() != NotificationManager.INTERRUPTION_FILTER_ALL
            || (playing != null && playing.isPlaying())) return;

        Uri source;
        if (sound != null) {
            if (! manager.areNotificationsEnabled()) return;
            source = resourceUri(context, sound.resource());
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
                NotificationChannel channel = manager.getNotificationChannel(channelId(type));
                if (channel == null || channel.getImportance() < NotificationManager.IMPORTANCE_DEFAULT) return;
                source = channel.getSound();
            }
        } else {
            source = resourceUri(context, effect);
        }

        if (source == null) return;
        playing = RingtoneManager.getRingtone(context, source);
        if (playing != null) {
            playing.setAudioAttributes(ATTRIBUTES);
            playing.play();
        }
    }

    @Override
    protected void handleOnPause() {
        if (playing != null) playing.stop();
    }
}
