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
            'buyer.reports.pdf',
            'buyer.reports.export',
            'buyer.billings.index',
            'buyer.billings.show',
            'buyer.billings.documents.store',
            'buyer.billings.document',
            'accounting.data.processes.documents.store',
            'accounting.processes.documents.download',
            'accounting.data.processes.documents.destroy',
            'accounting.data.processes.conferences.review',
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

    public function test_accounting_uploads_documents_and_buyer_portal_is_read_only_for_invoices(): void
    {
        $accountingController = File::get(app_path('Http/Controllers/Accounting/AccountingPortalController.php'));
        $accountingJs = File::get(resource_path('js/accounting-portal.js'));
        $accountingShow = File::get(resource_path('views/accounting/processes/show.blade.php'));
        $buyerController = File::get(app_path('Http/Controllers/Buyer/BuyerPortalController.php'));
        $billingShow = File::get(resource_path('views/buyer/billings/show.blade.php'));
        $authShow = File::get(resource_path('views/buyer/authorizations/show.blade.php'));

        self::assertStringContainsString('function storeDocument', $accountingController);
        self::assertStringContainsString('function downloadDocument', $accountingController);
        self::assertStringContainsString('function destroyDocument', $accountingController);
        self::assertStringContainsString('function reviewBuyerConference', $accountingController);
        self::assertStringContainsString('can_register_payment', $accountingController);
        self::assertStringContainsString('payment_url', $accountingController);
        self::assertStringContainsString('bank_accounts', $accountingController);
        self::assertStringContainsString('buyer.billing_document.uploaded', $accountingController);
        self::assertStringContainsString('OrganizationAuthorizedEmail', $accountingController);
        self::assertStringContainsString('buyer_conferences', $accountingController);

        self::assertStringContainsString('data-document-upload-url', $accountingShow);
        self::assertStringContainsString('acc-payment-modal', $accountingShow);
        self::assertStringContainsString('acc-send-buyer-modal', $accountingShow);
        self::assertStringContainsString('acc-attachment-preview-modal', $accountingShow);
        self::assertStringContainsString('data-accounting-doc-form', $accountingJs);
        self::assertStringContainsString('data-delete-accounting-doc', $accountingJs);
        self::assertStringContainsString('data-sgc-pdf', $accountingJs);
        self::assertStringContainsString('data-acc-open-payment', $accountingJs);
        self::assertStringContainsString('data-acc-conference-review', $accountingJs);
        self::assertStringContainsString('Conferências e relatos do comprador', $accountingJs);

        self::assertStringContainsString('ProductionDelivery::withoutGlobalScopes()', $buyerController);
        self::assertStringContainsString('$receipt->delivery_ids', $buyerController);
        self::assertStringContainsString('canRespondAuthorization', $buyerController);
        self::assertStringContainsString('function storeBillingDocument', $buyerController);
        self::assertStringContainsString('function exportReportPdf', $buyerController);
        self::assertStringContainsString('resolveReceiptPeriod', $buyerController);
        self::assertStringContainsString('orWhereHas(\'authorizationRounds\')', $buyerController);

        self::assertStringContainsString('buyer.billings.documents.store', $billingShow);
        self::assertStringContainsString('buyer-doc-upload-modal', $billingShow);
        self::assertStringContainsString('autoPeriodLabel', $billingShow);
        self::assertStringContainsString('Notas fiscais, comprovantes e documentos', $billingShow);
        self::assertStringContainsString('buyer-billing-authorize-modal', $billingShow);
        self::assertStringContainsString('buyer-billing-correction-modal', $billingShow);
        self::assertStringContainsString('buyer-doc-preview-modal', $billingShow);
        self::assertStringContainsString('data-sgc-pdf', $billingShow);
        self::assertStringContainsString('campo-modal-btn', $billingShow);

        $requestCreate = File::get(resource_path('views/buyer/request-create.blade.php'));
        self::assertStringContainsString('request_mode', $requestCreate);
        self::assertStringContainsString('customer_ids[]', $requestCreate);
        self::assertStringContainsString('Pedido agrupado', $requestCreate);
        self::assertStringContainsString('Individual por unidade', $requestCreate);

        $notificationsView = File::get(resource_path('views/buyer/notifications.blade.php'));
        self::assertStringContainsString('Não lidas', $notificationsView);
        self::assertStringContainsString('Faturamentos', $notificationsView);
        self::assertStringContainsString('Solicitações', $notificationsView);

        $reportPdfView = File::get(resource_path('views/buyer/pdf/distribution-report.blade.php'));
        self::assertStringContainsString('Relatório Completo de Distribuições', $reportPdfView);
        self::assertStringContainsString('by_product', $reportPdfView);
        self::assertStringContainsString('by_unit', $reportPdfView);
        self::assertStringContainsString('deliveries', $reportPdfView);

        $billingIndex = File::get(resource_path('views/buyer/billings/index.blade.php'));
        self::assertStringNotContainsString('envie documentos/notas para revisão', $billingIndex);
        self::assertStringNotContainsString('value="draft"', $billingIndex);
        self::assertStringContainsString('bp-stepper', $billingShow);
        self::assertStringContainsString('bp-dist-cards', $billingShow);
        self::assertStringContainsString('Somatória por produto', $billingShow);
        self::assertStringContainsString('Por unidade', $billingShow);
        self::assertStringContainsString('Entregas individuais', $billingShow);
        self::assertStringContainsString('buyer-conference-modal', $billingShow);
        self::assertStringNotContainsString('buyer-unit-auth-modal', $billingShow);
        self::assertStringNotContainsString('Autorizar unidade', $billingShow);
        self::assertStringContainsString('<x-campo-modal', $billingShow);
        self::assertStringNotContainsString('<dialog', $billingShow);
        self::assertStringContainsString('doc->name ?: ($doc->original_name', $billingShow);
        self::assertStringNotContainsString('$doc->title', $billingShow);

        $projectShow = File::get(resource_path('views/buyer/project-show.blade.php'));
        self::assertStringNotContainsString('proj-unit-auth-modal', $projectShow);
        self::assertStringNotContainsString('unidades-recebedoras', $projectShow);
        self::assertStringNotContainsString('Autorizar unidade', $projectShow);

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

    public function test_buyer_request_notifications_cutoff_forwarding_and_hub_alerts(): void
    {
        foreach ([
            'delivery.buyer-requests.index',
            'delivery.buyer-requests.show',
            'delivery.buyer-requests.forward',
            'delivery.buyer-requests.workflow',
        ] as $routeName) {
            self::assertTrue(Route::has($routeName), "Rota ausente: {$routeName}");
        }

        self::assertSame('high', NotificationEventCatalog::get('buyer_request.created')['priority']);
        self::assertNotNull(NotificationEventCatalog::get('buyer_request.forwarded'));
        self::assertNotNull(NotificationEventCatalog::get('buyer_request.updated'));

        $deliveryNav = collect(PortalNavigation::make('delivery', 'dashboard', 'org-teste')['items'])->keyBy('key');
        self::assertTrue($deliveryNav->has('requests'));

        $buyerController = File::get(app_path('Http/Controllers/Buyer/BuyerPortalController.php'));
        self::assertStringContainsString('delivery.buyer-requests.show', $buyerController);
        self::assertStringNotContainsString("route('delivery.projects.show'", $buyerController);

        $fulfillment = File::get(app_path('Services/BuyerRequestFulfillmentService.php'));
        self::assertStringContainsString('function distributedQuantityForRequest', $fulfillment);
        self::assertStringContainsString("where('created_at', '>=', \$cutoffAt)", $fulfillment);
        self::assertStringContainsString("'progress_percent'", $fulfillment);

        $requestShow = File::get(resource_path('views/buyer/request-show.blade.php'));
        self::assertStringNotContainsString("@if(session('success'))", $requestShow);
        self::assertStringContainsString('progress_percent', $requestShow);

        $hubView = File::get(resource_path('views/hub.blade.php'));
        $hubActivity = File::get(app_path('Services/HubActivity.php'));
        self::assertStringContainsString('data-home-operational-alerts', $hubView);
        self::assertStringContainsString('function operationalAlerts', $hubActivity);
    }

    public function test_buyer_request_allocations_cancel_and_member_opportunities(): void
    {
        foreach ([
            'buyer.requests.cancel',
            'delivery.buyer-requests.toggle-members',
            'delivery.buyer-requests.allocations.store',
            'delivery.buyer-requests.allocations.review',
            'delivery.buyer-requests.confirm-delivery',
            'associate.opportunities.index',
            'associate.opportunities.claim',
            'associate.opportunities.update',
            'associate.opportunities.negotiate',
            'associate.opportunities.negotiation.respond',
        ] as $routeName) {
            self::assertTrue(Route::has($routeName), "Rota ausente: {$routeName}");
        }

        foreach ([
            'buyer_request.cancelled',
            'buyer_request.opened_for_members',
            'buyer_request.allocation_assigned',
            'buyer_request.member_claimed',
            'buyer_request.allocation_reviewed',
            'buyer_request.negotiation_sent',
        ] as $eventKey) {
            self::assertNotNull(NotificationEventCatalog::get($eventKey), "Evento ausente: {$eventKey}");
        }
    }
}
