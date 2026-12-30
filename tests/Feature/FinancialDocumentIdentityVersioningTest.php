<?php

namespace Tests\Feature;

use App\Models\AssociateReceipt;
use App\Services\FinancialDocumentIdentityService;
use App\Services\FinancialDocumentPaymentService;
use App\Services\FinancialDocumentPresenter;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class FinancialDocumentIdentityVersioningTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('financial_document_identities');
        Schema::dropIfExists('associate_receipts');

        Schema::create('associate_receipts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('sales_project_id');
            $table->unsignedBigInteger('associate_id');
            $table->unsignedSmallInteger('receipt_year');
            $table->unsignedInteger('receipt_number');
            $table->string('receipt_label')->nullable();
            $table->date('issued_at')->nullable();
            $table->date('from_date')->nullable();
            $table->date('to_date')->nullable();
            $table->text('notes')->nullable();
            $table->json('report_annotations')->nullable();
            $table->string('report_annotations_position', 10)->default('after');
            $table->json('delivery_ids')->nullable();
            $table->string('status')->nullable();
            $table->decimal('total_gross', 14, 4)->default(0);
            $table->decimal('total_fees', 14, 4)->default(0);
            $table->decimal('total_net', 14, 4)->default(0);
            $table->json('fee_snapshot')->nullable();
            $table->decimal('amount_paid', 14, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('financial_document_identities', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->uuid('public_id')->unique();
            $table->string('reference_code', 24)->unique();
            $table->unsignedInteger('revision')->default(1);
            $table->char('document_hash', 64)->nullable();
            $table->json('document_snapshot')->nullable();
            $table->string('documentable_type');
            $table->unsignedBigInteger('documentable_id');
            $table->timestamp('invalidated_at')->nullable();
            $table->unsignedBigInteger('invalidated_by')->nullable();
            $table->string('invalidation_reason', 255)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->unique(['documentable_type', 'documentable_id', 'revision']);
        });

        DB::table('associate_receipts')->insert([
            'id' => 10,
            'tenant_id' => 1,
            'sales_project_id' => 20,
            'associate_id' => 30,
            'receipt_year' => 2026,
            'receipt_number' => 8,
            'issued_at' => '2026-10-02',
            'delivery_ids' => json_encode([100, 101]),
            'status' => 'pending_payment',
            'total_gross' => 500,
            'total_fees' => 25,
            'total_net' => 475,
            'fee_snapshot' => json_encode([]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_changed_document_gets_a_new_qr_and_the_printed_version_stays_obsolete(): void
    {
        $service = app(FinancialDocumentIdentityService::class);
        $receipt = AssociateReceipt::withoutGlobalScopes()->findOrFail(10);
        $printed = $service->ensure($receipt);

        $receipt->forceFill(['total_net' => 450])->saveQuietly();
        $receipt->refresh();

        self::assertFalse($service->isCurrent($printed->setRelation('documentable', $receipt)));

        $replacement = $service->ensure($receipt);
        $printed->refresh();

        self::assertNotSame($printed->public_id, $replacement->public_id);
        self::assertSame(1, $printed->revision);
        self::assertSame(2, $replacement->revision);
        self::assertNotNull($printed->invalidated_at);
        self::assertNull($replacement->invalidated_at);

        $printed->setRelation('documentable', $receipt);
        $printed->setRelation('checks', new Collection);
        $receipt->setRelation('project', null);
        $view = (new FinancialDocumentPresenter(app(FinancialDocumentPaymentService::class), $service))
            ->present($printed, null);

        self::assertFalse($view['is_current']);
        self::assertSame('obsolete', $view['technical_status']);
        self::assertSame([], $view['actions']);
    }

    public function test_reprinting_equal_material_data_preserves_the_same_qr(): void
    {
        $service = app(FinancialDocumentIdentityService::class);
        $receipt = AssociateReceipt::withoutGlobalScopes()->findOrFail(10);
        $printed = $service->ensure($receipt);
        $reprinted = $service->ensure($receipt->fresh());

        self::assertSame($printed->public_id, $reprinted->public_id);
        self::assertSame(1, $reprinted->revision);
        self::assertNull($printed->fresh()->invalidated_at);
        self::assertTrue($service->isCurrent($reprinted->setRelation('documentable', $receipt)));
    }

    public function test_first_qr_uses_persisted_values_and_accepts_the_legacy_empty_annotation_default(): void
    {
        $service = app(FinancialDocumentIdentityService::class);
        $receipt = AssociateReceipt::withoutGlobalScopes()->findOrFail(10);
        $receipt->offsetUnset('report_annotations_position');
        $printed = $service->ensure($receipt);
        $stored = $receipt->fresh();

        self::assertSame('after', $printed->document_snapshot['fields']['report_annotations_position']);
        self::assertTrue($service->isCurrent($printed->setRelation('documentable', $stored)));

        $snapshot = $printed->document_snapshot;
        $snapshot['fields']['report_annotations_position'] = null;
        $printed->forceFill([
            'document_snapshot' => $snapshot,
            'document_hash' => hash('sha256', json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)),
        ])->save();

        self::assertTrue($service->isCurrent($printed));
        self::assertSame($printed->public_id, $service->ensure($stored)->public_id);
        self::assertDatabaseCount('financial_document_identities', 1);
    }

    public function test_unfrozen_shell_identity_is_upgraded_in_place_and_visual_keys_do_not_invalidate(): void
    {
        $service = app(FinancialDocumentIdentityService::class);
        $receipt = AssociateReceipt::withoutGlobalScopes()->findOrFail(10);

        // Simula identidade Revisão 1 criada antes de freezeReceipt() (casca zerada)
        $shellFields = [
            'sales_project_id' => 20,
            'associate_id' => 30,
            'receipt_year' => 2026,
            'receipt_number' => 8,
            'receipt_label' => null,
            'issued_at' => '2026-10-02T00:00:00+00:00',
            'from_date' => null,
            'to_date' => null,
            'notes' => null,
            'report_annotations' => null,
            'report_annotations_position' => 'after',
            'delivery_ids' => [100, 101],
            'total_gross' => 0,
            'total_fees' => 0,
            'total_net' => 0,
            'fee_snapshot' => null,
        ];
        $shellSnapshot = [
            'type' => $receipt->getMorphClass(),
            'id' => 10,
            'tenant_id' => 1,
            'fields' => $shellFields,
        ];
        $shellHash = hash('sha256', json_encode($shellSnapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        DB::table('financial_document_identities')->insert([
            'tenant_id' => 1,
            'public_id' => '11111111-1111-4111-8111-111111111111',
            'reference_code' => 'CP-SHELL0000001',
            'revision' => 1,
            'document_hash' => $shellHash,
            'document_snapshot' => json_encode($shellSnapshot),
            'documentable_type' => $receipt->getMorphClass(),
            'documentable_id' => 10,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Ao congelar/assegurar novamente, deve atualizar a Revisão 1 no lugar sem invalidar o QR
        $upgraded = $service->ensure($receipt->fresh());
        self::assertSame('11111111-1111-4111-8111-111111111111', $upgraded->public_id);
        self::assertSame(1, $upgraded->revision);
        self::assertNull($upgraded->invalidated_at);
        self::assertDatabaseCount('financial_document_identities', 1);

        // Alteração apenas de metadados visuais do PDF não deve invalidar o comprovante
        $withVisual = $upgraded->document_snapshot;
        $withVisual['design_version'] = 'v2-campo';
        $withVisual['visible_columns'] = ['product', 'qty'];
        $upgraded->forceFill([
            'document_snapshot' => $withVisual,
            'document_hash' => hash('sha256', json_encode($withVisual, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)),
        ])->save();

        self::assertTrue($service->isCurrent($upgraded->fresh()->setRelation('documentable', $receipt->fresh())));
    }

    public function test_distribution_change_is_material_and_creates_a_new_qr(): void
    {
        $service = app(FinancialDocumentIdentityService::class);
        $receipt = AssociateReceipt::withoutGlobalScopes()->findOrFail(10);
        $printed = $service->ensure($receipt);

        $receipt->forceFill(['delivery_ids' => [100, 101, 102]])->saveQuietly();
        $replacement = $service->ensure($receipt->fresh());

        self::assertNotSame($printed->public_id, $replacement->public_id);
        self::assertSame(2, $replacement->revision);
        self::assertNotNull($printed->fresh()->invalidated_at);
    }

    public function test_old_qr_is_accepted_as_equivalent_when_material_content_returns_to_original_state(): void
    {
        $service = app(FinancialDocumentIdentityService::class);
        $receipt = AssociateReceipt::withoutGlobalScopes()->findOrFail(10);
        $original = $service->ensure($receipt);

        $receipt->forceFill(['total_net' => 450])->saveQuietly();
        $changed = $service->ensure($receipt->fresh());

        $receipt->forceFill(['total_net' => 475])->saveQuietly();
        $current = $service->ensure($receipt->fresh());

        $document = $receipt->fresh();
        $original->refresh()->setRelation('documentable', $document);
        $changed->refresh()->setRelation('documentable', $document);

        self::assertSame(3, $current->revision);
        self::assertTrue($service->isEquivalentToCurrent($original));
        self::assertSame($current->id, $service->equivalentCurrentIdentity($original)?->id);
        self::assertFalse($service->isEquivalentToCurrent($changed));

        $original->setRelation('checks', new Collection);
        $document->setRelation('project', null);
        $view = (new FinancialDocumentPresenter(app(FinancialDocumentPaymentService::class), $service))
            ->present($original, null);

        self::assertFalse($view['is_current']);
        self::assertTrue($view['is_equivalent_to_current']);
        self::assertSame('pending_payment', $view['technical_status']);
        self::assertSame([], $view['actions']);
    }

    public function test_empty_annotation_position_added_by_a_migration_does_not_break_equivalence(): void
    {
        $service = app(FinancialDocumentIdentityService::class);
        $receipt = AssociateReceipt::withoutGlobalScopes()->findOrFail(10);
        $legacy = $service->ensure($receipt);
        $legacySnapshot = $legacy->document_snapshot;
        unset(
            $legacySnapshot['fields']['report_annotations'],
            $legacySnapshot['fields']['report_annotations_position'],
        );
        $legacy->forceFill(['document_snapshot' => $legacySnapshot])->save();

        $receipt->forceFill(['total_net' => 450])->saveQuietly();
        $service->ensure($receipt->fresh());
        $receipt->forceFill(['total_net' => 475])->saveQuietly();
        $current = $service->ensure($receipt->fresh());
        $legacy->refresh()->setRelation('documentable', $receipt->fresh());

        self::assertSame(3, $current->revision);
        self::assertSame($current->id, $service->actionableIdentity($legacy)?->id);
    }

    public function test_manually_invalidated_qr_is_never_accepted_as_equivalent(): void
    {
        $service = app(FinancialDocumentIdentityService::class);
        $receipt = AssociateReceipt::withoutGlobalScopes()->findOrFail(10);
        $cancelled = $service->ensure($receipt);

        $service->invalidateDocument($receipt, 'Comprovante cancelado pelo tesoureiro.');
        $current = $service->ensure($receipt->fresh());
        $cancelled->refresh()->setRelation('documentable', $receipt->fresh());

        self::assertSame(2, $current->revision);
        self::assertFalse($service->isEquivalentToCurrent($cancelled));
    }

    public function test_cancelled_document_never_accepts_a_historical_qr_as_equivalent(): void
    {
        $service = app(FinancialDocumentIdentityService::class);
        $receipt = AssociateReceipt::withoutGlobalScopes()->findOrFail(10);
        $original = $service->ensure($receipt);

        $receipt->forceFill(['total_net' => 450])->saveQuietly();
        $service->ensure($receipt->fresh());
        $receipt->forceFill(['total_net' => 475])->saveQuietly();
        $service->ensure($receipt->fresh());

        $receipt->forceFill(['status' => 'cancelled'])->saveQuietly();
        $original->refresh()->setRelation('documentable', $receipt->fresh());

        self::assertFalse($service->isEquivalentToCurrent($original));
    }

    public function test_visual_age_and_renderer_changes_never_rotate_the_qr_identity(): void
    {
        config([
            'documents.automatic_refresh_on_view' => true,
            'documents.refresh_after_months' => 3,
            'documents.renderer_version' => '2026.10.02',
        ]);

        $service = app(FinancialDocumentIdentityService::class);
        $receipt = AssociateReceipt::withoutGlobalScopes()->findOrFail(10);
        $printed = $service->ensure($receipt);
        DB::table('financial_document_identities')->where('id', $printed->id)
            ->update(['created_at' => now()->subYear()]);
        config(['documents.renderer_version' => '2027.01.01']);

        $afterVisualPolicyChange = $service->ensure($receipt);

        self::assertSame($printed->public_id, $afterVisualPolicyChange->public_id);
        self::assertSame(1, $afterVisualPolicyChange->revision);
        self::assertNull($afterVisualPolicyChange->invalidated_at);
        self::assertDatabaseCount('financial_document_identities', 1);
    }

    public function test_legacy_visual_version_hash_is_repaired_without_rotating_the_qr(): void
    {
        $service = app(FinancialDocumentIdentityService::class);
        $receipt = AssociateReceipt::withoutGlobalScopes()->findOrFail(10);
        $printed = $service->ensure($receipt);
        $legacySnapshot = $printed->document_snapshot;
        $legacySnapshot['renderer_version'] = 'layout-antigo';
        ksort($legacySnapshot);
        $printed->forceFill([
            'document_snapshot' => $legacySnapshot,
            'document_hash' => hash('sha256', json_encode($legacySnapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)),
        ])->save();

        $repaired = $service->ensure($receipt);

        self::assertSame($printed->public_id, $repaired->public_id);
        self::assertSame(1, $repaired->revision);
        self::assertArrayNotHasKey('renderer_version', $repaired->document_snapshot);
        self::assertNull($repaired->invalidated_at);
    }

    public function test_viewing_or_refreshing_with_legacy_formatting_timezone_or_missing_empty_fields_preserves_revision_one(): void
    {
        $service = app(FinancialDocumentIdentityService::class);
        $receipt = AssociateReceipt::withoutGlobalScopes()->findOrFail(10);
        $receipt->forceFill([
            'fee_snapshot' => [
                'fees' => [],
                'total_fee' => '25.0000',
            ],
        ])->saveQuietly();

        $legacySnapshot = [
            'type' => $receipt->getMorphClass(),
            'id' => 10,
            'tenant_id' => 1,
            'fields' => [
                'sales_project_id' => 20,
                'associate_id' => 30,
                'receipt_year' => 2026,
                'receipt_number' => 8,
                'issued_at' => '2026-10-02T00:00:00-03:00',
                'delivery_ids' => ['100', '101'],
                'total_gross' => '500',
                'total_fees' => '25',
                'total_net' => '475',
                'fee_snapshot' => [
                    'fees' => [],
                    'total_fee' => '25',
                    'rounding' => 'half_up',
                    'fee_source' => 'legacy',
                ],
            ],
        ];
        $legacyHash = hash('sha256', json_encode($legacySnapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        DB::table('financial_document_identities')->insert([
            'tenant_id' => 1,
            'public_id' => '22222222-2222-4222-8222-222222222222',
            'reference_code' => 'CP-LEGACY000002',
            'revision' => 1,
            'document_hash' => $legacyHash,
            'document_snapshot' => json_encode($legacySnapshot),
            'documentable_type' => $receipt->getMorphClass(),
            'documentable_id' => 10,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $freshReceipt = $receipt->fresh();
        $identity = \App\Models\FinancialDocumentIdentity::withoutGlobalScopes()
            ->where('public_id', '22222222-2222-4222-8222-222222222222')
            ->firstOrFail();
        $identity->setRelation('documentable', $freshReceipt);

        self::assertTrue($service->isCurrent($identity));

        $repaired = $service->ensure($freshReceipt);

        self::assertSame('22222222-2222-4222-8222-222222222222', $repaired->public_id);
        self::assertSame(1, $repaired->revision);
        self::assertNull($repaired->invalidated_at);
        self::assertDatabaseCount('financial_document_identities', 1);
    }
}
