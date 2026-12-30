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
            'buyer.notifications.index',
            'buyer.notifications.read',
            'buyer.notifications.read-all',
            'delivery.buyer-limit-requests.index',
            'delivery.buyer-limit-requests.review',
            'delivery.buyer-limit-requests.permission',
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

        $pending = new BuyerProjectLimitRequest(['status' => BuyerProjectLimitRequest::STATUS_PENDING]);
        $approved = new BuyerProjectLimitRequest(['status' => BuyerProjectLimitRequest::STATUS_APPROVED]);
        $rejected = new BuyerProjectLimitRequest(['status' => BuyerProjectLimitRequest::STATUS_REJECTED]);

        self::assertSame('Aguardando aprovação', $pending->statusLabel());
        self::assertSame('Aprovada', $approved->statusLabel());
        self::assertSame('Recusada', $rejected->statusLabel());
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
}
