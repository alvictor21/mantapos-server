<?php

namespace App\Http\Controllers\Cashier;

use App\Http\Controllers\Controller;
use App\Models\Cashier;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class ProductsController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $outlet_id = $this->outletId($request);

        if (!$outlet_id) {
            return $this->unauthorized();
        }

        $products = Product::where('outlet_id', $outlet_id)
            ->latest()
            ->get()
            ->map(fn (Product $product) => $this->productData($product))
            ->all();

        return response()->json([
            'success' => true,
            'data' => $products,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $outlet_id = $this->outletId($request);
        $tenant_id = $this->tenantId($request);

        if (!$outlet_id || !$tenant_id) {
            return $this->unauthorized();
        }

        $validator = Validator::make($request->all(), [
            'product_name' => ['required', 'string', 'max:255'],
            'category' => ['required', Rule::in(['food', 'beverages', 'snack', 'other'])],
            'stock' => ['required', 'integer', 'min:0'],
            'cogs' => ['required', 'integer', 'min:0'],
            'price' => ['required', 'integer', 'min:0'],
            'gambar_produk' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], [
            'product_name.required' => 'Nama produk wajib diisi.',
            'product_name.max' => 'Nama produk maksimal 255 karakter.',
            'category.required' => 'Kategori produk wajib dipilih.',
            'category.in' => 'Kategori produk tidak valid.',
            'stock.required' => 'Banyak stok produk wajib diisi.',
            'stock.integer' => 'Stok produk harus berupa angka bulat.',
            'stock.min' => 'Stok produk tidak boleh negatif.',
            'cogs.required' => 'Harga pokok penjualan / modal wajib diisi.',
            'cogs.integer' => 'Harga modal harus berupa angka bulat.',
            'cogs.min' => 'Harga modal tidak boleh negatif.',
            'price.required' => 'Harga jual produk wajib diisi.',
            'price.integer' => 'Harga jual harus berupa angka bulat.',
            'price.min' => 'Harga jual tidak boleh negatif.',
            'gambar_produk.image' => 'File gambar produk harus berupa gambar.',
            'gambar_produk.mimes' => 'Format gambar harus jpg, jpeg, png, atau webp.',
            'gambar_produk.max' => 'Ukuran gambar maksimal 2 MB.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal.',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $data = $validator->validated();
        $imageName = null;

        try {
            // Simpan file ke storage/app/public/products, yang masuk database hanya nama filenya.
            if ($request->hasFile('gambar_produk')) {
                $imageName = $request->file('gambar_produk')->hashName();
                $request->file('gambar_produk')->storeAs('products', $imageName, 'public');
            }

            DB::beginTransaction();

            $product = Product::create([
                'tenant_id' => $tenant_id,
                'outlet_id' => $outlet_id,
                'product_id' => $this->generateProductId(),
                'product_name' => $data['product_name'],
                'category' => $data['category'],
                'stock' => $data['stock'],
                'cogs' => $data['cogs'],
                'price' => $data['price'],
                'status' => $this->resolveStatus((int) $data['stock']),
                'gambar_produk' => $imageName,
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Data produk berhasil ditambahkan.',
                'data' => $this->productData($product),
            ], 201);
        } catch (Throwable $e) {
            DB::rollBack();
            report($e);

            // Jangan tinggalkan file yatim bila insert produk gagal.
            if ($imageName) {
                Storage::disk('public')->delete('products/' . $imageName);
            }

            return response()->json([
                'success' => false,
                'message' => 'Gagal menyimpan produk. Silakan coba kembali.',
            ], 500);
        }
    }

    private function productData(Product $product): array
    {
        return [
            'id' => $product->id,
            'tenant_id' => $product->tenant_id,
            'outlet_id' => $product->outlet_id,
            'product_name' => $product->product_name,
            'product_id' => $product->product_id,
            'category' => $product->category,
            'stock' => $product->stock,
            'cogs' => $product->cogs,
            'price' => $product->price,
            'status' => $product->status,
            'gambar_produk' => $product->gambar_produk,
            'gambar_produk_url' => $product->gambar_produk
                ? '/storage/products/' . $product->gambar_produk
                : null,
        ];
    }

    private function unauthorized(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Unauthenticated. Sesi login kasir tidak ditemukan.',
        ], 401);
    }

    private function outletId(Request $request): ?string
    {
        $decoded = $request->attributes->get('cashier_user');

        if (!$decoded || ($decoded['role'] ?? '') !== 'cashier') {
            return null;
        }

        $user = Cashier::find($decoded['id'] ?? null);

        return $user?->outlet_id;
    }

    private function tenantId(Request $request): ?string
    {
        $decoded = $request->attributes->get('cashier_user');

        if (!$decoded || ($decoded['role'] ?? '') !== 'cashier') {
            return null;
        }

        $user = Cashier::find($decoded['id'] ?? null);

        return $user?->tenant_id;
    }

    /**
     * Kode produk unik berurutan, misal PRD-0001.
     */
    private function generateProductId(): string
    {
        $last = Product::query()
            ->where('product_id', 'like', 'PRD-%')
            ->orderByDesc('id')
            ->value('product_id');

        $numericPart = $last ? (int) Str::after($last, 'PRD-') : 0;
        $next = max($numericPart + 1, 1);

        do {
            $candidate = 'PRD-' . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
            $next++;
        } while (Product::where('product_id', $candidate)->exists());

        return $candidate;
    }

    /**
     * Status produk mengikuti jumlah stok yang tersedia.
     */
    private function resolveStatus(int $stock): string
    {
        if ($stock <= 0) {
            return 'sold out';
        }

        return $stock <= 5 ? 'running low' : 'available';
    }
}
