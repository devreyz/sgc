<?php

namespace Tests\Feature;

use App\Models\BuyerProjectLimitRequest;
use App\Support\NotificationEventCatalog;
use App\Support\PortalNavigation;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class BuyerOrganizationPortalTest extends TestCase
{
    public function test_buyer_portal_routes_and_navigation_are_registered(): void
    {
        foreach ([
            'buyer.dashboard',
            'buyer.projects',
            'buyer.projects.show',
            'buyer.limit-requests.store',
            'buyer.requests.create',
            'buyer.requests.store',
            'buyer.requests.show',
            'buyer.reports.distribution',
            'buyer.reports.export',
            'buyer.billings.index',
            'buyer.billings.show',
            'buyer.billings.document',
            'buyer.billings.documents.store',
            'buyer.unit-authorizations.store',
            'buyer.unit-authorizations.revoke',
            'buyer.conferences.store',
            'buyer.unit-checkin.show',
            'buyer.unit-checkin.store',
            'buyer.notifications.index',
            'buyer.notifications.read',
            'buyer.notifications.read-all',
            'delivery.buyer-limit-requests.index',
            'delivery.buyer-limit-requests.review',
            'delivery.buyer-limit-requests.permission',
            'delivery.buyer-conferences.review',
        ] as $routeName) {
            self::assertTrue(Route::has($routeName), "Rota ausente: {$routeName}");
        }

        $nav = collect(PortalNavigation::make('buyer', 'dashboard', 'org-teste')['items'])->keyBy('key');
        self::assertTrue($nav->has('billings'));
        self::assertTrue($nav->has('notifications'));
        self::assertTrue($nav->has('authorizations'));
    }

    public function test_buyer_notification_events_and_limit_request_model_states(): void
    {
        self::assertNotNull(NotificationEventCatalog::get('buyer.limit_request.created'));
        self::assertNotNull(NotificationEventCatalog::get('buyer.limit_request.reviewed'));
        self::assertNotNull(NotificationEventCatalog::get('buyer.billing.issued'));
        self::assertNotNull(NotificationEventCatalog::get('buyer.billing_document.uploaded'));
        self::assertNotNull(NotificationEventCatalog::get('buyer.delivery_conference.submitted'));
        self::assertNotNull(NotificationEventCatalog::get('buyer.delivery_conference.reviewed'));

        $pending = new BuyerProjectLimitRequest(['status' => BuyerProjectLimitRequest::STATUS_PENDING]);
        $approved = new BuyerProjectLimitRequest(['status' => BuyerProjectLimitRequest::STATUS_APPROVED]);
        $rejected = new BuyerProjectLimitRequest(['status' => BuyerProjectLimitRequest::STATUS_REJECTED]);

        self::assertSame('Aguardando aprovação', $pending->statusLabel());
        self::assertSame('Aprovada', $approved->statusLabel());
        self::assertSame('Recusada', $rejected->statusLabel());
    }

    public function test_buyer_billing_resolves_distributions_supports_document_upload_and_uses_campo_modals(): void
    {
        $buyerController = File::get(app_path('Http/Controllers/Buyer/BuyerPortalController.php'));
        $billingShow = File::get(resource_path('views/buyer/billings/show.blade.php'));
        $authShow = File::get(resource_path('views/buyer/authorizations/show.blade.php'));

        self::assertStringContainsString('ProductionDelivery::withoutGlobalScopes()', $buyerController);
        self::assertStringContainsString('$receipt->delivery_ids', $buyerController);
        self::assertStringContainsString('function storeBillingDocument', $buyerController);
        self::assertStringContainsString('buyer.billing_document.uploaded', $buyerController);

        self::assertStringContainsString('buyer.billings.documents.store', $billingShow);
        self::assertStringContainsString('bp-stepper', $billingShow);
        self::assertStringContainsString('bp-dist-cards', $billingShow);
        self::assertStringContainsString('Somatória por produto', $billingShow);
        self::assertStringContainsString('Por unidade', $billingShow);
        self::assertStringContainsString('Entregas individuais', $billingShow);
        self::assertStringContainsString('buyer-conference-modal', $billingShow);
        self::assertStringContainsString('buyer-unit-auth-modal', $billingShow);
        self::assertStringContainsString('<x-campo-modal', $billingShow);
        self::assertStringNotContainsString('<dialog', $billingShow);
        self::assertStringContainsString('doc->name ?: ($doc->original_name', $billingShow);
        self::assertStringNotContainsString('$doc->title', $billingShow);

        self::assertStringContainsString("@include('buyer._campo')", $authShow);
        self::assertStringContainsString('<x-campo-modal', $authShow);
        self::assertStringNotContainsString('<dialog', $authShow);
        self::assertStringNotContainsString('backdrop-filter:blur', $authShow);
        self::assertStringNotContainsString('backdrop-filter: blur', $authShow);

        $migration = File::get(database_path('migrations/2026_12_30_000003_create_buyer_delivery_conferences_tables.php'));
        preg_match_all("/'(bua_[^']+|bdc_[^']+)'/", $migration, $matches);
        self::assertNotEmpty($matches[1]);
        foreach ($matches[1] as $indexName) {
            self::assertLessThanOrEqual(64, strlen($indexName), "Nome de índice excede 64 chars: {$indexName}");
        }
    }

    public function test_buyer_limit_approval_requires_explicit_permission_and_transaction(): void
    {
        $buyerController = File::get(app_path('Http/Controllers/Buyer/BuyerPortalController.php'));
        $approvalController = File::get(app_path('Http/Controllers/Delivery/BuyerLimitApprovalController.php'));

        self::assertStringContainsString('allow_buyer_limit_config', $buyerController);
        self::assertStringContainsString('OrganizationAuthorizedEmail', $buyerController);
        self::assertStringContainsString('buyer.limit_request.created', $buyerController);
        self::assertStringContainsString('lockForUpdate()', $approvalController);
        self::assertStringContainsString('buyer.limit_request.reviewed', $approvalController);
        self::assertStringContainsString('409', $approvalController);
    }

    public function test_buyer_request_units_products_fallback_and_custom_controls_swipe_and_shield(): void
    {
        $buyerController = File::get(app_path('Http/Controllers/Buyer/BuyerPortalController.php'));
        $controlsJs = File::get(resource_path('js/campo-ui-controls.js'));
        $controlsCss = File::get(resource_path('css/campo-ui-controls.css'));

        self::assertStringContainsString('Customer::withoutGlobalScopes()', $buyerController);
        self::assertStringContainsString('$orgCustomers', $buyerController);
        self::assertStringContainsString('$projectHasDemands', $buyerController);

        self::assertStringContainsString('installClickShield', $controlsJs);
        self::assertStringContainsString('bindCalendarSwipe', $controlsJs);
        self::assertStringContainsString('touch-action: none;', $controlsCss);
        self::assertStringContainsString('sgcCalSlideFromRight', $controlsCss);
    }

    public function test_apk_csv_export_native_and_js_bridge_are_configured(): void
    {
        $plugin = File::get(base_path('android/app/src/main/java/br/rzin/sgc/NativeDocumentPlugin.java'));
        $store = File::get(base_path('android/app/src/main/java/br/rzin/sgc/DownloadedFilesStore.java'));
        $main = File::get(base_path('android/app/src/main/java/br/rzin/sgc/MainActivity.java'));
        $appJs = File::get(resource_path('js/app.js'));

        self::assertStringContainsString('public void saveAndOpenFile', $plugin);
        self::assertStringContainsString('public void shareFile', $plugin);
        self::assertStringContainsString('static SavedFile saveFile(', $store);
        self::assertStringContainsString('text/csv', $store);
        self::assertStringContainsString('setDownloadListener', $main);
        self::assertStringContainsString('async saveFile(', $appJs);
        self::assertStringContainsString('async fetchFile(', $appJs);
        self::assertStringContainsString('data-sgc-export', $appJs);
    }
}
