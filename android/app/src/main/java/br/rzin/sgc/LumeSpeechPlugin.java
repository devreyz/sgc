package br.rzin.sgc;

import android.Manifest;
import android.content.Intent;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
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

    private boolean trusted() {
        String url = getBridge().getWebView().getUrl();
        if (url == null) return false;
        Uri uri = Uri.parse(url);
        return "https".equals(uri.getScheme()) && "sgc.rzin.com.br".equals(uri.getHost())
            && (uri.getPort() == -1 || uri.getPort() == 443);
    }

    @PluginMethod
    public void listen(PluginCall call) {
        getActivity().runOnUiThread(() -> {
            if (!trusted() || pending != null) {
                call.reject("Unavailable", "UNAVAILABLE");
                return;
            }
            pending = call;
            if (getPermissionState("microphone") == PermissionState.GRANTED) begin(call);
            else requestPermissionForAlias("microphone", call, "permissionResult");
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
            if (local && (Build.VERSION.SDK_INT < 31 || !SpeechRecognizer.isOnDeviceRecognitionAvailable(getContext()))) {
                finish(null, "LOCAL");
                return;
            }
            recognizer = local ? SpeechRecognizer.createOnDeviceSpeechRecognizer(getContext())
                : SpeechRecognizer.createSpeechRecognizer(getContext());
            recognizer.setRecognitionListener(new RecognitionListener() {
                public void onResults(Bundle results) {
                    if (pending != call) return;
                    ArrayList<String> words = results.getStringArrayList(SpeechRecognizer.RESULTS_RECOGNITION);
                    finish(words == null || words.isEmpty() ? null : words.get(0), "EMPTY");
                }
                public void onError(int error) {
                    if (pending == call) finish(null, error == SpeechRecognizer.ERROR_INSUFFICIENT_PERMISSIONS
                        ? "DENIED" : local && (error == 12 || error == 13) ? "LOCAL" : "UNAVAILABLE");
                }
                public void onReadyForSpeech(Bundle params) {}
                public void onBeginningOfSpeech() {}
                public void onRmsChanged(float value) {}
                public void onBufferReceived(byte[] buffer) {}
                public void onEndOfSpeech() {}
                public void onPartialResults(Bundle results) {}
                public void onEvent(int type, Bundle params) {}
            });
            Intent intent = new Intent(RecognizerIntent.ACTION_RECOGNIZE_SPEECH);
            intent.putExtra(RecognizerIntent.EXTRA_LANGUAGE_MODEL, RecognizerIntent.LANGUAGE_MODEL_FREE_FORM);
            intent.putExtra(RecognizerIntent.EXTRA_LANGUAGE, "pt-BR");
            recognizer.startListening(intent);
        } catch (RuntimeException unavailable) {
            finish(null, "UNAVAILABLE");
        }
    }

    private void finish(String text, String error) {
        PluginCall call = pending;
        pending = null;
        if (recognizer != null) {
            recognizer.destroy();
            recognizer = null;
        }
        if (call == null) return;
        if (text == null || !trusted()) call.reject("Speech interrupted", error);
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
    protected void handleOnStop() {
        finish(null, "STOPPED");
    }
}
