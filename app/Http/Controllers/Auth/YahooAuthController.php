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
        $this->requireHttps($request);
        if (! $this->configured()) {
            return redirect()->route('login')->with('error', 'A entrada com Yahoo ainda não está disponível.');
        }

        try {
            // Yahoo uses a space-delimited scope value. The package still defaults to openid2.
            return Socialite::driver('yahoo')->setScopes(['openid email profile'])->redirect();
        } catch (Throwable) {
            return redirect()->route('login')->with('error', 'Não foi possível iniciar a autenticação com Yahoo.');
        }
    }

    public function callback(
        Request $request,
        AuthenticationRedirector $redirector,
        YahooAccountService $accounts,
        SecurityAuditService $audit,
    ): RedirectResponse {
        $this->requireHttps($request);
        if (! $this->configured()) {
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

    private function configured(): bool
    {
        return filled(config('services.yahoo.client_id')) && filled(config('services.yahoo.client_secret'))
            && filled(config('services.yahoo.redirect'));
    }

    private function requireHttps(Request $request): void
    {
        abort_if(app()->environment('production') && ! $request->isSecure(), 400, 'HTTPS é obrigatório para autenticação.');
    }
}
