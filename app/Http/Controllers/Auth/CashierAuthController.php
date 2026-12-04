<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Cashier;
use App\Services\JwtService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class CashierAuthController extends Controller
{
    /**
     * Login kasir memakai email akun outlet (cashiers.outlet_email) + kata sandi.
     * Data outlet diambil dari relasi cashiers.outlet_id -> outlets.outlet_id.
     * POST /api/login/cashier
     */
    public function login(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email'    => 'required|email',
            'password' => 'required|string',
        ], [
            'email.required'    => 'Email wajib diisi.',
            'email.email'       => 'Format email tidak valid.',
            'password.required' => 'Kata sandi wajib diisi.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal.',
                'errors'  => $validator->errors(),
            ], 422);
        }

        // 1. Cari akun kasir beserta outlet & tenant pemiliknya.
        $cashier = Cashier::with(['outlet', 'tenant', 'tenant.brand'])
            ->where('outlet_email', $request->email)
            ->first();

        // 2. Verifikasi kata sandi (bcrypt) dan keberadaan outlet terkait.
        if (
            !$cashier ||
            !$cashier->outlet ||
            !Hash::check($request->password, $cashier->outlet_password)
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Email atau kata sandi kasir salah.',
            ], 401);
        }

        // 3. Akun yang dinonaktifkan supervisor tidak boleh masuk.
        if ($cashier->status !== 'accepted') {
            return response()->json([
                'success' => false,
                'message' => 'Akun kasir tidak aktif. Silakan hubungi supervisor.',
            ], 403);
        }

        // 4. Payload JWT — role dipakai middleware untuk membedakan kasir & peran lain.
        $payload = [
            'sub'       => 'CSH-' . str_pad((string) $cashier->id, 3, '0', STR_PAD_LEFT),
            'id'        => $cashier->id,
            'name'      => $cashier->outlet->outlet_name,
            'email'     => $cashier->outlet_email,
            'tenant_id' => $cashier->tenant_id,
            'outlet_id' => $cashier->outlet_id,
            'role'      => 'cashier',
        ];

        $token = JwtService::encode($payload, 86400);

        // 5. Simpan token ke HttpOnly cookie — frontend TIDAK bisa membacanya.
        $cookie = cookie(
            'cashier_token',
            $token,
            1440,   // 24 jam (menit)
            '/',
            null,
            false,  // development http://localhost
            true,   // HttpOnly
            false,
            'Lax'
        );

        return response()->json([
            'success' => true,
            'message' => 'Login Kasir berhasil.',
            'data'    => $this->profileData($cashier),
        ])->withCookie($cookie);
    }

    /**
     * Ambil data kasir + outlet + profil bisnis milik tenant.
     * Dipakai guard halaman /user/* dan halaman Pengaturan kasir.
     * GET /api/cashier/me
     */
    public function me(Request $request): JsonResponse
    {
        $cashier = $this->authenticatedUser($request);

        if (!$cashier) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated. Sesi login kasir tidak ditemukan.',
            ], 401);
        }

        return response()->json([
            'success' => true,
            'data'    => $this->profileData($cashier),
        ]);
    }

    /**
     * Logout kasir: menghapus HttpOnly cookie.
     * POST /api/cashier/logout
     */
    public function logout(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Logout Kasir berhasil.',
        ])->withCookie(cookie()->forget('cashier_token'));
    }

    /**
     * Ambil kasir yang sedang login dari cookie HttpOnly / bearer token.
     */
    private function authenticatedUser(Request $request): ?Cashier
    {
        $decoded = $request->attributes->get('cashier_user');

        if (!$decoded) {
            $token = $request->cookie('cashier_token') ?: $request->bearerToken();
            if (!$token) {
                return null;
            }
            $decoded = JwtService::decode($token);
        }

        if (!$decoded || ($decoded['role'] ?? '') !== 'cashier') {
            return null;
        }

        $cashier = Cashier::with(['outlet', 'tenant', 'tenant.brand'])
            ->find($decoded['id'] ?? null);

        if (!$cashier || !$cashier->outlet || $cashier->status !== 'accepted') {
            return null;
        }

        return $cashier;
    }

    /**
     * Data yang dikembalikan ke frontend dari cashiers + outlets + brands.
     * Shape business & tenant sengaja sama dengan /supervisor/me agar halaman
     * pengaturan bisa memakai data yang identik.
     */
    private function profileData(Cashier $cashier): array
    {
        $cashier->loadMissing(['outlet', 'tenant', 'tenant.brand']);

        $outlet = $cashier->outlet;
        $tenant = $cashier->tenant;
        $brand  = $tenant?->brand;

        return [
            'id'        => $cashier->id,
            'tenant_id' => $cashier->tenant_id,
            'outlet_id' => $cashier->outlet_id,
            'name'      => $outlet?->outlet_name,
            'email'     => $cashier->outlet_email,
            'role'      => 'cashier',
            'status'    => $cashier->status,
            'outlet'    => [
                'outlet_id'      => $outlet?->outlet_id,
                'outlet_name'    => $outlet?->outlet_name,
                'outlet_address' => $outlet?->outlet_address,
            ],
            'business'  => [
                'business_name'     => $brand->business_name ?? $tenant->business_name ?? null,
                'business_email'    => $brand->business_email ?? $cashier->outlet_email,
                'business_phone'    => $brand->business_phone ?? null,
                'business_category' => $brand->business_category ?? 'Food & Beverage',
                'tarif_ppn'         => $brand->tarif_ppn ?? 0,
                'header_struk'      => $brand->header_struk ?? null,
                'footer_struk'      => $brand->footer_struk ?? null,
            ],
            'tenant'    => [
                'service_type' => $tenant->service_type ?? null,
                'status'       => $tenant->status ?? null,
            ],
        ];
    }
}
