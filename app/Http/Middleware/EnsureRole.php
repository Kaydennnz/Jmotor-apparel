<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = Auth::user()?->fresh();

        if (! $user || ! $user->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            $loginRoute = ($request->is('staff*') || $request->is('admin*') || $request->is('panel*'))
                ? 'panel.login'
                : 'login';

            return redirect()->route($loginRoute);
        }

        Auth::setUser($user);

        if (! in_array($user->role, $roles, true)) {
            abort(403, 'Access denied.');
        }

        if ($user->role === 'staff' && $user->must_change_password && ! $request->routeIs('panel.first-setup*')) {
            return redirect()->route('panel.first-setup');
        }

        return $next($request);
    }
}
