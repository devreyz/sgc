<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\AuthenticationRedirector;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthenticationStateController extends Controller
{
    public function __invoke(Request $request, AuthenticationRedirector $redirector): JsonResponse
    {
        $user = $request->user();
        $card = ! $user && ! $request->boolean('account')
            ? app(\App\Services\MemberCardIdentity::class)->resolve($request)
            : null;

        return response()->json([
            'authenticated' => $user !== null || $card !== null,
            'redirect' => $user ? $redirector->pathFor($user) : ($card
                ? route('associate.dashboard', ['tenant' => $card->credential->tenant->slug]) : null),
        ])->header('Cache-Control', 'no-store, private, max-age=0');
    }
}
