package br.rzin.sgc;

import android.app.Activity;
import android.app.KeyguardManager;
import android.content.Context;
import android.os.CancellationSignal;
import android.os.Build;
import android.os.SystemClock;
import android.content.pm.PackageInfo;
import android.content.pm.PackageManager;
import android.security.keystore.KeyGenParameterSpec;
import android.security.keystore.KeyPermanentlyInvalidatedException;
import android.security.keystore.KeyProperties;
import android.security.keystore.UserNotAuthenticatedException;
import android.util.Base64;

import androidx.annotation.NonNull;
import androidx.biometric.BiometricManager;
import androidx.biometric.BiometricPrompt;
import androidx.core.content.ContextCompat;
import androidx.fragment.app.FragmentActivity;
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

import java.nio.charset.StandardCharsets;
import java.security.KeyPair;
import java.security.KeyPairGenerator;
import java.security.KeyStore;
import java.security.MessageDigest;
import java.security.PrivateKey;
import java.security.PublicKey;
import java.security.Signature;
import java.security.UnrecoverableKeyException;
import java.security.spec.ECGenParameterSpec;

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
        PASSKEY_CREATE,
        DEVICE_LOCK
    }

    private static final String ANDROID_KEYSTORE = "AndroidKeyStore";
    private static final int DEVICE_LOCK_AUTH_VALIDITY_SECONDS = 10;

    @PluginMethod
    public void deviceLockStatus(PluginCall call) {
        String userId = call.getString("userId", "").trim();
        JSObject result = new JSObject();
        boolean available = isDeviceLockAvailable();
        result.put("available", available);
        result.put("deviceName", friendlyDeviceName());

        if (userId.isEmpty() || !available) {
            result.put("enrolled", false);
            result.put("keyId", "");
            call.resolve(result);
            return;
        }

        try {
            KeyStore keyStore = loadAndroidKeyStore();
            String alias = deviceLockAlias(userId);
            if (!keyStore.containsAlias(alias)) {
                result.put("enrolled", false);
                result.put("keyId", "");
                call.resolve(result);
                return;
            }
            java.security.cert.Certificate cert = keyStore.getCertificate(alias);
            PublicKey pub = cert == null ? null : cert.getPublicKey();
            if (pub == null) {
                result.put("enrolled", false);
                result.put("keyId", "");
                call.resolve(result);
                return;
            }
            result.put("enrolled", true);
            result.put("keyId", computeKeyId(pub.getEncoded()));
            call.resolve(result);
        } catch (Exception exception) {
            result.put("enrolled", false);
            result.put("keyId", "");
            call.resolve(result);
        }
    }

    @PluginMethod
    public void deviceLockEnroll(PluginCall call) {
        String userId = call.getString("userId", "").trim();
        boolean force = Boolean.TRUE.equals(call.getBoolean("force", false));
        if (userId.isEmpty()) {
            reject(call, "INVALID_USER", "Usuário inválido para ativar o desbloqueio do aparelho.");
            return;
        }
        if (!isDeviceLockAvailable()) {
            reject(call, "DEVICE_LOCK_UNAVAILABLE", "Configure um bloqueio de tela ou biometria neste aparelho primeiro.");
            return;
        }

        try {
            KeyStore keyStore = loadAndroidKeyStore();
            String alias = deviceLockAlias(userId);
            if (force && keyStore.containsAlias(alias)) {
                keyStore.deleteEntry(alias);
            }

            PublicKey publicKey = null;
            if (keyStore.containsAlias(alias)) {
                java.security.cert.Certificate existingCert = keyStore.getCertificate(alias);
                publicKey = existingCert == null ? null : existingCert.getPublicKey();
            }

            if (publicKey == null) {
                KeyPairGenerator generator = KeyPairGenerator.getInstance(KeyProperties.KEY_ALGORITHM_EC, ANDROID_KEYSTORE);
                KeyGenParameterSpec.Builder builder = new KeyGenParameterSpec.Builder(
                    alias,
                    KeyProperties.PURPOSE_SIGN
                )
                    .setAlgorithmParameterSpec(new ECGenParameterSpec("secp256r1"))
                    .setDigests(KeyProperties.DIGEST_SHA256)
                    .setUserAuthenticationRequired(true);

                if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.R) {
                    builder.setUserAuthenticationParameters(
                        DEVICE_LOCK_AUTH_VALIDITY_SECONDS,
                        KeyProperties.AUTH_BIOMETRIC_STRONG | KeyProperties.AUTH_DEVICE_CREDENTIAL
                    );
                    builder.setInvalidatedByBiometricEnrollment(false);
                } else {
                    builder.setUserAuthenticationValidityDurationSeconds(DEVICE_LOCK_AUTH_VALIDITY_SECONDS);
                }

                generator.initialize(builder.build());
                KeyPair pair = generator.generateKeyPair();
                publicKey = pair.getPublic();
            }

            byte[] spkiDer = publicKey.getEncoded();
            JSObject result = new JSObject();
            result.put("keyId", computeKeyId(spkiDer));
            result.put("publicKeySpki", Base64.encodeToString(spkiDer, Base64.NO_WRAP));
            result.put("deviceName", friendlyDeviceName());
            call.resolve(result);
        } catch (Exception exception) {
            reject(call, "DEVICE_LOCK_ENROLL_FAILED", "Não foi possível ativar o desbloqueio seguro neste aparelho.");
        }
    }

    @PluginMethod
    public synchronized void deviceLockSign(PluginCall call) {
        if (!prepareForNewOperation(call, "Uma confirmação de identidade já está em andamento.")) {
            return;
        }

        String userId = call.getString("userId", "").trim();
        String payload = call.getString("payload", "");
        String title = call.getString("title", "Confirmar identidade").trim();
        String subtitle = call.getString("subtitle", "Use sua biometria ou PIN do aparelho para continuar no Sinorb").trim();

        if (userId.isEmpty() || payload.isEmpty() || payload.length() > 1024) {
            reject(call, "INVALID_CHALLENGE", "Desafio inválido para confirmação.");
            return;
        }
        if (!isDeviceLockAvailable()) {
            reject(call, "DEVICE_LOCK_UNAVAILABLE", "Bloqueio de tela ou biometria indisponível neste aparelho.");
            return;
        }

        Activity rawActivity = getActivity();
        if (!(rawActivity instanceof FragmentActivity activity)) {
            reject(call, "DEVICE_LOCK_UNAVAILABLE", "Tela indisponível para confirmar identidade.");
            return;
        }

        String alias = deviceLockAlias(userId);
        final String keyId;
        try {
            KeyStore keyStore = loadAndroidKeyStore();
            if (!keyStore.containsAlias(alias)) {
                reject(call, "DEVICE_LOCK_NOT_ENROLLED", "Desbloqueio rápido não está ativo neste aparelho.");
                return;
            }
            java.security.cert.Certificate cert = keyStore.getCertificate(alias);
            PublicKey pub = cert == null ? null : cert.getPublicKey();
            if (pub == null) {
                reject(call, "DEVICE_LOCK_NOT_ENROLLED", "Desbloqueio rápido não está ativo neste aparelho.");
                return;
            }
            keyId = computeKeyId(pub.getEncoded());
        } catch (Exception exception) {
            reject(call, "DEVICE_LOCK_FAILED", "Não foi possível acessar a chave de segurança do aparelho.");
            return;
        }

        final long operationId = beginOperation(call, PendingOperation.DEVICE_LOCK);
        final byte[] payloadBytes = payload.getBytes(StandardCharsets.UTF_8);

        activity.runOnUiThread(() -> {
            try {
                BiometricPrompt prompt = new BiometricPrompt(
                    activity,
                    ContextCompat.getMainExecutor(activity),
                    new BiometricPrompt.AuthenticationCallback() {
                        @Override
                        public void onAuthenticationSucceeded(@NonNull BiometricPrompt.AuthenticationResult authResult) {
                            PluginCall pending = takePendingCall(operationId);
                            if (pending == null) {
                                return;
                            }
                            try {
                                KeyStore ks = loadAndroidKeyStore();
                                PrivateKey privateKey = (PrivateKey) ks.getKey(alias, null);
                                if (privateKey == null) {
                                    deleteKeystoreAlias(alias);
                                    reject(pending, "DEVICE_LOCK_KEY_INVALIDATED", "Chave do aparelho indisponível. Confirme com outro método.");
                                    return;
                                }
                                Signature signer = Signature.getInstance("SHA256withECDSA");
                                signer.initSign(privateKey);
                                signer.update(payloadBytes);
                                byte[] signatureDer = signer.sign();

                                JSObject result = new JSObject();
                                result.put("keyId", keyId);
                                result.put("signature", Base64.encodeToString(signatureDer, Base64.NO_WRAP));
                                pending.resolve(result);
                            } catch (KeyPermanentlyInvalidatedException | UserNotAuthenticatedException | UnrecoverableKeyException keyException) {
                                deleteKeystoreAlias(alias);
                                reject(pending, "DEVICE_LOCK_KEY_INVALIDATED", "A biometria deste aparelho mudou. Confirme com outro método para reativar.");
                            } catch (Exception signException) {
                                reject(pending, "DEVICE_LOCK_FAILED", "Não foi possível assinar a confirmação de identidade.");
                            }
                        }

                        @Override
                        public void onAuthenticationError(int errorCode, @NonNull CharSequence errString) {
                            PluginCall pending = takePendingCall(operationId);
                            if (pending == null) {
                                return;
                            }
                            if (errorCode == BiometricPrompt.ERROR_USER_CANCELED
                                || errorCode == BiometricPrompt.ERROR_NEGATIVE_BUTTON
                                || errorCode == BiometricPrompt.ERROR_CANCELED) {
                                reject(pending, "SIGN_IN_CANCELLED", "Confirmação cancelada.");
                            } else if (errorCode == BiometricPrompt.ERROR_LOCKOUT
                                || errorCode == BiometricPrompt.ERROR_LOCKOUT_PERMANENT) {
                                reject(pending, "DEVICE_LOCK_LOCKED_OUT", "Muitas tentativas. Use outro método ou tente mais tarde.");
                            } else {
                                reject(pending, "DEVICE_LOCK_FAILED", "Não foi possível confirmar sua identidade.");
                            }
                        }
                    }
                );

                BiometricPrompt.PromptInfo promptInfo = new BiometricPrompt.PromptInfo.Builder()
                    .setTitle(title.isEmpty() ? "Confirmar identidade" : title)
                    .setSubtitle(subtitle.isEmpty() ? "Use sua biometria ou PIN do aparelho para continuar no Sinorb" : subtitle)
                    .setAllowedAuthenticators(allowedDeviceLockAuthenticators())
                    .build();

                prompt.authenticate(promptInfo);
            } catch (Exception exception) {
                PluginCall pending = takePendingCall(operationId);
                if (pending != null) {
                    reject(pending, "DEVICE_LOCK_FAILED", "Não foi possível abrir a confirmação biométrica.");
                }
            }
        });
    }

    @PluginMethod
    public void deviceLockReset(PluginCall call) {
        String userId = call.getString("userId", "").trim();
        if (!userId.isEmpty()) {
            deleteKeystoreAlias(deviceLockAlias(userId));
        }
        JSObject result = new JSObject();
        result.put("reset", true);
        call.resolve(result);
    }

    private KeyStore loadAndroidKeyStore() throws Exception {
        KeyStore keyStore = KeyStore.getInstance(ANDROID_KEYSTORE);
        keyStore.load(null);
        return keyStore;
    }

    private void deleteKeystoreAlias(String alias) {
        try {
            KeyStore ks = loadAndroidKeyStore();
            if (ks.containsAlias(alias)) {
                ks.deleteEntry(alias);
            }
        } catch (Exception ignored) {
            // Melhor esforço ao limpar chave invalidada.
        }
    }

    private String deviceLockAlias(String userId) {
        String safe = userId.replaceAll("[^a-zA-Z0-9_-]", "");
        return "sgc_device_lock_v1_u" + safe;
    }

    private int allowedDeviceLockAuthenticators() {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.R) {
            return BiometricManager.Authenticators.BIOMETRIC_STRONG | BiometricManager.Authenticators.DEVICE_CREDENTIAL;
        }
        return BiometricManager.Authenticators.BIOMETRIC_WEAK | BiometricManager.Authenticators.DEVICE_CREDENTIAL;
    }

    private boolean isDeviceLockAvailable() {
        Context context = getContext();
        if (context == null) {
            return false;
        }
        KeyguardManager keyguard = (KeyguardManager) context.getSystemService(Context.KEYGUARD_SERVICE);
        if (keyguard == null || !keyguard.isDeviceSecure()) {
            return false;
        }
        return BiometricManager.from(context).canAuthenticate(allowedDeviceLockAuthenticators())
            == BiometricManager.BIOMETRIC_SUCCESS;
    }

    private String computeKeyId(byte[] spkiDer) throws Exception {
        byte[] digest = MessageDigest.getInstance("SHA-256").digest(spkiDer);
        StringBuilder hex = new StringBuilder(32);
        for (int i = 0; i < 16 && i < digest.length; i++) {
            hex.append(String.format("%02x", digest[i]));
        }
        return hex.toString();
    }

    private String friendlyDeviceName() {
        String manufacturer = Build.MANUFACTURER == null ? "" : Build.MANUFACTURER.trim();
        String model = Build.MODEL == null ? "" : Build.MODEL.trim();
        String combined = (manufacturer.isEmpty() || model.toLowerCase().startsWith(manufacturer.toLowerCase()))
            ? model
            : manufacturer + " " + model;
        if (combined.isEmpty()) {
            combined = "Dispositivo Android";
        }
        return combined.length() > 100 ? combined.substring(0, 100) : combined;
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
