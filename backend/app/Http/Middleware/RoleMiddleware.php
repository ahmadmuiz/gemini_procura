<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * OWASP A01 Broken Access Control prevention: Strict Role-Based Access Control (RBAC).
 */
class RoleMiddleware
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user || ! $user->is_active) {
            return response()->json([
                'message' => 'Akses ditolak. Akun tidak terautentikasi atau dinonaktifkan.',
                'code' => 'UNAUTHORIZED',
            ], 401);
        }

        if (! empty($roles) && ! $user->hasRole($roles)) {
            return response()->json([
                'message' => 'Akses ditolak. Peran Anda ('.$user->role.') tidak memiliki kewenangan untuk aksi ini.',
                'code' => 'FORBIDDEN_ROLE',
                'required_roles' => $roles,
            ], 403);
        }

        return $next($request);
    }
}
