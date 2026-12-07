<?php

namespace App\Http\Controllers\Cashier;

use App\Http\Controllers\Controller;
use App\Models\Cashier;
use App\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CustomersController extends Controller
{
    private const MEMBER_STATUSES = ['bronze', 'silver', 'gold', 'diamond'];

    /**
     * Daftar pelanggan outlet kasir yang sedang login.
     * Parameter opsional: search (nama/telepon/kode) dan limit (untuk autocomplete POS).
     */
    public function index(Request $request): JsonResponse
    {
        $cashier = $this->cashier($request);

        if (! $cashier) {
            return $this->unauthorized();
        }

        $search = trim((string) $request->query('search', ''));
        $limit = (int) $request->query('limit', 0);

        $query = Customer::query()
            ->where('tenant_id', $cashier->tenant_id)
            ->where('outlet_id', $cashier->outlet_id)
            ->withSum(
                ['orders as total_spent' => fn ($orders) => $orders->where('status', 'success')],
                'total_amount'
            )
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    $query->where('customer_name', 'like', '%'.$search.'%')
                        ->orWhere('customer_phone', 'like', '%'.$search.'%')
                        ->orWhere('customer_id', 'like', '%'.$search.'%');
                });
            })
            ->orderBy('customer_name');

        if ($limit > 0) {
            $query->limit(min($limit, 100));
        }

        $customers = $query->get()
            ->map(fn (Customer $customer) => $this->customerData($customer))
            ->all();

        return response()->json([
            'success' => true,
            'data' => $customers,
        ]);
    }

    /**
     * Tambah pelanggan baru untuk outlet kasir.
     */
    public function store(Request $request): JsonResponse
    {
        $cashier = $this->cashier($request);

        if (! $cashier) {
            return $this->unauthorized();
        }

        $validator = $this->validator($request);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $data = $validator->validated();

        $customer = Customer::create([
            'tenant_id' => $cashier->tenant_id,
            'outlet_id' => $cashier->outlet_id,
            'customer_id' => $this->generateCustomerId(),
            'customer_name' => trim($data['customer_name']),
            'customer_phone' => filled($data['customer_phone'] ?? null)
                ? trim($data['customer_phone'])
                : null,
            // Pelanggan baru belum melakukan transaksi apa pun.
            'visits' => 0,
            'member_status' => $data['member_status'] ?? 'bronze',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Data pelanggan berhasil ditambahkan.',
            'data' => $this->customerData($customer),
        ], 201);
    }

    /**
     * Perbarui data pelanggan. Hanya pelanggan milik outlet kasir yang boleh diubah.
     */
    public function update(Request $request, Customer $customer): JsonResponse
    {
        $cashier = $this->cashier($request);

        if (! $cashier) {
            return $this->unauthorized();
        }

        if (! $this->belongsToCashier($customer, $cashier)) {
            return $this->notFound();
        }

        $validator = $this->validator($request);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $data = $validator->validated();

        $customer->update([
            'customer_name' => trim($data['customer_name']),
            'customer_phone' => filled($data['customer_phone'] ?? null)
                ? trim($data['customer_phone'])
                : null,
            'member_status' => $data['member_status'] ?? $customer->member_status,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Data pelanggan berhasil diperbarui.',
            'data' => $this->customerData($customer->fresh()),
        ]);
    }

    /**
     * Hapus pelanggan. Riwayat order tetap tersimpan karena orders.customer_id
     * di-set NULL oleh foreign key, sedangkan customer_name pada order tidak hilang.
     */
    public function destroy(Request $request, Customer $customer): JsonResponse
    {
        $cashier = $this->cashier($request);

        if (! $cashier) {
            return $this->unauthorized();
        }

        if (! $this->belongsToCashier($customer, $cashier)) {
            return $this->notFound();
        }

        $customerName = $customer->customer_name;
        $customer->delete();

        return response()->json([
            'success' => true,
            'message' => "Pelanggan \"{$customerName}\" berhasil dihapus.",
        ]);
    }

    private function validator(Request $request): \Illuminate\Contracts\Validation\Validator
    {
        return Validator::make($request->all(), [
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+\-\s().]+$/'],
            'member_status' => ['nullable', Rule::in(self::MEMBER_STATUSES)],
        ], [
            'customer_name.required' => 'Nama pelanggan wajib diisi.',
            'customer_name.max' => 'Nama pelanggan maksimal 255 karakter.',
            'customer_phone.max' => 'Nomor WhatsApp maksimal 20 karakter.',
            'customer_phone.regex' => 'Format nomor WhatsApp tidak valid.',
            'member_status.in' => 'Status member tidak valid.',
        ]);
    }

    private function customerData(Customer $customer): array
    {
        return [
            'id' => $customer->id,
            'customer_id' => $customer->customer_id,
            'customer_name' => $customer->customer_name,
            'customer_phone' => $customer->customer_phone,
            'visits' => (int) $customer->visits,
            'member_status' => $customer->member_status,
            'total_spent' => (int) ($customer->total_spent
                ?? $customer->orders()->where('status', 'success')->sum('total_amount')),
            'created_at' => $customer->created_at?->toIso8601String(),
            'updated_at' => $customer->updated_at?->toIso8601String(),
        ];
    }

    private function belongsToCashier(Customer $customer, Cashier $cashier): bool
    {
        return $customer->tenant_id === $cashier->tenant_id
            && $customer->outlet_id === $cashier->outlet_id;
    }

    /**
     * Kode pelanggan unik berurutan, misal CUST-0001.
     */
    private function generateCustomerId(): string
    {
        $last = Customer::query()
            ->where('customer_id', 'like', 'CUST-%')
            ->orderByDesc('id')
            ->value('customer_id');

        $numericPart = $last ? (int) Str::after($last, 'CUST-') : 0;
        $next = max($numericPart + 1, 1);

        do {
            $candidate = 'CUST-'.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
            $next++;
        } while (Customer::where('customer_id', $candidate)->exists());

        return $candidate;
    }

    private function cashier(Request $request): ?Cashier
    {
        $decoded = $request->attributes->get('cashier_user');

        if (! $decoded || ($decoded['role'] ?? '') !== 'cashier') {
            return null;
        }

        return Cashier::find($decoded['id'] ?? null);
    }

    private function validationError($errors): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Validasi gagal.',
            'errors' => $errors,
        ], 422);
    }

    private function notFound(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Data pelanggan tidak ditemukan di outlet ini.',
        ], 404);
    }

    private function unauthorized(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Unauthenticated. Sesi login kasir tidak ditemukan.',
        ], 401);
    }
}
