<?php

namespace App\Http\Middleware;

use App\Models\SupervisorUser;
use App\Services\JwtService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SupervisorAuthMiddleware
{
    /**
     * Lindungi endpoint supervisor berbasis HttpOnly JWT cookie.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->cookie('supervisor_token') ?: $request->bearerToken();

        if (!$token) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Token autentikasi supervisor tidak ditemukan.',
            ], 401);
        }

        $decoded = JwtService::decode($token);

        if (!$decoded || ($decoded['role'] ?? '') !== 'supervisor') {
            return response()->json([
                'success' => false,
                'message' => 'Sesi login supervisor telah berakhir atau token tidak valid.',
            ], 401);
        }

        // Pastikan akun masih ada di database.
        if (!SupervisorUser::find($decoded['id'] ?? null)) {
            return response()->json([
                'success' => false,
                'message' => 'Akun supervisor tidak ditemukan.',
            ], 401);
        }

        $request->attributes->set('supervisor_user', $decoded);

        return $next($request);
    }
}
