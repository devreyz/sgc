<?php

namespace App\Mcp\Tools;

use App\Mcp\McpContext;
use App\Models\Associate;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\Product;
use App\Models\ProjectAssociate;
use App\Models\SalesProject;
use App\Services\DotAssistant\IntentResolver;
use App\Services\ProjectDistributionCustomerService;
use App\Services\TenantIdentityService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class McpLookup
{
    public static function assertTenant(McpContext $context, int $expectedTenantId): void
    {
        if ($expectedTenantId !== (int) $context->tenant->id) {
            throw ValidationException::withMessages([
                'expected_tenant_id' => "Organização divergente! Este token está conectado a \"{$context->tenant->name}\" (ID {$context->tenant->id}), mas foi informado ID {$expectedTenantId}.",
            ]);
        }
    }

    public static function project(McpContext $context, int $projectId, bool $lock = false): SalesProject
    {
        return SalesProject::withoutGlobalScopes()
            ->where('tenant_id', $context->tenant->id)
            ->whereNull('deleted_at')
            ->when($lock, fn ($q) => $q->lockForUpdate())
            ->findOrFail($projectId);
    }

    /**
     * Find associates in the tenant by display name, nickname, registration_number, or member_code.
     *
     * @return Collection<int, Associate>
     */
    public static function findAssociates(
        McpContext $context,
        string $query = '',
        ?SalesProject $project = null,
        bool $onlyActive = true,
        int $limit = 20,
    ): Collection {
        $people = Associate::withoutGlobalScopes()
            ->where('tenant_id', $context->tenant->id)
            ->whereNull('deleted_at')
            ->when($onlyActive, fn ($q) => $q->whereHas('user', fn ($u) => $u->where('status', true)))
            ->when(
                $project?->restrict_participants,
                fn ($q) => $q->whereIn('id', ProjectAssociate::withoutGlobalScopes()
                    ->where('tenant_id', $context->tenant->id)
                    ->where('sales_project_id', $project->id)
                    ->where('status', 'active')
                    ->select('associate_id'))
            )
            ->get([
                'id', 'tenant_id', 'user_id', 'nickname', 'registration_number', 'member_code',
            ]);

        app(TenantIdentityService::class)->namesForAssociates($people);

        $term = IntentResolver::normalize($query);
        if ($term === '') {
            return $people->sortBy(fn (Associate $a) => mb_strtolower($a->display_name))->take($limit)->values();
        }

        $scored = $people->map(function (Associate $person) use ($term): array {
            $candidates = array_filter([
                $person->display_name,
                $person->nickname,
                $person->registration_number,
                $person->member_code,
            ], fn ($v) => is_string($v) && trim($v) !== '');

            $score = 0;
            foreach ($candidates as $idx => $candidate) {
                $norm = IntentResolver::normalize($candidate);
                if ($norm === '') {
                    continue;
                }
                if ($norm === $term) {
                    $score = max($score, $idx === 1 ? 1200 : 1100);
                } elseif (str_contains(' '.$norm.' ', ' '.$term.' ')) {
                    $score = max($score, 900 + strlen($term));
                } elseif (str_contains($norm, $term)) {
                    $score = max($score, 500 + strlen($term));
                }
            }

            return ['model' => $person, 'score' => $score];
        })
            ->filter(fn (array $row) => $row['score'] > 0)
            ->sortByDesc('score')
            ->values();

        return $scored->take($limit)->pluck('model')->values();
    }

    public static function resolveAssociate(
        McpContext $context,
        ?int $associateId,
        ?string $memberQuery,
        ?SalesProject $project = null,
    ): array {
        if ($associateId) {
            $person = Associate::withoutGlobalScopes()
                ->where('tenant_id', $context->tenant->id)
                ->whereNull('deleted_at')
                ->find($associateId);
            if (! $person) {
                return ['status' => 'not_found', 'candidates' => []];
            }
            if ($project?->restrict_participants) {
                $allowed = ProjectAssociate::withoutGlobalScopes()
                    ->where('tenant_id', $context->tenant->id)
                    ->where('sales_project_id', $project->id)
                    ->where('associate_id', $person->id)
                    ->where('status', 'active')
                    ->exists();
                if (! $allowed) {
                    return ['status' => 'not_participant', 'associate' => $person, 'candidates' => []];
                }
            }

            return ['status' => 'resolved', 'model' => $person];
        }

        if (! filled($memberQuery)) {
            return ['status' => 'missing', 'candidates' => []];
        }

        $matches = self::findAssociates($context, (string) $memberQuery, $project, true, 10);
        if ($matches->count() === 1) {
            return ['status' => 'resolved', 'model' => $matches->first()];
        }

        // Check if there is a single exact nickname or display_name match.
        $norm = IntentResolver::normalize((string) $memberQuery);
        $exact = $matches->filter(fn (Associate $a) => IntentResolver::normalize((string) $a->nickname) === $norm
            || IntentResolver::normalize((string) $a->display_name) === $norm
            || ($a->registration_number && IntentResolver::normalize($a->registration_number) === $norm)
            || ($a->member_code && IntentResolver::normalize($a->member_code) === $norm));

        if ($exact->count() === 1) {
            return ['status' => 'resolved', 'model' => $exact->first()];
        }

        return [
            'status' => $matches->isEmpty() ? 'not_found' : 'ambiguous',
            'candidates' => $matches->map(fn (Associate $a) => self::formatAssociate($a))->all(),
        ];
    }

    /**
     * Find products in the tenant by name, global product name, or global product alias.
     *
     * @return Collection<int, Product>
     */
    public static function findProducts(
        McpContext $context,
        string $query = '',
        ?SalesProject $project = null,
        ?string $unit = null,
        int $limit = 20,
    ): Collection {
        $products = Product::withoutGlobalScopes()
            ->where('tenant_id', $context->tenant->id)
            ->where('status', true)
            ->whereNull('deleted_at')
            ->with('globalProduct')
            ->get();

        if ($project !== null) {
            $priced = app(ProjectDistributionCustomerService::class)->pricedProductIds($project);
            $products = $products->whereIn('id', $priced)->values();
        }

        if (filled($unit)) {
            $normUnit = IntentResolver::normalize((string) $unit);
            $products = $products->filter(fn (Product $p) => IntentResolver::normalize((string) $p->unit) === $normUnit)->values();
        }

        $aliasesByGlobal = collect();
        $globalIds = $products->pluck('global_product_id')->filter()->unique()->values();
        if ($globalIds->isNotEmpty() && Schema::hasTable('global_product_aliases')) {
            $aliasesByGlobal = DB::table('global_product_aliases')
                ->whereIn('global_product_id', $globalIds)
                ->get()
                ->groupBy('global_product_id');
        }

        $term = IntentResolver::normalize($query);
        if ($term === '') {
            return $products->sortBy(fn (Product $p) => mb_strtolower($p->name))->take($limit)->values();
        }

        $scored = $products->map(function (Product $product) use ($term, $aliasesByGlobal): array {
            $names = [$product->name, $product->globalProduct?->name];
            foreach ($aliasesByGlobal->get($product->global_product_id, collect()) as $alias) {
                $names[] = $alias->name ?? '';
            }
            $score = 0;
            foreach (array_filter($names, 'is_string') as $candidate) {
                $norm = IntentResolver::normalize($candidate);
                if ($norm === '') {
                    continue;
                }
                if ($norm === $term) {
                    $score = max($score, 1200);
                } elseif (str_contains(' '.$norm.' ', ' '.$term.' ')) {
                    $score = max($score, 900 + strlen($term));
                } elseif (str_contains($norm, $term)) {
                    $score = max($score, 500 + strlen($term));
                }
            }

            return ['model' => $product, 'score' => $score];
        })
            ->filter(fn (array $row) => $row['score'] > 0)
            ->sortByDesc('score')
            ->values();

        return $scored->take($limit)->pluck('model')->values();
    }

    public static function resolveProduct(
        McpContext $context,
        ?int $productId,
        ?string $productQuery,
        ?SalesProject $project = null,
        ?string $unit = null,
    ): array {
        if ($productId) {
            $product = Product::withoutGlobalScopes()
                ->where('tenant_id', $context->tenant->id)
                ->where('status', true)
                ->whereNull('deleted_at')
                ->find($productId);

            return $product
                ? ['status' => 'resolved', 'model' => $product]
                : ['status' => 'not_found', 'candidates' => []];
        }

        if (! filled($productQuery)) {
            return ['status' => 'missing', 'candidates' => []];
        }

        $matches = self::findProducts($context, (string) $productQuery, $project, $unit, 10);
        if ($matches->count() === 1) {
            return ['status' => 'resolved', 'model' => $matches->first()];
        }

        $norm = IntentResolver::normalize((string) $productQuery);
        $exact = $matches->filter(fn (Product $p) => IntentResolver::normalize($p->name) === $norm);
        if ($exact->count() === 1) {
            return ['status' => 'resolved', 'model' => $exact->first()];
        }

        return [
            'status' => $matches->isEmpty() ? 'not_found' : 'ambiguous',
            'candidates' => $matches->map(fn (Product $p) => self::formatProduct($p))->all(),
        ];
    }

    /**
     * @return Collection<int, Customer>
     */
    public static function findCustomers(
        McpContext $context,
        string $query = '',
        ?SalesProject $project = null,
        int $limit = 20,
    ): Collection {
        $customers = $project !== null
            ? app(ProjectDistributionCustomerService::class)->customers($project)
            : Customer::withoutGlobalScopes()
                ->where('tenant_id', $context->tenant->id)
                ->where('status', true)
                ->whereNull('deleted_at')
                ->with('organization:id,name,short_name')
                ->orderBy('name')
                ->get(['id', 'tenant_id', 'name', 'trade_name', 'organization_id', 'price_table_id']);

        $term = IntentResolver::normalize($query);
        if ($term === '') {
            return $customers->take($limit)->values();
        }

        return $customers->filter(function (Customer $c) use ($term): bool {
            foreach ([$c->name, $c->trade_name, $c->organization?->name, $c->organization?->short_name] as $name) {
                if (is_string($name) && str_contains(IntentResolver::normalize($name), $term)) {
                    return true;
                }
            }

            return false;
        })->take($limit)->values();
    }

    public static function resolveCustomer(
        McpContext $context,
        ?int $customerId,
        ?string $customerQuery,
        ?SalesProject $project = null,
    ): array {
        $customers = self::findCustomers($context, '', $project, 500);
        if ($customerId) {
            $match = $customers->firstWhere('id', $customerId);

            return $match
                ? ['status' => 'resolved', 'model' => $match]
                : ['status' => 'not_found', 'candidates' => []];
        }

        if (! filled($customerQuery)) {
            return ['status' => 'missing', 'candidates' => []];
        }

        $matches = self::findCustomers($context, (string) $customerQuery, $project, 10);
        if ($matches->count() === 1) {
            return ['status' => 'resolved', 'model' => $matches->first()];
        }

        $norm = IntentResolver::normalize((string) $customerQuery);
        $exact = $matches->filter(fn (Customer $c) => IntentResolver::normalize((string) $c->trade_name) === $norm
            || IntentResolver::normalize((string) $c->name) === $norm);

        if ($exact->count() === 1) {
            return ['status' => 'resolved', 'model' => $exact->first()];
        }

        return [
            'status' => $matches->isEmpty() ? 'not_found' : 'ambiguous',
            'candidates' => $matches->map(fn (Customer $c) => self::formatCustomer($c))->all(),
        ];
    }

    /** @return array<string, mixed> */
    public static function formatAssociate(Associate $associate): array
    {
        return [
            'associate_id' => (int) $associate->id,
            'display_name' => (string) $associate->display_name,
            'nickname' => $associate->nickname ? (string) $associate->nickname : null,
            'registration_number' => $associate->registration_number ? (string) $associate->registration_number : null,
            'member_code' => $associate->member_code ? (string) $associate->member_code : null,
        ];
    }

    /** @return array<string, mixed> */
    public static function formatProduct(Product $product): array
    {
        return [
            'product_id' => (int) $product->id,
            'name' => (string) $product->name,
            'unit' => (string) ($product->unit ?: 'un'),
            'global_product' => $product->globalProduct?->name,
        ];
    }

    /** @return array<string, mixed> */
    public static function formatCustomer(Customer $customer): array
    {
        return [
            'customer_id' => (int) $customer->id,
            'name' => (string) $customer->name,
            'trade_name' => $customer->trade_name ? (string) $customer->trade_name : null,
            'organization_id' => $customer->organization_id ? (int) $customer->organization_id : null,
            'organization_name' => $customer->organization?->short_name ?: $customer->organization?->name,
        ];
    }

    /** @return array<string, mixed> */
    public static function formatOrganization(Organization $organization): array
    {
        return [
            'organization_id' => (int) $organization->id,
            'name' => (string) $organization->name,
            'short_name' => $organization->short_name ? (string) $organization->short_name : null,
        ];
    }
}
