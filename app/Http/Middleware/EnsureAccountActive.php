<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs on every web request of a signed-in user:
 *  - a deactivated or locked account is signed out immediately (not only at the next login);
 *  - an account flagged must_change_password can only reach the password page until it is changed.
 */
class EnsureAccountActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        if (! $user->is_active || ($user->locked_until && $user->locked_until->isFuture())) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->expectsJson()
                ? response()->json(['message' => 'Your account is not active.'], 401)
                : redirect()->route('login')->withErrors(['email' => __('Your account is not active. Contact your administrator.')]);
        }

        if ($user->must_change_password
            && ! $request->routeIs('security.edit', 'password.*', 'login.otp.*', 'logout')
            && ! $request->is('user/*', 'livewire*', 'logout')
            && ! $request->hasHeader('X-Livewire')) {
            return $request->expectsJson()
                ? response()->json(['message' => 'You must change your password first.'], 403)
                : redirect()->route('security.edit')->with('error', __('Please change your password to continue.'));
        }

        return $next($request);
    }
}
