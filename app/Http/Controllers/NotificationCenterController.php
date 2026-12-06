<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\TenantUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;
use Illuminate\View\View;

class NotificationCenterController extends Controller
{
    public function index(Request $request, Tenant $tenant): View
    {
        $this->assertTenant($request, $tenant);

        $notifications = $this->tenantNotifications($request, $tenant)
            ->latest()
            ->paginate(20);

        return view('notifications.index', compact('tenant', 'notifications'));
    }

    public function unreadCount(Request $request, Tenant $tenant): JsonResponse|RedirectResponse
    {
        $this->assertTenant($request, $tenant);

        // Este endpoint é técnico. Se alguém o abrir como página (por link,
        // histórico ou redirecionamento antigo), leve-o para a Central em vez
        // de exibir JSON bruto. O polling continua recebendo JSON por Accept.
        if (! $request->expectsJson()) {
            return redirect()->route('notifications.index', ['tenant' => $tenant->slug]);
        }

        // Older clients only send Accept. Keep this background GET out of Laravel's previous-page history.
        $request->headers->set('X-Requested-With', 'XMLHttpRequest');

        $unread = $this->tenantNotifications($request, $tenant)->whereNull('read_at');
        $now = now();
        $since = max($now->copy()->subMinutes(2)->timestamp, min($now->timestamp, $request->integer('since', $now->timestamp)));
        $data = ['count' => $unread->count()];
        if ($request->has('since')) {
            $data['recent'] = $unread->where('created_at', '>=', $now->copy()->setTimestamp($since))
            ->latest()->orderByDesc('id')->limit(8)->get()->reverse()->values()->map(fn ($record) => [
                'id' => $record->id,
                'title' => $record->data['title'] ?? 'Nova notificação',
                'body' => $record->data['body'] ?? '',
                'event_type' => \App\Support\NotificationEventCatalog::soundEvent(
                    (string) ($record->data['event_key'] ?? ''),
                    (string) ($record->data['priority'] ?? 'normal'),
                ),
                'route' => route('notifications.open', ['tenant' => $tenant->slug, 'notification' => $record->id], false),
            ]);
        }

        return response()->json($data)->header('Cache-Control', 'no-store, private');
    }

    public function markRead(Request $request, Tenant $tenant, string $notification): JsonResponse
    {
        $record = $this->findOwned($request, $tenant, $notification);
        $record->markAsRead();

        return response()->json(['ok' => true]);
    }

    public function markAllRead(Request $request, Tenant $tenant): JsonResponse
    {
        $this->assertTenant($request, $tenant);
        $this->tenantNotifications($request, $tenant)->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(['ok' => true, 'count' => 0]);
    }

    public function open(Request $request, Tenant $tenant, string $notification): RedirectResponse
    {
        $record = $this->findOwned($request, $tenant, $notification);
        $record->markAsRead();

        return redirect()->to($this->destinationPath($request, $tenant, (array) $record->data));
    }

    private function tenantNotifications(Request $request, Tenant $tenant)
    {
        $query = $this->account($request)->notifications()
            ->where('data->tenant_id', $tenant->id);

        return $request->attributes->has('member_identity')
            ? $query->where('data->recipient_role', 'associado')
            : $query;
    }

    private function account(Request $request): \App\Models\User
    {
        $account = $request->user() ?? app(\App\Services\MemberCardIdentity::class)
            ->notificationAccount($request->attributes->get('member_identity'));
        abort_unless($account, 403);

        return $account;
    }

    private function findOwned(Request $request, Tenant $tenant, string $id): DatabaseNotification
    {
        $this->assertTenant($request, $tenant);

        return $this->tenantNotifications($request, $tenant)->findOrFail($id);
    }

    private function assertTenant(Request $request, Tenant $tenant): void
    {
        abort_unless((int) session('tenant_id') === (int) $tenant->id, 403);
        abort_unless($this->account($request)->tenants()
            ->where('tenants.id', $tenant->id)
            ->wherePivot('status', true)
            ->exists(), 403);
    }

    private function safePath(string $path): string
    {
        return Str::startsWith($path, '/') && ! Str::startsWith($path, '//') ? $path : '/';
    }

    /**
     * Push e Central passam por este mesmo resolvedor. Se o papel usado quando
     * a notificação foi criada ainda estiver ativo, ele mantém seu destino;
     * se mudou, escolhe outra URL compatível presente no payload.
     */
    private function destinationPath(Request $request, Tenant $tenant, array $data): string
    {
        if ($request->attributes->has('member_identity')) {
            $portal = route('associate.dashboard', ['tenant' => $tenant->slug], false);
            $path = $this->safePath((string) ($data['role_urls']['associado'] ?? '/'));

            return Str::startsWith($path, $portal.'/') ? $path : $portal;
        }

        $membership = TenantUser::query()
            ->forTenant((int) $tenant->id)
            ->active()
            ->where('user_id', $request->user()->id)
            ->first(['roles', 'is_admin']);
        $roles = is_array($membership?->roles) ? $membership->roles : [];
        if ($membership?->is_admin) {
            $roles[] = 'admin';
        }
        $roles = array_values(array_unique($roles));
        $roleUrls = is_array($data['role_urls'] ?? null) ? $data['role_urls'] : [];
        $roleOrder = collect([(string) ($data['recipient_role'] ?? '')])
            ->merge($roles)
            ->filter()
            ->unique();

        foreach ($roleOrder as $role) {
            if (! in_array($role, $roles, true)) {
                continue;
            }

            $path = $this->safePath((string) ($roleUrls[$role] ?? '/'));
            if ($path !== '/') {
                return $path;
            }
        }

        return $this->safePath((string) ($data['url'] ?? '/'));
    }
}
