package br.rzin.sgc;

import android.Manifest;
import android.content.Intent;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.os.Handler;
import android.os.Looper;
import android.speech.RecognitionListener;
import android.speech.RecognizerIntent;
import android.speech.SpeechRecognizer;

import com.getcapacitor.JSObject;
import com.getcapacitor.PermissionState;
import com.getcapacitor.Plugin;
import com.getcapacitor.PluginCall;
import com.getcapacitor.PluginMethod;
import com.getcapacitor.annotation.CapacitorPlugin;
import com.getcapacitor.annotation.Permission;
import com.getcapacitor.annotation.PermissionCallback;

import java.util.ArrayList;

@CapacitorPlugin(name = "LumeSpeech", permissions = {
    @Permission(alias = "microphone", strings = {Manifest.permission.RECORD_AUDIO})
})
public class LumeSpeechPlugin extends Plugin {
    private SpeechRecognizer recognizer;
    private PluginCall pending;
    private final Handler main = new Handler(Looper.getMainLooper());
    private final Runnable timeout = () -> finish(null, "TIMEOUT");
    private boolean retried;

    private void state(String phase) {
        if (pending == null || !trusted()) return;
        JSObject status = new JSObject();
        status.put("phase", phase);
        status.put("session", pending.getString("session", ""));
        notifyListeners("speechState", status);
    }

    private void watchdog(long delay) {
        main.removeCallbacks(timeout);
        main.postDelayed(timeout, delay);
    }

    private boolean trusted() {
        String url = getBridge().getWebView().getUrl();
        if (url == null) return false;
        Uri uri = Uri.parse(url);
        return "https".equals(uri.getScheme()) && "sgc.rzin.com.br".equals(uri.getHost())
            && (uri.getPort() == -1 || uri.getPort() == 443);
    }

    @PluginMethod
    public void listenWithStatus(PluginCall call) {
        listen(call);
    }

    @PluginMethod
    public void listen(PluginCall call) {
        getActivity().runOnUiThread(() -> {
            if (!trusted() || pending != null) {
                call.reject("Unavailable", pending != null ? "BUSY" : "ORIGIN");
                return;
            }
            pending = call;
            retried = false;
            if (getPermissionState("microphone") == PermissionState.GRANTED) begin(call);
            else {
                state("permission");
                requestPermissionForAlias("microphone", call, "permissionResult");
            }
        });
    }

    @PermissionCallback
    private void permissionResult(PluginCall call) {
        getActivity().runOnUiThread(() -> begin(call));
    }

    private void begin(PluginCall call) {
        if (pending != call || call == null) return;
        if (!trusted() || getPermissionState("microphone") != PermissionState.GRANTED) {
            finish(null, "DENIED");
            return;
        }
        boolean local = call.getBoolean("local", false);
        try {
            boolean device = Build.VERSION.SDK_INT >= 31 && SpeechRecognizer.isOnDeviceRecognitionAvailable(getContext());
            if (local && !device) {
                finish(null, "LOCAL");
                return;
            }
            boolean standard = !local && SpeechRecognizer.isRecognitionAvailable(getContext());
            if (!standard && !device) {
                finish(null, "SERVICE");
                return;
            }
            listenWith(call, !standard, device);
        } catch (RuntimeException unavailable) {
            finish(null, "SERVICE");
        }
    }

    private void listenWith(PluginCall call, boolean onDevice, boolean deviceAvailable) {
        if (pending != call) return;
        if (!trusted()) {
            finish(null, "ORIGIN");
            return;
        }
        try {
            state("starting");
            SpeechRecognizer engine = onDevice ? SpeechRecognizer.createOnDeviceSpeechRecognizer(getContext())
                : SpeechRecognizer.createSpeechRecognizer(getContext());
            recognizer = engine;
            engine.setRecognitionListener(new RecognitionListener() {
                private boolean current() { return pending == call && recognizer == engine; }

                public void onResults(Bundle results) {
                    if (!current()) return;
                    ArrayList<String> words = results == null ? null : results.getStringArrayList(SpeechRecognizer.RESULTS_RECOGNITION);
                    if (words != null) {
                        for (String word : words) {
                            if (word != null && !word.trim().isEmpty()) {
                                finish(word.trim(), null);
                                return;
                            }
                        }
                    }
                    finish(null, "EMPTY");
                }
                public void onError(int error) {
                    if (!current()) return;
                    String reason = reasonFor(error);
                    boolean fallback = !onDevice && deviceAvailable &&
                        ("SERVICE".equals(reason) || "LANGUAGE".equals(reason) || "NETWORK".equals(reason));
                    if (!retried && (fallback || "BUSY".equals(reason))) {
                        retried = true;
                        releaseEngine();
                        state("retry");
                        main.postDelayed(() -> listenWith(call, onDevice || fallback, deviceAvailable), 650);
                        return;
                    }
                    finish(null, onDevice && "LANGUAGE".equals(reason) ? "LOCAL" : reason);
                }
                public void onReadyForSpeech(Bundle params) {
                    if (current()) { watchdog(30000); state("ready"); }
                }
                public void onBeginningOfSpeech() { if (current()) state("speech"); }
                public void onEndOfSpeech() {
                    if (current()) { watchdog(12000); state("processing"); }
                }
                public void onRmsChanged(float value) {}
                public void onBufferReceived(byte[] buffer) {}
                public void onPartialResults(Bundle results) {}
                public void onEvent(int type, Bundle params) {}
            });
            Intent intent = new Intent(RecognizerIntent.ACTION_RECOGNIZE_SPEECH);
            intent.putExtra(RecognizerIntent.EXTRA_CALLING_PACKAGE, getContext().getPackageName());
            intent.putExtra(RecognizerIntent.EXTRA_LANGUAGE_MODEL, RecognizerIntent.LANGUAGE_MODEL_FREE_FORM);
            intent.putExtra(RecognizerIntent.EXTRA_LANGUAGE, "pt-BR");
            intent.putExtra(RecognizerIntent.EXTRA_MAX_RESULTS, 3);
            if (onDevice) intent.putExtra(RecognizerIntent.EXTRA_PREFER_OFFLINE, true);
            watchdog(12000);
            engine.startListening(intent);
        } catch (SecurityException denied) {
            finish(null, "DENIED");
        } catch (RuntimeException unavailable) {
            finish(null, onDevice ? "LOCAL" : "SERVICE");
        }
    }

    static String reasonFor(int error) {
        switch (error) {
            case SpeechRecognizer.ERROR_INSUFFICIENT_PERMISSIONS: return "DENIED";
            case SpeechRecognizer.ERROR_NO_MATCH: return "EMPTY";
            case SpeechRecognizer.ERROR_SPEECH_TIMEOUT: return "SILENCE";
            case SpeechRecognizer.ERROR_AUDIO: return "AUDIO";
            case SpeechRecognizer.ERROR_RECOGNIZER_BUSY: return "BUSY";
            case SpeechRecognizer.ERROR_TOO_MANY_REQUESTS: return "LIMIT";
            case SpeechRecognizer.ERROR_LANGUAGE_NOT_SUPPORTED:
            case SpeechRecognizer.ERROR_LANGUAGE_UNAVAILABLE: return "LANGUAGE";
            case SpeechRecognizer.ERROR_NETWORK:
            case SpeechRecognizer.ERROR_NETWORK_TIMEOUT: return "NETWORK";
            default: return "SERVICE";
        }
    }

    private void releaseEngine() {
        main.removeCallbacks(timeout);
        SpeechRecognizer engine = recognizer;
        recognizer = null;
        if (engine != null) engine.destroy();
    }

    private void finish(String text, String error) {
        PluginCall call = pending;
        pending = null;
        releaseEngine();
        if (call == null) return;
        if (text == null || !trusted()) call.reject("Speech interrupted", text == null ? error : "ORIGIN");
        else {
            JSObject result = new JSObject();
            result.put("text", text);
            call.resolve(result);
        }
    }

    @PluginMethod
    public void stop(PluginCall call) {
        getActivity().runOnUiThread(() -> {
            finish(null, "STOPPED");
            call.resolve();
        });
    }

    @Override
    protected void handleOnDestroy() {
        finish(null, "STOPPED");
    }

    @Override
    protected void handleOnStop() {
        finish(null, "STOPPED");
    }
}
