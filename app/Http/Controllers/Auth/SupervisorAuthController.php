<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Subscription;
use App\Models\SupervisorUser;
use App\Models\Tenant;
use App\Services\JwtService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;

class SupervisorAuthController extends Controller
{
    /**
     * Registrasi akun Supervisor Apps beserta profil bisnis (brand).
     * POST /api/register/supervisor
     *
     * Data dibagi menjadi:
     * - tenants          : identitas tenant (dibuat otomatis karena jadi FK)
     * - supervisor_users : akun login (login memakai spv_email)
     * - brands           : profil nama bisnis & kontak bisnis
     */
    public function register(Request $request): JsonResponse
    {
        // 1. Validasi Input
        $validator = Validator::make($request->all(), [
            'business_name'  => 'required|string|max:255',
            'spv_firstname'  => 'required|string|max:255',
            'spv_lastname'   => 'nullable|string|max:255',
            'spv_email'      => 'required|email|max:255|unique:supervisor_users,spv_email|unique:tenants,spv_email',
            'business_phone' => 'required|string|max:20',
            'password'       => 'required|string|min:6|max:255',
        ], [
            'business_name.required'  => 'Nama bisnis / toko wajib diisi.',
            'spv_firstname.required'  => 'Nama pertama wajib diisi.',
            'spv_email.required'      => 'Email wajib diisi.',
            'spv_email.email'         => 'Format email tidak valid.',
            'spv_email.unique'        => 'Email ini sudah terdaftar.',
            'business_phone.required' => 'Nomor WhatsApp wajib diisi.',
            'business_phone.max'      => 'Nomor WhatsApp maksimal 20 karakter.',
            'password.required'       => 'Kata sandi wajib diisi.',
            'password.min'            => 'Kata sandi minimal 6 karakter.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal.',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $data = $validator->validated();

        // 2. Simpan tenant + supervisor + brand secara atomik
        try {
            DB::beginTransaction();

            $tenant = Tenant::create([
                'tenant_id'     => $this->generateTenantId(),
                'business_name' => $data['business_name'],
                'spv_email'     => $data['spv_email'],
                'service_type'  => 'trial',
                'status'        => 'active',
            ]);

            // Login supervisor memakai email, spv_username sengaja dikosongkan.
            $supervisor = SupervisorUser::create([
                'spv_password'  => Hash::make($data['password']),
                'spv_firstname' => $data['spv_firstname'],
                'spv_lastname'  => $data['spv_lastname'] ?? null,
                'tenant_id'     => $tenant->tenant_id,
                'spv_email'     => $data['spv_email'],
            ]);

            $brand = Brand::create([
                'tenant_id'         => $tenant->tenant_id,
                'business_name'     => $data['business_name'],
                'business_email'    => $data['spv_email'],
                'business_phone'    => $data['business_phone'],
                'business_category' => 'Food & Beverage',
                'tarif_ppn'         => 12.00,
            ]);

            // Setiap supervisor baru otomatis mendapat masa percobaan 14 hari.
            Subscription::create([
                'tenant_id'     => $tenant->tenant_id,
                'business_name' => $tenant->business_name,
                'service_type'  => 'trial',
                'status'        => 'active',
                'active_date'   => now(),
                'due_date'      => now()->addDays(config('plans.trial_days', 14)),
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Registrasi akun supervisor berhasil.',
                'data'    => [
                    'tenant_id'     => $tenant->tenant_id,
                    'business_name' => $tenant->business_name,
                    'supervisor'    => [
                        'id'        => $supervisor->id,
                        'firstname' => $supervisor->spv_firstname,
                        'lastname'  => $supervisor->spv_lastname,
                        'email'     => $supervisor->spv_email,
                    ],
                    'brand' => [
                        'id'        => $brand->id,
                        'email'     => $brand->business_email,
                        'phone'     => $brand->business_phone,
                        'category'  => $brand->business_category,
                        'tarif_ppn' => $brand->tarif_ppn,
                    ],
                ],
            ], 201);
        } catch (Throwable $e) {
            DB::rollBack();
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Registrasi gagal. Silakan coba kembali.',
            ], 500);
        }
    }

    /**
     * Login supervisor memakai email + kata sandi.
     * POST /api/login/supervisor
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

        $user = SupervisorUser::where('spv_email', $request->email)->first();

        if (!$user || !Hash::check($request->password, $user->spv_password)) {
            return response()->json([
                'success' => false,
                'message' => 'Email atau kata sandi supervisor salah.',
            ], 401);
        }

        // Payload JWT — role dipakai middleware untuk membedakan supervisor & supreme.
        $payload = [
            'sub'       => 'SPV-' . str_pad((string) $user->id, 3, '0', STR_PAD_LEFT),
            'id'        => $user->id,
            'name'      => trim("{$user->spv_firstname} {$user->spv_lastname}"),
            'email'     => $user->spv_email,
            'tenant_id' => $user->tenant_id,
            'role'      => 'supervisor',
        ];

        $token = JwtService::encode($payload, 86400);

        $cookie = cookie(
            'supervisor_token',
            $token,
            1440,   // 24 jam
            '/',
            null,
            false,  // development http://localhost
            true,   // HttpOnly
            false,
            'Lax'
        );

        return response()->json([
            'success' => true,
            'message' => 'Login Supervisor berhasil.',
            'data'    => $this->profileData($user),
        ])->withCookie($cookie);
    }

    /**
     * Ambil profil lengkap supervisor + brand (dipakai guard & pengaturan bisnis).
     * GET /api/supervisor/me
     */
    public function me(Request $request): JsonResponse
    {
        $user = $this->authenticatedUser($request);

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated. Sesi login supervisor tidak ditemukan.',
            ], 401);
        }

        return response()->json([
            'success' => true,
            'data'    => $this->profileData($user),
        ]);
    }

    /**
     * Simpan perubahan pengaturan ke tabel masing-masing.
     * PATCH /api/supervisor/settings
     */
    public function updateSettings(Request $request): JsonResponse
    {
        $user = $this->authenticatedUser($request);

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated. Sesi login supervisor tidak ditemukan.',
            ], 401);
        }

        $validator = Validator::make($request->all(), [
            // supervisor_users
            'spv_firstname'     => 'required|string|max:255',
            'spv_lastname'      => 'nullable|string|max:255',
            'spv_email'         => 'required|email|max:255|unique:supervisor_users,spv_email,' . $user->id,
            'password'          => 'nullable|string|min:6|max:255',

            // brands
            'business_name'     => 'required|string|max:255',
            'business_category' => 'required|string|max:255',
            'business_email'    => 'required|email|max:255',
            'business_phone'    => 'nullable|string|max:20',
            'tarif_ppn'         => 'required|numeric|min:0|max:100',
            'header_struk'      => 'nullable|string|max:2000',
            'footer_struk'      => 'nullable|string|max:2000',
        ], [
            'spv_email.unique'      => 'Email ini sudah digunakan akun lain.',
            'business_name.required' => 'Nama bisnis wajib diisi.',
            'business_email.email'  => 'Format email bisnis tidak valid.',
            'password.min'          => 'Kata sandi minimal 6 karakter.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal.',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $data = $validator->validated();

        try {
            DB::beginTransaction();

            // 1. Data akun → supervisor_users
            $user->spv_firstname = $data['spv_firstname'];
            $user->spv_lastname  = $data['spv_lastname'] ?? null;
            $user->spv_email     = $data['spv_email'];
            if (!empty($data['password'])) {
                $user->spv_password = Hash::make($data['password']);
            }
            $user->save();

            // 2. Data identitas & struk → brands
            $brand = $user->brand;
            if (!$brand) {
                DB::rollBack();

                return response()->json([
                    'success' => false,
                    'message' => 'Profil brand tidak ditemukan untuk tenant ini.',
                ], 404);
            }

            $brand->fill([
                'business_name'     => $data['business_name'],
                'business_category' => $data['business_category'],
                'business_email'    => $data['business_email'],
                'business_phone'    => $data['business_phone'] ?? null,
                'tarif_ppn'         => $data['tarif_ppn'],
                'header_struk'      => $data['header_struk'] ?? null,
                'footer_struk'      => $data['footer_struk'] ?? null,
            ])->save();

            // 3. Jaga nama bisnis di tenants tetap sinkron (dipakai daftar Supreme Admin)
            $tenant = $user->tenant;
            if ($tenant) {
                $tenant->business_name = $data['business_name'];
                $tenant->spv_email     = $data['spv_email'];
                $tenant->save();
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Pengaturan bisnis berhasil disimpan.',
                'data'    => $this->profileData($user->fresh()),
            ]);
        } catch (Throwable $e) {
            DB::rollBack();
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Gagal menyimpan pengaturan. Silakan coba kembali.',
            ], 500);
        }
    }

    /**
     * Logout supervisor: menghapus HttpOnly cookie.
     * POST /api/supervisor/logout
     */
    public function logout(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Logout Supervisor berhasil.',
        ])->withCookie(cookie()->forget('supervisor_token'));
    }

    /**
     * Ambil supervisor yang sedang login dari cookie/bearer token.
     */
    private function authenticatedUser(Request $request): ?SupervisorUser
    {
        $decoded = $request->attributes->get('supervisor_user');

        if (!$decoded) {
            $token = $request->cookie('supervisor_token') ?: $request->bearerToken();
            if (!$token) {
                return null;
            }
            $decoded = JwtService::decode($token);
        }

        if (!$decoded || ($decoded['role'] ?? '') !== 'supervisor') {
            return null;
        }

        return SupervisorUser::with(['tenant', 'brand'])->find($decoded['id'] ?? null);
    }

    /**
     * Data penting yang dikembalikan ke frontend dari supervisor_users + brands.
     */
    private function profileData(SupervisorUser $user): array
    {
        $user->loadMissing(['tenant', 'brand']);

        $brand  = $user->brand;
        $tenant = $user->tenant;

        return [
            'id'        => $user->id,
            'tenant_id' => $user->tenant_id,
            'firstname' => $user->spv_firstname,
            'lastname'  => $user->spv_lastname,
            'email'     => $user->spv_email,
            'role'      => 'supervisor',
            'business'  => [
                'business_name'     => $brand->business_name ?? $tenant->business_name ?? null,
                'business_email'    => $brand->business_email ?? $user->spv_email,
                'business_phone'    => $brand->business_phone ?? null,
                'business_category' => $brand->business_category ?? 'Food & Beverage',
                'tarif_ppn'         => $brand->tarif_ppn ?? 0,
                'header_struk'      => $brand->header_struk ?? null,
                'footer_struk'      => $brand->footer_struk ?? null,
            ],
            'tenant' => [
                'service_type' => $tenant->service_type ?? null,
                'status'       => $tenant->status ?? null,
            ],
        ];
    }

    /**
     * Buat kode tenant unik dengan format TNT-YMXXXXXX.
     */
    private function generateTenantId(): string
    {
        do {
            $tenantId = 'TNT-' . now()->format('ymd') . '-' . strtoupper(Str::random(6));
        } while (Tenant::where('tenant_id', $tenantId)->exists());

        return $tenantId;
    }
}
