<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            abort(403, 'Access denied. Admin privileges required.');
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
