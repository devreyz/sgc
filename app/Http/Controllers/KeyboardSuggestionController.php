<?php

namespace App\Http\Controllers;

use App\Models\Associate;
use App\Models\Customer;
use App\Models\Product;
use App\Models\SalesProject;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\TenantUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class KeyboardSuggestionController extends Controller
{
    private const DIRECTORY_ROLES = [
        'super_admin',
        'admin',
        'registrador_entregas',
        'financeiro',
        'tesoureiro',
        'contador',
        'gestor_servicos',
        'prestador_servicos',
        'secretaria',
        'caixa',
    ];

    public function index(Request $request, Tenant $tenant): JsonResponse
    {
        abort_unless((bool) config('sgc_keyboard.enabled', true), 404);
        abort_unless((int) session('tenant_id') === (int) $tenant->id, 403);

        $validated = $request->validate([
            'context' => ['nullable', 'string', 'in:general,product,associate,customer,service,project,description,address,observation'],
            'module' => ['nullable', 'string', 'in:general,delivery,pre-distributions,accounting,services,services-expenses,provider,pdv,associate,buyer,secretary'],
            'q' => ['nullable', 'string', 'max:80'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:12'],
        ]);

        $context = $validated['context'] ?? 'general';
        $module = $validated['module'] ?? 'general';
        $rawQuery = trim((string) ($validated['q'] ?? ''));
        $maxLimit = max(1, min(12, (int) config('sgc_keyboard.max_suggestions', 8)));
        $limit = min($maxLimit, (int) ($validated['limit'] ?? $maxLimit));
        $pattern = $rawQuery !== '' ? '%'.$this->escapeLike($rawQuery).'%' : null;

        $user = $request->user();
        $membership = $user
            ? TenantUser::query()
                ->where('tenant_id', $tenant->id)
                ->where('user_id', $user->id)
                ->where('status', true)
                ->first()
            : null;
        $tenantRoles = is_array($membership?->roles) ? $membership->roles : [];
        $canViewDirectory = (bool) (
            $user?->hasRole('super_admin')
            || count(array_intersect(self::DIRECTORY_ROLES, $tenantRoles)) > 0
            || $user?->hasAnyRole(['admin', 'registrador_entregas', 'financeiro', 'tesoureiro', 'contador', 'gestor_servicos'])
        );

        $items = match ($context) {
            'product' => $this->products($tenant->id, $pattern, $limit),
            'associate' => $canViewDirectory ? $this->associates($tenant->id, $pattern, $limit) : [],
            'customer' => $canViewDirectory ? $this->customers($tenant->id, $pattern, $limit) : [],
            'project' => $canViewDirectory ? $this->projects($tenant->id, $pattern, $limit) : [],
            'service' => $this->services($tenant->id, $pattern, $limit),
            'address' => $canViewDirectory ? $this->addresses($tenant->id, $pattern, $limit) : [],
            default => $this->general($tenant->id, $pattern, $limit, $canViewDirectory, $module),
        };

        return response()
            ->json([
                'items' => array_slice($items, 0, $limit),
                'tenant' => $tenant->slug,
                'context' => $context,
                'module' => $module,
            ])
            ->header('Cache-Control', 'private, no-store, max-age=0');
    }

    /**
     * @return array<int, array<string, string|null>>
     */
    private function products(int $tenantId, ?string $pattern, int $limit): array
    {
        $query = Product::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at')
            ->where('status', true)
            ->select(['name', 'unit']);

        if ($pattern !== null) {
            $query->where('name', 'like', $pattern);
        }

        return $query
            ->orderBy('name')
            ->limit($limit)
            ->get()
            ->map(fn (Product $product): array => [
                'value' => (string) $product->name,
                'label' => (string) $product->name,
                'meta' => $product->unit ? (string) $product->unit : '',
                'category' => 'Produto',
                'unit' => $product->unit ? (string) $product->unit : null,
            ])
            ->all();
    }

    /**
     * Retorna apenas nome amigável e apelido para desambiguação.
     * Nunca expõe CPF, RG, telefone, e-mail, PIX ou dados bancários.
     *
     * @return array<int, array<string, string|null>>
     */
    private function associates(int $tenantId, ?string $pattern, int $limit): array
    {
        $query = Associate::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at')
            ->with(['user:id,name'])
            ->select(['user_id', 'nickname']);

        if ($pattern !== null) {
            $query->where(function ($sub) use ($pattern) {
                $sub->where('nickname', 'like', $pattern)
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $pattern));
            });
        }

        $associates = $query->limit($limit * 2)->get();
        $userIds = $associates->pluck('user_id')->filter()->unique()->all();

        $tenantNames = $userIds
            ? TenantUser::query()
                ->where('tenant_id', $tenantId)
                ->whereIn('user_id', $userIds)
                ->pluck('tenant_name', 'user_id')
            : collect();

        $items = [];
        $seen = [];

        foreach ($associates as $associate) {
            $displayName = trim((string) ($tenantNames->get($associate->user_id) ?: $associate->user?->name ?: $associate->nickname));
            if ($displayName === '') {
                continue;
            }
            $nickname = trim((string) ($associate->nickname ?? ''));
            $meta = ($nickname !== '' && mb_strtolower($nickname) !== mb_strtolower($displayName))
                ? $nickname
                : '';
            $dedupeKey = mb_strtolower($displayName.'|'.$meta);
            if (isset($seen[$dedupeKey])) {
                continue;
            }
            $seen[$dedupeKey] = true;

            $items[] = [
                'value' => $displayName,
                'label' => $displayName,
                'meta' => $meta,
                'category' => 'Associado',
                'unit' => null,
            ];

            if (count($items) >= $limit) {
                break;
            }
        }

        return $items;
    }

    /**
     * @return array<int, array<string, string|null>>
     */
    private function customers(int $tenantId, ?string $pattern, int $limit): array
    {
        $query = Customer::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at')
            ->where('status', true)
            ->select(['name', 'trade_name', 'city']);

        if ($pattern !== null) {
            $query->where(function ($sub) use ($pattern) {
                $sub->where('name', 'like', $pattern)
                    ->orWhere('trade_name', 'like', $pattern)
                    ->orWhere('city', 'like', $pattern);
            });
        }

        return $query
            ->orderBy('name')
            ->limit($limit)
            ->get()
            ->map(function (Customer $customer): array {
                $label = trim((string) ($customer->trade_name ?: $customer->name));

                return [
                    'value' => $label,
                    'label' => $label,
                    'meta' => $customer->city ? (string) $customer->city : '',
                    'category' => 'Cliente',
                    'unit' => null,
                ];
            })
            ->all();
    }

    /**
     * @return array<int, array<string, string|null>>
     */
    private function services(int $tenantId, ?string $pattern, int $limit): array
    {
        $query = Service::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at')
            ->where('status', true)
            ->select(['name']);

        if ($pattern !== null) {
            $query->where('name', 'like', $pattern);
        }

        return $query
            ->orderBy('name')
            ->limit($limit)
            ->get()
            ->map(fn (Service $service): array => [
                'value' => (string) $service->name,
                'label' => (string) $service->name,
                'meta' => '',
                'category' => 'Serviço',
                'unit' => null,
            ])
            ->all();
    }

    /**
     * @return array<int, array<string, string|null>>
     */
    private function addresses(int $tenantId, ?string $pattern, int $limit): array
    {
        $query = Customer::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at')
            ->whereNotNull('city')
            ->select(['city', 'district'])
            ->distinct();

        if ($pattern !== null) {
            $query->where(function ($sub) use ($pattern) {
                $sub->where('city', 'like', $pattern)
                    ->orWhere('district', 'like', $pattern);
            });
        }

        return $query
            ->limit($limit)
            ->get()
            ->map(function (Customer $customer): ?array {
                $parts = array_filter([trim((string) $customer->district), trim((string) $customer->city)]);
                $label = implode(', ', $parts);
                if ($label === '') {
                    return null;
                }

                return [
                    'value' => $label,
                    'label' => $label,
                    'meta' => '',
                    'category' => 'Local',
                    'unit' => null,
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * Retorna apenas título e código dos projetos de venda do tenant ativo.
     *
     * @return array<int, array<string, string|null>>
     */
    private function projects(int $tenantId, ?string $pattern, int $limit): array
    {
        $query = SalesProject::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at')
            ->select(['title', 'code']);

        if ($pattern !== null) {
            $query->where(function ($sub) use ($pattern) {
                $sub->where('title', 'like', $pattern)
                    ->orWhere('code', 'like', $pattern);
            });
        }

        return $query
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(fn (SalesProject $project): array => [
                'value' => (string) $project->title,
                'label' => (string) $project->title,
                'meta' => $project->code ? (string) $project->code : '',
                'category' => 'Projeto',
                'unit' => null,
            ])
            ->all();
    }

    /**
     * @return array<int, array<string, string|null>>
     */
    private function general(int $tenantId, ?string $pattern, int $limit, bool $canViewDirectory, string $module = 'general'): array
    {
        $items = [];
        $append = function (array $batch) use (&$items, $limit): void {
            if (count($items) >= $limit || empty($batch)) {
                return;
            }
            $items = array_merge($items, array_slice($batch, 0, $limit - count($items)));
        };

        $half = max(2, (int) ceil($limit / 2));

        match ($module) {
            'accounting' => (function () use ($append, $tenantId, $pattern, $limit, $half, $canViewDirectory) {
                if ($canViewDirectory) {
                    $append($this->projects($tenantId, $pattern, $half));
                    $append($this->customers($tenantId, $pattern, $limit));
                }
                $append($this->products($tenantId, $pattern, $limit));
            })(),
            'services', 'services-expenses', 'provider' => (function () use ($append, $tenantId, $pattern, $limit, $half, $canViewDirectory) {
                $append($this->services($tenantId, $pattern, $half));
                if ($canViewDirectory) {
                    $append($this->associates($tenantId, $pattern, $limit));
                }
            })(),
            'delivery', 'pre-distributions' => (function () use ($append, $tenantId, $pattern, $limit, $half, $canViewDirectory) {
                $append($this->products($tenantId, $pattern, $half));
                if ($canViewDirectory) {
                    $append($this->associates($tenantId, $pattern, $limit));
                    $append($this->customers($tenantId, $pattern, $limit));
                }
            })(),
            'pdv' => (function () use ($append, $tenantId, $pattern, $limit, $half, $canViewDirectory) {
                $append($this->products($tenantId, $pattern, $half));
                if ($canViewDirectory) {
                    $append($this->customers($tenantId, $pattern, $limit));
                }
            })(),
            default => (function () use ($append, $tenantId, $pattern, $limit, $half, $canViewDirectory) {
                $append($this->products($tenantId, $pattern, $half));
                $append($this->services($tenantId, $pattern, $limit));
                if ($canViewDirectory) {
                    $append($this->customers($tenantId, $pattern, $limit));
                    $append($this->associates($tenantId, $pattern, $limit));
                }
            })(),
        };

        return array_slice($items, 0, $limit);
    }

    private function escapeLike(string $value): string
    {
        return addcslashes($value, '\\%_');
    }
}
