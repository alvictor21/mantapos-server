<?php

namespace App\Http\Controllers\Supervisor;

use App\Http\Controllers\Controller;
use App\Models\Cashier;
use App\Models\Order;
use App\Models\Outlet;
use App\Models\SupervisorUser;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;

class SupervisorCashierController extends Controller
{
    /**
     * Daftar akun kasir beserta data cabang/outlet milik tenant yang login.
     * GET /api/supervisor/cashiers
     */
    public function index(Request $request): JsonResponse
    {
        $tenantId = $this->tenantId($request);

        if (!$tenantId) {
            return $this->unauthorized();
        }

        $cashiers = Cashier::with('outlet')
            ->where('tenant_id', $tenantId)
            ->latest()
            ->get()
            ->map(fn (Cashier $cashier) => $this->cashierData($cashier))
            ->all();

        return response()->json([
            'success' => true,
            'data' => $cashiers,
        ]);
    }

    /**
     * Daftar cabang/outlet beserta akun kasirnya (dipakai halaman Penjualan Multi-Cabang).
     * GET /api/supervisor/outlets
     */
    public function outlets(Request $request): JsonResponse
    {
        $tenantId = $this->tenantId($request);

        if (!$tenantId) {
            return $this->unauthorized();
        }

        $outlets = Outlet::with('cashier')
            ->where('tenant_id', $tenantId)
            ->latest()
            ->get();

        // Omset dihitung dari order sukses dan dikelompokkan per outlet_id.
        $todayRevenue = $this->revenueByOutlet(
            $tenantId,
            now()->startOfDay(),
            now()->endOfDay()
        );
        $monthRevenue = $this->revenueByOutlet(
            $tenantId,
            now()->startOfMonth()->startOfDay(),
            now()->endOfMonth()->endOfDay()
        );

        $data = $outlets
            ->map(function (Outlet $outlet) use ($todayRevenue, $monthRevenue) {
                return [
                    'id' => $outlet->id,
                    'outlet_id' => $outlet->outlet_id,
                    'name' => $outlet->outlet_name,
                    'address' => $outlet->outlet_address ?? '-',
                    'cashierEmail' => $outlet->cashier?->outlet_email ?? null,
                    'cashierStatus' => $outlet->cashier
                        ? ($outlet->cashier->status === 'accepted' ? 'Active' : 'Suspended')
                        : null,
                    'todayRevenue' => (int) ($todayRevenue[$outlet->outlet_id] ?? 0),
                    'monthRevenue' => (int) ($monthRevenue[$outlet->outlet_id] ?? 0),
                    'createdAt' => $outlet->created_at?->format('d M Y'),
                ];
            })
            ->all();

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    /**
     * Total omset per outlet pada rentang waktu tertentu.
     */
    private function revenueByOutlet(string $tenantId, Carbon $start, Carbon $end): \Illuminate\Support\Collection
    {
        return Order::query()
            ->where('tenant_id', $tenantId)
            ->where('status', 'success')
            ->whereBetween('order_time', [$start, $end])
            ->selectRaw('outlet_id, COALESCE(SUM(total_amount), 0) as total')
            ->groupBy('outlet_id')
            ->pluck('total', 'outlet_id');
    }

    /**
     * Buat 1 cabang (outlets) + 1 akun kasir (cashiers) secara atomik.
     * POST /api/supervisor/cashiers
     */
    public function store(Request $request): JsonResponse
    {
        $tenantId = $this->tenantId($request);

        if (!$tenantId) {
            return $this->unauthorized();
        }

        $validator = Validator::make($request->all(), [
            'outlet_name'    => 'required|string|max:255',
            'outlet_address' => 'nullable|string|max:500',
            'outlet_email'   => 'required|email|max:255|unique:cashiers,outlet_email',
            'password'       => 'required|string|min:6|max:255',
            'pin'            => 'required|digits:4',
        ], [
            'outlet_name.required'  => 'Nama cabang / outlet wajib diisi.',
            'outlet_email.required' => 'Email akun kasir wajib diisi.',
            'outlet_email.email'    => 'Format email kasir tidak valid.',
            'outlet_email.unique'   => 'Email kasir ini sudah digunakan.',
            'password.required'     => 'Kata sandi kasir wajib diisi.',
            'password.min'          => 'Kata sandi minimal 6 karakter.',
            'pin.required'          => 'PIN transaksi wajib diisi.',
            'pin.digits'            => 'PIN harus terdiri dari 4 digit angka.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal.',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $data = $validator->validated();

        if (Outlet::where('tenant_id', $tenantId)->where('outlet_name', $data['outlet_name'])->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal.',
                'errors'  => ['outlet_name' => ['Nama cabang ini sudah terdaftar.']],
            ], 422);
        }

        try {
            DB::beginTransaction();

            $outlet = Outlet::create([
                'tenant_id'      => $tenantId,
                'outlet_name'    => $data['outlet_name'],
                'outlet_id'      => $this->generateOutletId(),
                'outlet_address' => $data['outlet_address'] ?? null,
            ]);

            $cashier = Cashier::create([
                'tenant_id'      => $tenantId,
                'outlet_id'      => $outlet->outlet_id,
                'outlet_email'   => $data['outlet_email'],
                'outlet_password' => Hash::make($data['password']),
                'cashier_pin'    => (int) $data['pin'],
                'status'         => 'accepted',
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Cabang dan akun kasir berhasil dibuat.',
                'data'    => $this->cashierData($cashier->load('outlet')),
            ], 201);
        } catch (Throwable $e) {
            DB::rollBack();
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Gagal membuat cabang & akun kasir. Silakan coba kembali.',
            ], 500);
        }
    }

    /**
     * Update data cabang (outlets) + akun kasir (cashiers) dalam 1 transaksi.
     * PATCH /api/supervisor/cashiers/{cashier}
     */
    public function update(Request $request, int $cashierId): JsonResponse
    {
        $tenantId = $this->tenantId($request);

        if (!$tenantId) {
            return $this->unauthorized();
        }

        $cashier = Cashier::with('outlet')
            ->where('tenant_id', $tenantId)
            ->find($cashierId);

        if (!$cashier) {
            return response()->json([
                'success' => false,
                'message' => 'Akun kasir tidak ditemukan.',
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            // outlets
            'outlet_name'    => 'nullable|string|max:255',
            'outlet_address' => 'nullable|string|max:500',

            // cashiers
            'outlet_email'   => 'nullable|email|max:255|unique:cashiers,outlet_email,' . $cashier->id,
            'password'       => 'nullable|string|min:6|max:255',
            'pin'            => 'nullable|digits:4',
            'status'         => 'nullable|in:accepted,rejected',
        ], [
            'outlet_name.max'     => 'Nama cabang maksimal 255 karakter.',
            'outlet_address.max'  => 'Alamat cabang maksimal 500 karakter.',
            'outlet_email.email'  => 'Format email kasir tidak valid.',
            'outlet_email.unique' => 'Email kasir ini sudah digunakan akun lain.',
            'password.min'        => 'Kata sandi minimal 6 karakter.',
            'pin.digits'          => 'PIN harus terdiri dari 4 digit angka.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal.',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $data = $validator->validated();

        // Nama cabang harus unik di dalam tenant yang sama (kecuali cabang ini sendiri).
        if (!empty($data['outlet_name']) && $cashier->outlet) {
            $duplicated = Outlet::where('tenant_id', $tenantId)
                ->where('outlet_name', $data['outlet_name'])
                ->where('outlet_id', '!=', $cashier->outlet_id)
                ->exists();

            if ($duplicated) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validasi gagal.',
                    'errors'  => ['outlet_name' => ['Nama cabang ini sudah terdaftar.']],
                ], 422);
            }
        }

        if (!empty($data['outlet_name']) || array_key_exists('outlet_address', $data)) {
            if (!$cashier->outlet) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data outlet untuk akun kasir ini tidak ditemukan.',
                ], 404);
            }
        }

        try {
            DB::beginTransaction();

            // 1. Data akun → cashiers
            if (!empty($data['outlet_email'])) {
                $cashier->outlet_email = $data['outlet_email'];
            }
            if (!empty($data['password'])) {
                $cashier->outlet_password = Hash::make($data['password']);
            }
            if (!empty($data['pin'])) {
                $cashier->cashier_pin = (int) $data['pin'];
            }
            if (!empty($data['status'])) {
                $cashier->status = $data['status'];
            }
            $cashier->save();

            // 2. Data cabang → outlets (kode outlet tidak diubah agar relasi tetap utuh)
            if (!empty($data['outlet_name']) || array_key_exists('outlet_address', $data)) {
                if (!empty($data['outlet_name'])) {
                    $cashier->outlet->outlet_name = $data['outlet_name'];
                }
                if (array_key_exists('outlet_address', $data)) {
                    $cashier->outlet->outlet_address = $data['outlet_address'] ?: null;
                }
                $cashier->outlet->save();
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Data cabang dan akun kasir berhasil diperbarui.',
                'data'    => $this->cashierData($cashier->load('outlet')),
            ]);
        } catch (Throwable $e) {
            DB::rollBack();
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Gagal memperbarui data kasir. Silakan coba kembali.',
            ], 500);
        }
    }

    /**
     * Hapus akun kasir (outlet tetap dipertahankan sebagai cabang).
     * DELETE /api/supervisor/cashiers/{cashier}
     */
    public function destroy(Request $request, int $cashierId): JsonResponse
    {
        $tenantId = $this->tenantId($request);

        if (!$tenantId) {
            return $this->unauthorized();
        }

        $cashier = Cashier::where('tenant_id', $tenantId)->find($cashierId);

        if (!$cashier) {
            return response()->json([
                'success' => false,
                'message' => 'Akun kasir tidak ditemukan.',
            ], 404);
        }

        try {
            DB::beginTransaction();

            $email = $cashier->outlet_email;
            $cashier->delete();

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => "Akun kasir {$email} berhasil dihapus. Cabang/outlet tetap tersimpan.",
            ]);
        } catch (Throwable $e) {
            DB::rollBack();
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Gagal menghapus akun kasir. Silakan coba kembali.',
            ], 500);
        }
    }

    private function cashierData(Cashier $cashier): array
    {
        return [
            'id' => $cashier->id,
            'outlet_id' => $cashier->outlet_id,
            'branchName' => $cashier->outlet->outlet_name ?? '-',
            'address' => $cashier->outlet->outlet_address ?? '-',
            'cashierEmail' => $cashier->outlet_email,
            'pin' => str_pad((string) $cashier->cashier_pin, 4, '0', STR_PAD_LEFT),
            'status' => $cashier->status === 'accepted' ? 'Active' : 'Suspended',
            'createdAt' => $cashier->created_at?->format('d M Y'),
        ];
    }

    private function tenantId(Request $request): ?string
    {
        $decoded = $request->attributes->get('supervisor_user');

        if (!$decoded || ($decoded['role'] ?? '') !== 'supervisor') {
            return null;
        }

        $user = SupervisorUser::find($decoded['id'] ?? null);

        return $user?->tenant_id;
    }

    private function unauthorized(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Unauthenticated. Sesi login supervisor tidak ditemukan.',
        ], 401);
    }

    /**
     * Kode outlet unik 8 karakter, misal OUT-A3K9.
     */
    private function generateOutletId(): string
    {
        do {
            $outletId = 'OUT-' . strtoupper(Str::random(4));
        } while (Outlet::where('outlet_id', $outletId)->exists());

        return $outletId;
    }
}
