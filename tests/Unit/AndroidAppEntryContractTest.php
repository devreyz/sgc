<?php

namespace Tests\Unit;

use Tests\TestCase;

class AndroidAppEntryContractTest extends TestCase
{
    public function test_android_first_launch_uses_onboarding_and_then_opens_login(): void
    {
        $activity = file_get_contents(base_path('android/app/src/main/java/br/rzin/sgc/MainActivity.java'));
        $onboarding = file_get_contents(base_path('android/app/src/main/assets/onboarding.html'));

        self::assertStringContainsString('onboarding_complete', $activity);
        self::assertStringContainsString('file:///android_asset/onboarding.html', $activity);
        self::assertStringContainsString('https://sgc.rzin.com.br/app', $activity);
        self::assertStringContainsString('sgc://onboarding-complete', $onboarding);
    }

    public function test_app_user_agent_never_receives_the_public_welcome_view(): void
    {
        $response = $this->withHeader(
            'User-Agent',
            'Mozilla/5.0 SGCAndroid/1.0'
        )->get(route('home'));

        $response->assertOk()
            ->assertSee('data-app-entry', false)
            ->assertSee('Entrar no Sinorb')
            ->assertDontSee('Gestão cooperativa com clareza');
    }

    public function test_regular_browser_still_receives_the_public_landing_page(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Gestão cooperativa com clareza')
            ->assertDontSee('data-app-entry', false)
            ->assertDontSee('Sinorb · Aplicativo');
    }

    public function test_android_registers_an_internal_pdf_viewer_and_download_action(): void
    {
        $activity = file_get_contents(base_path('android/app/src/main/java/br/rzin/sgc/MainActivity.java'));
        $documentPlugin = file_get_contents(base_path('android/app/src/main/java/br/rzin/sgc/NativeDocumentPlugin.java'));
        $viewer = file_get_contents(base_path('android/app/src/main/java/br/rzin/sgc/PdfViewerActivity.java'));

        self::assertStringContainsString('registerPlugin(NativeDocumentPlugin.class)', $activity);
        self::assertStringContainsString('openPdf', $documentPlugin);
        self::assertStringContainsString('downloadPdf', $documentPlugin);
        self::assertStringContainsString('PdfRenderer', $viewer);
        self::assertStringContainsString('Baixar', $viewer);
    }

    public function test_android_pdf_viewer_respects_safe_area_and_exposes_complete_actions(): void
    {
        $viewer = file_get_contents(base_path('android/app/src/main/java/br/rzin/sgc/PdfViewerActivity.java'));
        $plugin = file_get_contents(base_path('android/app/src/main/java/br/rzin/sgc/NativeDocumentPlugin.java'));
        $zoom = file_get_contents(base_path('android/app/src/main/java/br/rzin/sgc/PdfScrollView.java'));

        self::assertStringContainsString('WindowInsetsCompat.Type.systemBars()', $viewer);
        self::assertStringContainsString('sharePdf()', $viewer);
        self::assertStringContainsString('printPdf()', $viewer);
        self::assertStringContainsString('EXTRA_RELATIVE_PATH', $viewer);
        self::assertStringContainsString('safeRelativePath', $plugin);
        self::assertStringContainsString('ScaleGestureDetector', $zoom);
        self::assertStringContainsString('onTouchEvent', $zoom);
        self::assertStringContainsString('EXTRA_ORIGIN', $viewer);
        self::assertStringContainsString('Disponível no Google Drive', $viewer);
        self::assertStringContainsString('ic_pdf_download', $viewer);
        self::assertStringContainsString('anchorContentX', $zoom);
        self::assertStringContainsString('scrollBy(Math.round(distanceX), Math.round(distanceY))', $zoom);
        self::assertStringContainsString('EXTRA_ORIGIN', $plugin);
        self::assertStringContainsString('PdfScrollView', $viewer);
        self::assertStringContainsString('setZoomListener', $viewer);
        self::assertStringContainsString('renderVisibleQuality', $viewer);
        self::assertStringContainsString('target.view.setImageBitmap', $viewer);
    }

    public function test_filament_panel_loads_native_push_registration_runtime(): void
    {
        $provider = file_get_contents(base_path('app/Providers/Filament/AdminPanelProvider.php'));
        $runtime = file_get_contents(base_path('resources/views/filament/partials/native-runtime.blade.php'));

        self::assertStringContainsString("'panels::body.end'", $provider);
        self::assertStringContainsString('nativePushStoreUrl', $runtime);
        self::assertStringContainsString("@vite('resources/js/app.js')", $runtime);
    }

    public function test_filament_livewire_pdf_downloads_use_the_universal_viewer(): void
    {
        $runtime = file_get_contents(resource_path('js/app.js'));

        self::assertStringContainsString('installLivewirePdfDownloadBridge', $runtime);
        self::assertStringContainsString("this.href.startsWith('blob:')", $runtime);
        self::assertStringContainsString('sgcDirectDownload', $runtime);
        self::assertStringContainsString('window.SgcDocuments.openPdf', $runtime);
    }

    public function test_native_navigation_uses_an_immediate_loading_transition(): void
    {
        $activity = file_get_contents(base_path('android/app/src/main/java/br/rzin/sgc/MainActivity.java'));
        $plugin = file_get_contents(base_path('android/app/src/main/java/br/rzin/sgc/NativeNavigationPlugin.java'));
        $runtime = file_get_contents(resource_path('js/app.js'));

        self::assertStringContainsString('registerPlugin(NativeNavigationPlugin.class)', $activity);
        self::assertStringContainsString('showNavigationLoading', $activity);
        self::assertStringContainsString('hideNavigationLoading', $activity);
        self::assertStringContainsString('NativeNavigation', $plugin);
        self::assertStringContainsString('showNavigationLoading', $runtime);
        self::assertStringContainsString('x-sgc-document-title', $runtime);
    }

    public function test_native_runtime_reconciles_the_current_fcm_token_after_reinstall(): void
    {
        $nativeAuth = file_get_contents(base_path('android/app/src/main/java/br/rzin/sgc/NativeAuthPlugin.java'));
        $pushRuntime = file_get_contents(base_path('resources/js/pwa-notifications.js'));

        self::assertStringContainsString('FirebaseMessaging.getInstance().getToken()', $nativeAuth);
        self::assertStringContainsString('getFcmToken', $pushRuntime);
        self::assertStringContainsString('token_reconciliation', $pushRuntime);
        self::assertStringContainsString('nativeTokenAlreadyBoundForSession()', $pushRuntime);
        self::assertStringContainsString('nativePushBindingScope', $pushRuntime);
    }

    public function test_android_notification_channels_keep_legacy_support_and_handle_cold_start_routes(): void
    {
        $activity = file_get_contents(base_path('android/app/src/main/java/br/rzin/sgc/MainActivity.java'));
        $manifest = file_get_contents(base_path('android/app/src/main/AndroidManifest.xml'));
        $pushRuntime = file_get_contents(base_path('resources/js/pwa-notifications.js'));
        $catalog = file_get_contents(app_path('Support/NotificationEventCatalog.php'));
        $fcmJob = file_get_contents(app_path('Jobs/SendFcmNotification.php'));
        $sounds = file_get_contents(base_path('android/app/src/main/java/br/rzin/sgc/NotificationSoundsPlugin.java'));

        foreach (['general_high_v2', 'operations_high_v2', 'documents_high_v2', 'financial_high_v2'] as $channel) {
            self::assertStringContainsString($channel, $sounds);
            self::assertStringContainsString($channel, $catalog);
        }

        foreach (['notification', 'message', 'payment', 'reminder', 'update', 'warning', 'delivery', 'announcement', 'scan', 'error', 'sync'] as $type) {
            self::assertStringContainsString("R.raw.sinorb_{$type}", $sounds);
            self::assertFileExists(base_path("android/app/src/main/res/raw/sinorb_{$type}.ogg"));
            self::assertFileExists(public_path("sounds/sinorb_{$type}.ogg"));
        }

        self::assertStringContainsString('sinorb_notification_v1', $manifest);
        self::assertStringContainsString('NotificationSoundsPlugin.createChannels(this)', $activity);
        self::assertStringNotContainsString('PushNotifications.createChannel', $pushRuntime);
        self::assertStringContainsString('NotificationManager.IMPORTANCE_HIGH', $sounds);
        self::assertStringContainsString('manager::deleteNotificationChannel', $sounds);
        self::assertStringNotContainsString('createHighPriorityNotificationChannels', $activity);
        self::assertStringContainsString('version_compare($appVersion', $fcmJob);
        self::assertStringContainsString('NotificationManager.IMPORTANCE_DEFAULT', $sounds);
        self::assertStringContainsString('openNotificationRoute(webView, getIntent())', $activity);
        self::assertStringContainsString('onNewIntent(Intent intent)', $activity);
    }
}
