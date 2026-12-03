<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\AccountProofRequiredException;
use App\Http\Controllers\Controller;
use App\Services\AuthenticationRedirector;
use App\Services\SecurityAuditService;
use App\Services\YahooAccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

final class YahooAuthController extends Controller
{
    public function redirect(Request $request): RedirectResponse
    {
        $request->session()->forget('yahoo_link_user');
        return $this->start($request, 'login');
    }

    public function link(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->status, 403);
        if (! $request->user()->recentlyAuthenticated()) {
            return redirect()->route('security.index')->with('error', 'Confirme sua identidade antes de vincular o Yahoo.');
        }

        return $this->start($request, 'security.index');
    }

    private function start(Request $request, string $returnRoute): RedirectResponse
    {
        $this->requireHttps($request);
        if (! self::configured()) {
            return redirect()->route($returnRoute)->with('error', 'A autenticação com Yahoo ainda não está disponível.');
        }

        try {
            // Yahoo uses a space-delimited scope value. The package still defaults to openid2.
            $response = Socialite::driver('yahoo')->setScopes(['openid email profile'])->redirect();
            if ($returnRoute === 'security.index') {
                $request->session()->put('yahoo_link_user', $request->user()->getKey());
            }

            return $response;
        } catch (Throwable) {
            $request->session()->forget('yahoo_link_user');

            return redirect()->route($returnRoute)->with('error', 'Não foi possível iniciar a autenticação com Yahoo.');
        }
    }

    public function callback(
        Request $request,
        AuthenticationRedirector $redirector,
        YahooAccountService $accounts,
        SecurityAuditService $audit,
    ): RedirectResponse {
        $this->requireHttps($request);
        $linkUser = $request->session()->pull('yahoo_link_user');
        $actor = $request->user();
        if ($linkUser !== null) {
            if (! $actor?->status || $actor->getKey() !== $linkUser || ! $actor->recentlyAuthenticated() || ! self::configured()) {
                return redirect()->route($actor ? 'security.index' : 'login')->with('error', 'A vinculação expirou. Confirme sua identidade e tente novamente.');
            }
            try {
                $accounts->link($actor, Socialite::driver('yahoo')->user());
            } catch (Throwable) {
                $audit->record('yahoo_link_failed', 'denied', ['target_user_id' => $actor->id], $request);

                return redirect()->route('security.index')->with('error', 'Não foi possível vincular o Yahoo. Use uma conta verificada que ainda não esteja vinculada a outro usuário.');
            }
            $audit->record('yahoo_linked', 'success', ['target_user_id' => $actor->id], $request);

            return redirect()->route('security.index')->with('success', 'Yahoo vinculado com sucesso.');
        }
        if ($actor) {
            return redirect()->route('security.index');
        }
        if (! self::configured()) {
            return redirect()->route('login')->with('error', 'A entrada com Yahoo ainda não está disponível.');
        }

        if ($request->query('error') === 'access_denied') {
            $audit->record('yahoo_login_failed', 'denied', ['context' => ['stage' => 'cancelled']], $request);

            return redirect()->route('login')->with('error', 'Você cancelou a entrada com Yahoo.');
        }

        try {
            $user = $accounts->resolve(Socialite::driver('yahoo')->user());
        } catch (AccountProofRequiredException) {
            $audit->record('yahoo_login_failed', 'denied', ['context' => ['stage' => 'account_proof_required']], $request);

            return redirect()->route('login')->with('error', 'O acesso com Yahoo precisa ser autorizado. Confira o e-mail cadastrado ou fale com o administrador da sua organização.');
        } catch (Throwable) {
            $audit->record('yahoo_login_failed', 'denied', ['context' => ['stage' => 'callback']], $request);

            return redirect()->route('login')->with('error', 'Não foi possível concluir a autenticação com Yahoo. Tente novamente.');
        }

        $audit->record('yahoo_login', 'success', ['target_user_id' => $user->id], $request);
        Auth::login($user, true);
        $request->session()->regenerate();
        $request->session()->regenerateToken();

        return redirect()->to($redirector->pathAfterLogin($user));
    }

    public static function configured(): bool
    {
        return filled(config('services.yahoo.client_id')) && filled(config('services.yahoo.client_secret'))
            && filled(config('services.yahoo.redirect'));
    }

    private function requireHttps(Request $request): void
    {
        abort_if(app()->environment('production') && ! $request->isSecure(), 400, 'HTTPS é obrigatório para autenticação.');
    }
}
