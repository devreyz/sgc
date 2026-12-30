package br.rzin.sgc;

import android.app.Activity;
import android.os.CancellationSignal;
import android.os.Build;
import android.os.SystemClock;
import android.content.pm.PackageInfo;
import android.content.pm.PackageManager;

import androidx.annotation.NonNull;
import androidx.core.content.ContextCompat;
import androidx.credentials.ClearCredentialStateRequest;
import androidx.credentials.CreateCredentialResponse;
import androidx.credentials.CreatePublicKeyCredentialRequest;
import androidx.credentials.CreatePublicKeyCredentialResponse;
import androidx.credentials.Credential;
import androidx.credentials.CredentialManager;
import androidx.credentials.CredentialManagerCallback;
import androidx.credentials.CustomCredential;
import androidx.credentials.GetCredentialRequest;
import androidx.credentials.GetCredentialResponse;
import androidx.credentials.GetPublicKeyCredentialOption;
import androidx.credentials.PublicKeyCredential;
import androidx.credentials.exceptions.CreateCredentialCancellationException;
import androidx.credentials.exceptions.CreateCredentialException;
import androidx.credentials.exceptions.CreateCredentialProviderConfigurationException;
import androidx.credentials.exceptions.CreateCredentialUnsupportedException;
import androidx.credentials.exceptions.GetCredentialCancellationException;
import androidx.credentials.exceptions.GetCredentialException;
import androidx.credentials.exceptions.GetCredentialProviderConfigurationException;
import androidx.credentials.exceptions.GetCredentialUnsupportedException;
import androidx.credentials.exceptions.NoCredentialException;
import androidx.credentials.exceptions.ClearCredentialException;
import androidx.credentials.exceptions.publickeycredential.CreatePublicKeyCredentialDomException;
import androidx.credentials.exceptions.publickeycredential.GetPublicKeyCredentialDomException;

import com.getcapacitor.JSObject;
import com.getcapacitor.Plugin;
import com.getcapacitor.PluginCall;
import com.getcapacitor.PluginMethod;
import com.getcapacitor.annotation.CapacitorPlugin;
import com.google.android.libraries.identity.googleid.GetSignInWithGoogleOption;
import com.google.android.libraries.identity.googleid.GoogleIdTokenCredential;
import com.google.firebase.messaging.FirebaseMessaging;

@CapacitorPlugin(name = "NativeAuth")
public class NativeAuthPlugin extends Plugin {
    private static final long DOUBLE_TAP_GUARD_MS = 900L;

    private PluginCall pendingCall;
    private CancellationSignal cancellationSignal;
    private PendingOperation pendingOperation;
    private long pendingOperationId;
    private long pendingStartedAtMs;
    private long operationSequence;

    private enum PendingOperation {
        GOOGLE,
        PASSKEY,
        PASSKEY_CREATE
    }

    @PluginMethod
    public void getDiagnosticsContext(PluginCall call) {
        JSObject result = new JSObject();
        result.put("appVersion", getAppVersion());
        result.put("androidVersion", Build.VERSION.RELEASE);
        result.put("device", Build.MANUFACTURER + " " + Build.MODEL);
        call.resolve(result);
    }

    @PluginMethod
    public void getFcmToken(PluginCall call) {
        FirebaseMessaging.getInstance().getToken().addOnCompleteListener(task -> {
            if (!task.isSuccessful() || task.getResult() == null || task.getResult().isBlank()) {
                reject(call, "FCM_TOKEN_UNAVAILABLE", "Não foi possível registrar este aparelho para notificações.");
                return;
            }

            JSObject result = new JSObject();
            result.put("token", task.getResult());
            call.resolve(result);
        });
    }

    private String getAppVersion() {
        try {
            PackageInfo packageInfo = getContext()
                .getPackageManager()
                .getPackageInfo(getContext().getPackageName(), 0);
            return packageInfo.versionName == null ? "unknown" : packageInfo.versionName;
        } catch (PackageManager.NameNotFoundException exception) {
            return "unknown";
        }
    }

    @PluginMethod
    public synchronized void cancelPending(PluginCall call) {
        boolean cleared = pendingCall != null;
        clearPendingWithCancel();
        JSObject result = new JSObject();
        result.put("cleared", cleared);
        call.resolve(result);
    }

    @PluginMethod
    public synchronized void googleSignIn(PluginCall call) {
        if (!prepareForNewOperation(call, "Um login Google já está em andamento.")) {
            return;
        }

        String serverClientId = getContext().getString(R.string.google_web_client_id).trim();
        if (serverClientId.isEmpty()) {
            reject(call, "CONFIGURATION_ERROR", "O login Google não está configurado neste aplicativo.");
            return;
        }

        String nonce = call.getString("nonce", "").trim();
        if (nonce.isEmpty() || nonce.length() > 512) {
            reject(call, "INVALID_CHALLENGE", "Não foi possível iniciar o login com segurança.");
            return;
        }

        Activity activity = getActivity();
        if (activity == null || activity.isFinishing() || activity.isDestroyed()) {
            reject(call, "GOOGLE_SIGN_IN_FAILED", "Não foi possível abrir o login Google neste momento.");
            return;
        }

        long operationId = beginOperation(call, PendingOperation.GOOGLE);

        GetSignInWithGoogleOption googleOption = new GetSignInWithGoogleOption.Builder(serverClientId)
            .setNonce(nonce)
            .build();
        GetCredentialRequest request = new GetCredentialRequest.Builder()
            .addCredentialOption(googleOption)
            .build();

        try {
            CredentialManager.create(getContext()).getCredentialAsync(
                activity,
                request,
                cancellationSignal,
                ContextCompat.getMainExecutor(getContext()),
                new CredentialManagerCallback<>() {
                    @Override
                    public void onResult(GetCredentialResponse result) {
                        handleCredentialResponse(operationId, result);
                    }

                    @Override
                    public void onError(@NonNull GetCredentialException exception) {
                        handleCredentialError(operationId, exception);
                    }
                }
            );
        } catch (RuntimeException exception) {
            PluginCall failed = takePendingCall(operationId);
            if (failed != null) {
                reject(failed, "GOOGLE_SIGN_IN_FAILED", "Não foi possível iniciar o login com o Google.");
            }
        }
    }

    @PluginMethod
    public synchronized void passkeySignIn(PluginCall call) {
        if (!prepareForNewOperation(call, "Uma autenticação já está em andamento.")) {
            return;
        }

        String requestJson = call.getString("requestJson", "").trim();
        if (requestJson.isEmpty() || requestJson.length() > 65536) {
            reject(call, "INVALID_PASSKEY_REQUEST", "Não foi possível iniciar o acesso por biometria com segurança.");
            return;
        }

        Activity activity = getActivity();
        if (activity == null || activity.isFinishing() || activity.isDestroyed()) {
            reject(call, "PASSKEY_SIGN_IN_FAILED", "Não foi possível abrir a confirmação por biometria neste momento.");
            return;
        }

        final GetPublicKeyCredentialOption passkeyOption;
        try {
            passkeyOption = new GetPublicKeyCredentialOption(requestJson);
        } catch (RuntimeException exception) {
            reject(call, "INVALID_PASSKEY_REQUEST", "O servidor retornou uma solicitação de biometria inválida.");
            return;
        }

        long operationId = beginOperation(call, PendingOperation.PASSKEY);

        GetCredentialRequest request = new GetCredentialRequest.Builder()
            .addCredentialOption(passkeyOption)
            .build();

        try {
            CredentialManager.create(getContext()).getCredentialAsync(
                activity,
                request,
                cancellationSignal,
                ContextCompat.getMainExecutor(getContext()),
                new CredentialManagerCallback<>() {
                    @Override
                    public void onResult(GetCredentialResponse result) {
                        handleCredentialResponse(operationId, result);
                    }

                    @Override
                    public void onError(@NonNull GetCredentialException exception) {
                        handleCredentialError(operationId, exception);
                    }
                }
            );
        } catch (RuntimeException exception) {
            PluginCall failed = takePendingCall(operationId);
            if (failed != null) {
                reject(failed, "PASSKEY_SIGN_IN_FAILED", "Não foi possível iniciar a confirmação por biometria.");
            }
        }
    }

    @PluginMethod
    public synchronized void passkeyCreate(PluginCall call) {
        if (!prepareForNewOperation(call, "Uma criação de passkey já está em andamento.")) {
            return;
        }

        String requestJson = call.getString("requestJson", "").trim();
        if (requestJson.isEmpty() || requestJson.length() > 65536) {
            reject(call, "INVALID_PASSKEY_REQUEST", "Não foi possível iniciar o cadastro da passkey com segurança.");
            return;
        }

        Activity activity = getActivity();
        if (activity == null || activity.isFinishing() || activity.isDestroyed()) {
            reject(call, "PASSKEY_CREATE_FAILED", "Não foi possível abrir o cadastro de passkey neste momento.");
            return;
        }

        final CreatePublicKeyCredentialRequest request;
        try {
            request = new CreatePublicKeyCredentialRequest(requestJson);
        } catch (RuntimeException exception) {
            reject(call, "INVALID_PASSKEY_REQUEST", "O servidor retornou uma solicitação de cadastro inválida.");
            return;
        }

        long operationId = beginOperation(call, PendingOperation.PASSKEY_CREATE);

        try {
            CredentialManager.create(getContext()).createCredentialAsync(
                activity,
                request,
                cancellationSignal,
                ContextCompat.getMainExecutor(getContext()),
                new CredentialManagerCallback<>() {
                    @Override
                    public void onResult(CreateCredentialResponse result) {
                        handleCreateCredentialResponse(operationId, result);
                    }

                    @Override
                    public void onError(@NonNull CreateCredentialException exception) {
                        handleCreateCredentialError(operationId, exception);
                    }
                }
            );
        } catch (RuntimeException exception) {
            PluginCall failed = takePendingCall(operationId);
            if (failed != null) {
                reject(failed, "PASSKEY_CREATE_FAILED", "Não foi possível iniciar o cadastro da passkey.");
            }
        }
    }

    private synchronized void handleCreateCredentialResponse(long operationId, CreateCredentialResponse response) {
        if (operationId != pendingOperationId) {
            return;
        }
        PluginCall call = takePendingCall(operationId);
        if (call == null) {
            return;
        }

        if (!(response instanceof CreatePublicKeyCredentialResponse publicKeyResponse)) {
            reject(call, "UNEXPECTED_CREDENTIAL", "O dispositivo retornou uma credencial não reconhecida.");
            return;
        }

        String credentialJson = publicKeyResponse.getRegistrationResponseJson();
        if (credentialJson == null || credentialJson.isBlank()) {
            reject(call, "INVALID_PASSKEY_RESPONSE", "O dispositivo não retornou uma passkey válida.");
            return;
        }

        JSObject result = new JSObject();
        result.put("credentialJson", credentialJson);
        call.resolve(result);
    }

    private synchronized void handleCreateCredentialError(long operationId, CreateCredentialException exception) {
        if (operationId != pendingOperationId) {
            return;
        }
        PluginCall call = takePendingCall(operationId);
        if (call == null) {
            return;
        }

        if (exception instanceof CreateCredentialCancellationException) {
            reject(call, "PASSKEY_CREATE_CANCELLED", "Criação da passkey cancelada.");
        } else if (exception instanceof CreateCredentialProviderConfigurationException) {
            reject(call, "PLAY_SERVICES_UNAVAILABLE", "O Google Play Services não está disponível ou precisa ser atualizado.");
        } else if (exception instanceof CreateCredentialUnsupportedException) {
            reject(call, "CREDENTIAL_MANAGER_UNAVAILABLE", "Este dispositivo não oferece suporte para criar passkeys.");
        } else if (exception instanceof CreatePublicKeyCredentialDomException domException) {
            String domType = safeNativeErrorType(domException.getDomError().getType());
            if (domType.contains("InvalidStateError")) {
                reject(call, "PASSKEY_ALREADY_EXISTS", "Já existe uma passkey desta conta cadastrada neste dispositivo.", domType);
            } else {
                reject(call, "PASSKEY_DOM_ERROR", "O Android não conseguiu criar esta passkey.", domType);
            }
        } else {
            reject(call, "PASSKEY_CREATE_FAILED", "Não foi possível criar a passkey neste dispositivo.");
        }
    }

    @PluginMethod
    public void clearCredentialState(PluginCall call) {
        CredentialManager.create(getContext()).clearCredentialStateAsync(
            new ClearCredentialStateRequest(),
            new CancellationSignal(),
            ContextCompat.getMainExecutor(getContext()),
            new CredentialManagerCallback<>() {
                @Override
                public void onResult(Void result) {
                    call.resolve();
                }

                @Override
                public void onError(@NonNull ClearCredentialException exception) {
                    reject(call, "CLEAR_CREDENTIAL_STATE_FAILED", "Não foi possível limpar o estado da conta Google.");
                }
            }
        );
    }

    private synchronized void handleCredentialResponse(long operationId, GetCredentialResponse response) {
        if (operationId != pendingOperationId) {
            return;
        }
        PendingOperation operation = pendingOperation;
        PluginCall call = takePendingCall(operationId);
        if (call == null) {
            return;
        }

        Credential credential = response.getCredential();
        if (operation == PendingOperation.PASSKEY) {
            if (!(credential instanceof PublicKeyCredential publicKeyCredential)) {
                reject(call, "UNEXPECTED_CREDENTIAL", "O dispositivo retornou uma credencial não reconhecida.");
                return;
            }

            String credentialJson = publicKeyCredential.getAuthenticationResponseJson();
            if (credentialJson == null || credentialJson.isBlank()) {
                reject(call, "INVALID_PASSKEY_RESPONSE", "O dispositivo não retornou uma credencial válida.");
                return;
            }

            JSObject result = new JSObject();
            result.put("credentialJson", credentialJson);
            call.resolve(result);
            return;
        }

        if (!(credential instanceof CustomCredential customCredential)
            || !GoogleIdTokenCredential.TYPE_GOOGLE_ID_TOKEN_CREDENTIAL.equals(customCredential.getType())) {
            reject(call, "UNEXPECTED_CREDENTIAL", "O Google retornou uma credencial não reconhecida.");
            return;
        }

        try {
            String idToken = GoogleIdTokenCredential
                .createFrom(customCredential.getData())
                .getIdToken();
            if (idToken == null || idToken.isBlank()) {
                reject(call, "MISSING_ID_TOKEN", "O Google não retornou uma identidade válida.");
                return;
            }

            JSObject result = new JSObject();
            result.put("idToken", idToken);
            call.resolve(result);
        } catch (RuntimeException exception) {
            reject(call, "INVALID_ID_TOKEN", "O Google retornou uma resposta inválida.");
        }
    }

    private synchronized void handleCredentialError(long operationId, GetCredentialException exception) {
        if (operationId != pendingOperationId) {
            return;
        }
        PendingOperation operation = pendingOperation;
        PluginCall call = takePendingCall(operationId);
        if (call == null) {
            return;
        }

        if (exception instanceof GetCredentialCancellationException) {
            reject(call, "SIGN_IN_CANCELLED", "Login cancelado.");
        } else if (exception instanceof NoCredentialException) {
            if (operation == PendingOperation.PASSKEY) {
                reject(call, "NO_PASSKEY", "Nenhuma chave de acesso está disponível para o Sinorb neste dispositivo.");
            } else {
                reject(call, "NO_GOOGLE_ACCOUNT", "Nenhuma conta Google está disponível neste dispositivo.");
            }
        } else if (exception instanceof GetCredentialProviderConfigurationException) {
            reject(call, "PLAY_SERVICES_UNAVAILABLE", "O Google Play Services não está disponível ou precisa ser atualizado.");
        } else if (exception instanceof GetCredentialUnsupportedException) {
            reject(call, "CREDENTIAL_MANAGER_UNAVAILABLE", "O gerenciador de credenciais não está disponível.");
        } else if (operation == PendingOperation.PASSKEY
            && exception instanceof GetPublicKeyCredentialDomException domException) {
            reject(
                call,
                "PASSKEY_DOM_ERROR",
                "O Android recusou esta chave de acesso.",
                safeNativeErrorType(domException.getDomError().getType())
            );
        } else {
            if (operation == PendingOperation.PASSKEY) {
                reject(call, "PASSKEY_SIGN_IN_FAILED", "Não foi possível entrar com biometria.");
            } else {
                reject(call, "GOOGLE_SIGN_IN_FAILED", "Não foi possível entrar com o Google.");
            }
        }
    }

    private boolean prepareForNewOperation(PluginCall call, String inProgressMessage) {
        if (pendingCall == null) {
            return true;
        }

        boolean force = Boolean.TRUE.equals(call.getBoolean("force", false));
        long elapsed = SystemClock.elapsedRealtime() - pendingStartedAtMs;
        if (force || elapsed >= DOUBLE_TAP_GUARD_MS) {
            clearPendingWithCancel();
            return true;
        }

        reject(call, "SIGN_IN_IN_PROGRESS", inProgressMessage);
        return false;
    }

    private long beginOperation(PluginCall call, PendingOperation operation) {
        long operationId = ++operationSequence;
        pendingCall = call;
        pendingOperation = operation;
        pendingOperationId = operationId;
        pendingStartedAtMs = SystemClock.elapsedRealtime();
        cancellationSignal = new CancellationSignal();
        return operationId;
    }

    private PluginCall takePendingCall(long operationId) {
        if (operationId != pendingOperationId) {
            return null;
        }
        PluginCall call = pendingCall;
        pendingCall = null;
        pendingOperation = null;
        pendingOperationId = 0L;
        pendingStartedAtMs = 0L;
        cancellationSignal = null;
        return call;
    }

    private void clearPendingWithCancel() {
        CancellationSignal signal = cancellationSignal;
        PluginCall call = pendingCall;
        pendingCall = null;
        pendingOperation = null;
        pendingOperationId = 0L;
        pendingStartedAtMs = 0L;
        cancellationSignal = null;
        if (signal != null) {
            try {
                signal.cancel();
            } catch (RuntimeException ignored) {
                // O sinal pode já ter sido finalizado pelo sistema.
            }
        }
        if (call != null) {
            reject(call, "SIGN_IN_CANCELLED", "Login cancelado.");
        }
    }

    private void reject(PluginCall call, String code, String message) {
        reject(call, code, message, null);
    }

    private void reject(PluginCall call, String code, String message, String nativeErrorType) {
        JSObject details = new JSObject();
        details.put("code", code);
        if (nativeErrorType != null && !nativeErrorType.isBlank()) {
            details.put("nativeErrorType", nativeErrorType);
        }
        call.reject(message, code, details);
    }

    private String safeNativeErrorType(String value) {
        if (value == null) {
            return "unknown";
        }

        String sanitized = value.replaceAll("[^A-Za-z0-9_.:-]", "_");
        return sanitized.length() > 80 ? sanitized.substring(0, 80) : sanitized;
    }

    @Override
    protected synchronized void handleOnDestroy() {
        clearPendingWithCancel();
        super.handleOnDestroy();
    }
}
