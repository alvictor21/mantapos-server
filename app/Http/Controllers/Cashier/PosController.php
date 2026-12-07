<?php

namespace App\Http\Controllers\Cashier;

use App\Http\Controllers\Controller;
use App\Models\Cashier;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Throwable;

class PosController extends Controller
{
    /**
     * PPN yang dipakai POS saat menghitung total pembayaran.
     */
    private const TAX_RATE = 0.12;

    /**
     * Daftar pesanan untuk halaman Orders, dibatasi ke outlet kasir login.
     */
    public function index(Request $request): JsonResponse
    {
        $cashier = $this->cashier($request);

        if (! $cashier) {
            return $this->unauthorized();
        }

        $orders = Order::query()
            ->where('tenant_id', $cashier->tenant_id)
            ->where('outlet_id', $cashier->outlet_id)
            ->withCount('items')
            ->orderByDesc('order_time')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Order $order) => $this->orderData($order))
            ->all();

        return response()->json([
            'success' => true,
            'data' => $orders,
        ]);
    }

    /**
     * Simpan transaksi POS beserta item-itemnya.
     * Pembayaran masih dummy: memilih metode + proses = order langsung sukses.
     */
    public function store(Request $request): JsonResponse
    {
        $cashier = $this->cashier($request);

        if (! $cashier) {
            return $this->unauthorized();
        }

        $validator = Validator::make($request->all(), [
            'customer_id' => ['nullable', 'string', 'max:255'],
            'customer_name' => ['nullable', 'string', 'max:255'],
            'payment_method' => ['required', Rule::in(['cash', 'qris', 'transfer'])],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'string'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ], [
            'customer_name.max' => 'Nama customer maksimal 255 karakter.',
            'payment_method.required' => 'Metode pembayaran wajib dipilih.',
            'payment_method.in' => 'Metode pembayaran tidak valid.',
            'items.required' => 'Pesanan tidak boleh kosong.',
            'items.min' => 'Pesanan minimal berisi 1 item.',
            'items.*.product_id.required' => 'Produk pada pesanan tidak valid.',
            'items.*.quantity.required' => 'Jumlah item wajib diisi.',
            'items.*.quantity.integer' => 'Jumlah item harus berupa angka bulat.',
            'items.*.quantity.min' => 'Jumlah item minimal 1.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $data = $validator->validated();

        // Pelanggan yang dipilih dari autocomplete POS harus milik outlet kasir ini.
        $customer = null;

        if (filled($data['customer_id'] ?? null)) {
            $customer = Customer::query()
                ->where('tenant_id', $cashier->tenant_id)
                ->where('outlet_id', $cashier->outlet_id)
                ->where('customer_id', $data['customer_id'])
                ->first();

            if (! $customer) {
                return response()->json([
                    'success' => false,
                    'message' => 'Pelanggan yang dipilih tidak ditemukan di outlet ini.',
                    'errors' => [
                        'customer_id' => ['Pelanggan yang dipilih tidak ditemukan di outlet ini.'],
                    ],
                ], 422);
            }
        }

        // Gabungkan produk yang sama agar satu produk hanya punya satu baris item.
        $requestedItems = collect($data['items'])
            ->groupBy('product_id')
            ->map(fn ($items) => (int) $items->sum('quantity'));

        $products = Product::query()
            ->where('tenant_id', $cashier->tenant_id)
            ->where('outlet_id', $cashier->outlet_id)
            ->whereIn('product_id', $requestedItems->keys()->all())
            ->get()
            ->keyBy('product_id');

        $missingProducts = $requestedItems->keys()->reject(
            fn (string $productId) => $products->has($productId)
        );

        if ($missingProducts->isNotEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'Beberapa produk tidak ditemukan di outlet ini.',
                'errors' => [
                    'items' => ['Produk pada pesanan tidak ditemukan di outlet ini.'],
                ],
            ], 422);
        }

        $orderItems = [];
        $subtotal = 0;

        foreach ($requestedItems as $productId => $quantity) {
            $product = $products->get($productId);

            if ($product->stock <= 0 || $product->stock < $quantity) {
                return response()->json([
                    'success' => false,
                    'message' => "Stok produk \"{$product->product_name}\" tidak mencukupi.",
                    'errors' => [
                        'items' => ["Stok produk \"{$product->product_name}\" tidak mencukupi."],
                    ],
                ], 422);
            }

            $unitPrice = (int) $product->price;

            if ($unitPrice <= 0) {
                return response()->json([
                    'success' => false,
                    'message' => "Harga produk \"{$product->product_name}\" belum diisi.",
                    'errors' => [
                        'items' => ["Harga produk \"{$product->product_name}\" belum diisi."],
                    ],
                ], 422);
            }

            $lineSubtotal = $unitPrice * $quantity;
            $subtotal += $lineSubtotal;

            $orderItems[] = [
                'product_id' => $productId,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'subtotal' => $lineSubtotal,
            ];
        }

        $taxAmount = (int) round($subtotal * self::TAX_RATE);
        $totalAmount = $subtotal + $taxAmount;
        $orderTime = now();
        $customerName = $customer?->customer_name;

        if (! $customerName) {
            $customerName = filled($data['customer_name'] ?? null)
                ? trim($data['customer_name'])
                : null;
        }

        $orderId = $this->generateOrderId($cashier->outlet_id, $orderTime);

        DB::beginTransaction();

        try {
            $order = Order::create([
                'tenant_id' => $cashier->tenant_id,
                'outlet_id' => $cashier->outlet_id,
                'order_id' => $orderId,
                'order_time' => $orderTime,
                'customer_id' => $customer?->customer_id,
                'customer_name' => $customerName,
                'total_amount' => $totalAmount,
                'payment_method' => $data['payment_method'],
                'status' => 'success',
            ]);

            foreach ($orderItems as $item) {
                OrderItem::create([
                    'tenant_id' => $cashier->tenant_id,
                    'outlet_id' => $cashier->outlet_id,
                    'order_id' => $orderId,
                    'product_id' => $item['product_id'],
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['unit_price'],
                    'subtotal' => $item['subtotal'],
                ]);
            }

            // Kunjungan pelanggan bertambah setiap transaksi yang tertaut ke akunnya.
            if ($customer) {
                $customer->increment('visits');
            }

            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Gagal menyimpan pesanan. Silakan coba kembali.',
            ], 500);
        }

        $order->loadCount('items');

        return response()->json([
            'success' => true,
            'message' => 'Pesanan berhasil disimpan.',
            'data' => array_merge($this->orderData($order), [
                'subtotal' => $subtotal,
                'tax_amount' => $taxAmount,
            ]),
        ], 201);
    }

    private function orderData(Order $order): array
    {
        return [
            'id' => $order->id,
            'order_id' => $order->order_id,
            'order_time' => $order->order_time?->toIso8601String(),
            'customer_id' => $order->customer_id,
            'customer_name' => $order->customer_name,
            'payment_method' => $order->payment_method,
            'total_amount' => (int) $order->total_amount,
            'status' => $order->status,
            'items_count' => (int) ($order->items_count ?? 0),
        ];
    }

    /**
     * Format: ORD-{outlet_id}-{Ymd}-{His}, contoh ORD-OUT-OA9B-20261204-153045.
     * Bila terjadi bentrok pada detik yang sama, tambahkan nomor urut.
     */
    private function generateOrderId(string $outletId, \DateTimeInterface $time): string
    {
        $base = 'ORD-'.$outletId.'-'.$time->format('Ymd-His');
        $orderId = $base;
        $sequence = 1;

        while (Order::where('order_id', $orderId)->exists()) {
            $sequence++;
            $orderId = $base.'-'.$sequence;
        }

        return $orderId;
    }

    private function cashier(Request $request): ?Cashier
    {
        $decoded = $request->attributes->get('cashier_user');

        if (! $decoded || ($decoded['role'] ?? '') !== 'cashier') {
            return null;
        }

        return Cashier::find($decoded['id'] ?? null);
    }

    private function unauthorized(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Unauthenticated. Sesi login kasir tidak ditemukan.',
        ], 401);
    }
}
