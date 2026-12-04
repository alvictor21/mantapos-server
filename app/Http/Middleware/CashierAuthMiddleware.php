<?php

namespace App\Http\Middleware;

use App\Models\Cashier;
use App\Services\JwtService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CashierAuthMiddleware
{
    /**
     * Lindungi endpoint kasir berbasis HttpOnly JWT cookie.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->cookie('cashier_token') ?: $request->bearerToken();

        if (!$token) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Token autentikasi kasir tidak ditemukan.',
            ], 401);
        }

        $decoded = JwtService::decode($token);

        if (!$decoded || ($decoded['role'] ?? '') !== 'cashier') {
            return response()->json([
                'success' => false,
                'message' => 'Sesi login kasir telah berakhir atau token tidak valid.',
            ], 401);
        }

        // Pastikan akun kasir & outlet terkait masih aktif di database.
        $cashier = Cashier::with('outlet')->find($decoded['id'] ?? null);

        if (!$cashier || !$cashier->outlet || $cashier->status !== 'accepted') {
            return response()->json([
                'success' => false,
                'message' => 'Akun kasir tidak ditemukan atau tidak aktif.',
            ], 401);
        }

        $request->attributes->set('cashier_user', $decoded);

        return $next($request);
    }
}
