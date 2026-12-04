<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use App\Services\JwtService;
use App\Models\SupremeUser;

class SupremeAuthMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->cookie('supreme_token') ?: $request->bearerToken();

        if (!$token) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Token autentikasi Supreme Admin tidak ditemukan.',
            ], 401);
        }

        $decoded = JwtService::decode($token);

        if (!$decoded || ($decoded['role'] ?? '') !== 'supreme_admin') {
            return response()->json([
                'success' => false,
                'message' => 'Sesi login telah berakhir atau token tidak valid.',
            ], 401);
        }

        // Attach authenticated supreme admin payload to request
        $request->attributes->set('supreme_user', $decoded);

        return $next($request);
    }
}
