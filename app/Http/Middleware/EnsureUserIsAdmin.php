<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            abort(403, 'Access denied. Admin privileges required.');
        }

        // Har so'rovda: ban yoki "inactive" dan keyin ochiq sessiya ham, "remember"
        // cookie ham darhol kuchini yo'qotishi kerak, keyingi login'gacha kutmasdan.
        if ($user->isBlocked()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('admin.login');
        }

        // Support both legacy is_admin column and new role system
        $isAdmin = false;

        // Check is_admin column
        if (array_key_exists('is_admin', $user->getAttributes())) {
            $isAdmin = (bool) $user->getAttributes()['is_admin'];
        }

        // Check role system
        if (! $isAdmin) {
            try {
                $isAdmin = $user->roles()->where('slug', 'admin')->exists();
            } catch (\Exception $e) {
                // role tables may not exist yet
            }
        }

        if (! $isAdmin) {
            abort(403, 'Access denied. Admin privileges required.');
        }

        // Apply admin locale from session
        if ($adminLocale = session('admin_locale')) {
            app()->setLocale($adminLocale);
        }

        return $next($request);
    }
}
