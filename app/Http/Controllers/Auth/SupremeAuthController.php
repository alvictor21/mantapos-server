<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\SupremeUser;
use App\Services\JwtService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class SupremeAuthController extends Controller
{
    /**
     * Handle Supreme Admin Login.
     * POST /api/login/supreme
     */
    public function login(Request $request): JsonResponse
    {
        // 1. Validasi Input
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

        // 2. Cari Akun Supreme User Berdasarkan Email
        $user = SupremeUser::where('supreme_email', $request->email)->first();

        // 3. Verifikasi Password dengan Bcrypt (Hash::check)
        if (!$user || !Hash::check($request->password, $user->supreme_password)) {
            return response()->json([
                'success' => false,
                'message' => 'Email atau kata sandi Supreme Admin salah.',
            ], 401);
        }

        // 4. Generate JSON Web Token (JWT)
        $payload = [
            'sub'        => $user->supreme_id,
            'id'         => $user->id,
            'name'       => $user->supreme_name,
            'email'      => $user->supreme_email,
            'role'       => 'supreme_admin',
        ];

        $token = JwtService::encode($payload, 86400); // Masa aktif 24 jam

        // 5. Simpan Token ke dalam Cookie HttpOnly
        // Parameter: name, value, minutes, path, domain, secure, httpOnly, raw, sameSite
        $cookie = cookie(
            'supreme_token',
            $token,
            1440,          // 24 jam (1440 menit)
            '/',           // path
            null,          // domain
            false,         // secure (false untuk development http://localhost)
            true,          // httpOnly (true: JavaScript frontend TIDAK BISA membaca token ini)
            false,
            'Lax'          // sameSite
        );

        return response()->json([
            'success' => true,
            'message' => 'Login Supreme Admin berhasil.',
            'data'    => [
                'id'         => $user->id,
                'name'       => $user->supreme_name,
                'email'      => $user->supreme_email,
                'supreme_id' => $user->supreme_id,
                'role'       => 'supreme_admin',
            ],
        ])->withCookie($cookie);
    }

    /**
     * Get Current Authenticated Supreme User (Me).
     * GET /api/supreme/me
     */
    public function me(Request $request): JsonResponse
    {
        // Ambil token dari cookie HttpOnly atau Authorization Bearer
        $token = $request->cookie('supreme_token');
        if (!$token && $request->bearerToken()) {
            $token = $request->bearerToken();
        }

        if (!$token) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated. Sesi login tidak ditemukan.',
            ], 401);
        }

        $decoded = JwtService::decode($token);

        if (!$decoded || ($decoded['role'] ?? '') !== 'supreme_admin') {
            return response()->json([
                'success' => false,
                'message' => 'Token tidak valid atau telah kedaluwarsa.',
            ], 401);
        }

        $user = SupremeUser::find($decoded['id']);

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Pengguna tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data'    => [
                'id'         => $user->id,
                'name'       => $user->supreme_name,
                'email'      => $user->supreme_email,
                'supreme_id' => $user->supreme_id,
                'role'       => 'supreme_admin',
            ],
        ]);
    }

    /**
     * Handle Supreme Admin Logout.
     * POST /api/supreme/logout
     */
    public function logout(): JsonResponse
    {
        // Hapus HttpOnly cookie
        $cookie = cookie()->forget('supreme_token');

        return response()->json([
            'success' => true,
            'message' => 'Logout Supreme Admin berhasil.',
        ])->withCookie($cookie);
    }
}
