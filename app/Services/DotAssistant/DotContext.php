<?php

namespace App\Services\DotAssistant;

use App\Models\Associate;
use App\Models\PriceTable;
use App\Models\Product;
use App\Models\ServiceProvider;
use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class DotContext
{
    public readonly ?Associate $member;

    public readonly ?ServiceProvider $provider;

    public readonly array $permissions;

    public readonly string $today;

    public readonly string $key;

    public static function scope(Request $request, ?Tenant $tenant): string
    {
        $card = $request->attributes->get('member_identity')?->credential;

        $identity = ($tenant?->id ?? 0).':'.($card ? 'card'.$card->id : 'web'.$request->user()?->id);
        $session = $request->session();
        if ($session->get('dot.identity') !== $identity) {
            $session->put('dot.identity', $identity);
            $session->put('dot.generation', bin2hex(random_bytes(16)));
        }

        return hash_hmac('sha256', implode(':', [
            $session->getId(), $identity, $session->get('dot.generation'),
        ]), config('app.key'));
    }

    public function __construct(public Request $request, public Tenant $tenant)
    {
        $card = $request->attributes->get('member_identity')?->credential;
        $user = $card ? null : $request->user();
        abort_unless($card || ($user?->status && (int) session('tenant_id') === (int) $tenant->id), 403);
        $scope = self::scope($request, $tenant);
        abort_unless(hash_equals($scope, (string) $request->input('scope')), 409, 'A sessão mudou. Reabra a página.');
        $this->today = today($tenant->timezone ?: config('app.timezone'))->toDateString();
        $this->member = $card ? $card->associate : (($user->hasAnyRole(['super_admin', 'admin', 'associado']) || $user->hasRoleInTenant('associado', $tenant->id))
            ? Associate::where('tenant_id', $tenant->id)->where('user_id', $user->id)->first() : null);
        if ($card) {
            abort_unless($this->member && $card->tenant_id == $tenant->id && $this->member->tenant_id == $tenant->id, 403);
        }
        $this->provider = $user ? ServiceProvider::where('tenant_id', $tenant->id)->where('user_id', $user->id)->where('status', true)->first() : null;
        $this->permissions = array_filter([
            'help' => true, 'member' => (bool) $this->member, 'provider' => (bool) $this->provider,
            'orders' => $user && ($this->provider || $user->checkPermissionTo('operate_all_service_orders_portal')),
            'products' => $user && Gate::allows('viewAny', Product::class),
            'prices' => $user && Gate::allows('viewAny', Product::class) && Gate::allows('viewAny', PriceTable::class),
            'deliveries' => $user && ($user->hasRole('super_admin') || $user->hasRoleInTenant(['registrador_entregas'], $tenant->id)),
        ]);
        $this->key = hash('sha256', $scope.json_encode([$this->permissions, $this->member?->id, $this->provider?->id]));
    }

    public function url(string $name, array $args = []): string
    {
        return route($name, ['tenant' => $this->tenant->slug] + $args);
    }
}
