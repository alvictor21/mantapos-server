<?php

namespace App\Http\Controllers\Cashier;

use App\Http\Controllers\Controller;
use App\Models\Cashier;
use App\Models\Order;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    /**
     * Kategori produk yang dipakai di seluruh aplikasi.
     */
    private const CATEGORIES = [
        'food' => 'Makanan',
        'beverages' => 'Minuman',
        'snack' => 'Snack',
        'other' => 'Other',
    ];

    private const PERIODS = ['today', '7d', '30d'];

    /**
     * Ringkasan dashboard kasir: statistik hari ini, tren penjualan,
     * penjualan per kategori, produk terlaris, dan pesanan terbaru.
     */
    public function index(Request $request): JsonResponse
    {
        $cashier = $this->cashier($request);

        if (! $cashier) {
            return $this->unauthorized();
        }

        $period = $request->query('period', '7d');
        $period = in_array($period, self::PERIODS, true) ? $period : '7d';

        $tenantId = $cashier->tenant_id;
        $outletId = $cashier->outlet_id;

        return response()->json([
            'success' => true,
            'data' => [
                'stats' => $this->stats($tenantId, $outletId),
                'sales_overview' => $this->salesOverview($tenantId, $outletId, $period),
                'sales_by_category' => $this->salesByCategory($tenantId, $outletId),
                'best_selling_products' => $this->bestSellingProducts($tenantId, $outletId),
                'recent_orders' => $this->recentOrders($tenantId, $outletId),
            ],
        ]);
    }

    /**
     * Statistik hari ini dibandingkan hari sebelumnya.
     */
    private function stats(string $tenantId, string $outletId): array
    {
        $todayStart = now()->startOfDay();
        $todayEnd = now()->endOfDay();
        $yesterdayStart = now()->subDay()->startOfDay();
        $yesterdayEnd = now()->subDay()->endOfDay();

        $today = $this->periodStats($tenantId, $outletId, $todayStart, $todayEnd);
        $yesterday = $this->periodStats($tenantId, $outletId, $yesterdayStart, $yesterdayEnd);

        return [
            'sales' => $this->statItem($today['sales'], $yesterday['sales']),
            'orders' => $this->statItem($today['orders'], $yesterday['orders']),
            'profit' => $this->statItem($today['profit'], $yesterday['profit']),
            'aov' => $this->statItem($today['aov'], $yesterday['aov']),
        ];
    }

    private function periodStats(string $tenantId, string $outletId, Carbon $start, Carbon $end): array
    {
        $ordersQuery = Order::query()
            ->where('tenant_id', $tenantId)
            ->where('outlet_id', $outletId)
            ->where('status', 'success')
            ->whereBetween('order_time', [$start, $end]);

        $sales = (int) (clone $ordersQuery)->sum('total_amount');
        $orders = (int) (clone $ordersQuery)->count();
        $profit = $this->profitQuery($tenantId, $outletId)
            ->whereBetween('orders.order_time', [$start, $end])
            ->selectRaw('COALESCE(SUM((order_items.unit_price - products.cogs) * order_items.quantity), 0) as profit')
            ->value('profit');

        return [
            'sales' => $sales,
            'orders' => $orders,
            'profit' => (int) $profit,
            'aov' => $orders > 0 ? (int) round($sales / $orders) : 0,
        ];
    }

    private function statItem(int $current, int $previous): array
    {
        if ($previous === 0) {
            $change = $current > 0 ? 100.0 : 0.0;
        } else {
            $change = round((($current - $previous) / $previous) * 100, 1);
        }

        return [
            'value' => $current,
            'change' => $change,
            'is_positive' => $change >= 0,
        ];
    }

    /**
     * Data grafik penjualan & keuntungan sesuai periode filter.
     */
    private function salesOverview(string $tenantId, string $outletId, string $period): array
    {
        if ($period === 'today') {
            [$labels, $sales, $profit] = $this->todayOverview($tenantId, $outletId);
            $start = now()->startOfDay();
            $end = now()->endOfDay();
        } elseif ($period === '30d') {
            [$labels, $sales, $profit] = $this->thirtyDayOverview($tenantId, $outletId);
            $start = now()->subDays(29)->startOfDay();
            $end = now()->endOfDay();
        } else {
            [$labels, $sales, $profit] = $this->weeklyOverview($tenantId, $outletId);
            $start = now()->subDays(6)->startOfDay();
            $end = now()->endOfDay();
        }

        $highestIndex = 0;
        foreach ($sales as $index => $value) {
            if ($value > $sales[$highestIndex]) {
                $highestIndex = $index;
            }
        }

        $paymentQuery = Order::query()
            ->where('tenant_id', $tenantId)
            ->where('outlet_id', $outletId)
            ->where('status', 'success')
            ->whereBetween('order_time', [$start, $end]);

        $paymentRows = (clone $paymentQuery)
            ->selectRaw('payment_method, COUNT(*) as total')
            ->groupBy('payment_method')
            ->orderByDesc('total')
            ->get();

        $totalPaymentOrders = (int) $paymentRows->sum('total');
        $topPayment = $paymentRows->first();

        return [
            'period' => $period,
            'labels' => $labels,
            'sales' => $sales,
            'profit' => $profit,
            'highest' => [
                'label' => $labels[$highestIndex] ?? '-',
                'value' => $sales[$highestIndex] ?? 0,
            ],
            'total_sales' => array_sum($sales),
            'total_profit' => array_sum($profit),
            'favorite_payment' => [
                'method' => $topPayment->payment_method ?? null,
                'percentage' => ($topPayment && $totalPaymentOrders > 0)
                    ? round(((int) $topPayment->total / $totalPaymentOrders) * 100, 1)
                    : 0,
            ],
        ];
    }

    /**
     * Grafik hari ini per 3 jam (8 titik).
     */
    private function todayOverview(string $tenantId, string $outletId): array
    {
        $start = now()->startOfDay();
        $end = now()->endOfDay();

        $salesByHour = DB::table('orders')
            ->where('tenant_id', $tenantId)
            ->where('outlet_id', $outletId)
            ->where('status', 'success')
            ->whereBetween('order_time', [$start, $end])
            ->selectRaw('HOUR(order_time) as bucket, SUM(total_amount) as total')
            ->groupBy('bucket')
            ->pluck('total', 'bucket');

        $profitByHour = $this->profitQuery($tenantId, $outletId)
            ->whereBetween('orders.order_time', [$start, $end])
            ->selectRaw('HOUR(orders.order_time) as bucket, SUM((order_items.unit_price - products.cogs) * order_items.quantity) as total')
            ->groupBy('bucket')
            ->pluck('total', 'bucket');

        $labels = [];
        $sales = [];
        $profit = [];

        for ($bucket = 0; $bucket < 8; $bucket++) {
            $startHour = $bucket * 3;
            $labels[] = str_pad((string) $startHour, 2, '0', STR_PAD_LEFT).':00';

            $salesTotal = 0;
            $profitTotal = 0;

            for ($hour = $startHour; $hour < $startHour + 3; $hour++) {
                $salesTotal += (int) ($salesByHour[$hour] ?? 0);
                $profitTotal += (int) ($profitByHour[$hour] ?? 0);
            }

            $sales[] = $salesTotal;
            $profit[] = $profitTotal;
        }

        return [$labels, $sales, $profit];
    }

    /**
     * Grafik 7 hari terakhir per hari.
     */
    private function weeklyOverview(string $tenantId, string $outletId): array
    {
        $start = now()->subDays(6)->startOfDay();
        $end = now()->endOfDay();

        $salesByDate = DB::table('orders')
            ->where('tenant_id', $tenantId)
            ->where('outlet_id', $outletId)
            ->where('status', 'success')
            ->whereBetween('order_time', [$start, $end])
            ->selectRaw('DATE(order_time) as bucket, SUM(total_amount) as total')
            ->groupBy('bucket')
            ->pluck('total', 'bucket');

        $profitByDate = $this->profitQuery($tenantId, $outletId)
            ->whereBetween('orders.order_time', [$start, $end])
            ->selectRaw('DATE(orders.order_time) as bucket, SUM((order_items.unit_price - products.cogs) * order_items.quantity) as total')
            ->groupBy('bucket')
            ->pluck('total', 'bucket');

        $dayNames = [
            'Sun' => 'Min',
            'Mon' => 'Sen',
            'Tue' => 'Sel',
            'Wed' => 'Rab',
            'Thu' => 'Kam',
            'Fri' => 'Jum',
            'Sat' => 'Sab',
        ];

        $labels = [];
        $sales = [];
        $profit = [];

        for ($daysAgo = 6; $daysAgo >= 0; $daysAgo--) {
            $date = now()->subDays($daysAgo);
            $key = $date->toDateString();

            $labels[] = $dayNames[$date->format('D')] ?? $date->format('d M');
            $sales[] = (int) ($salesByDate[$key] ?? 0);
            $profit[] = (int) ($profitByDate[$key] ?? 0);
        }

        return [$labels, $sales, $profit];
    }

    /**
     * Grafik 30 hari terakhir dibagi menjadi 6 kelompok 5 hari.
     */
    private function thirtyDayOverview(string $tenantId, string $outletId): array
    {
        $start = now()->subDays(29)->startOfDay();
        $end = now()->endOfDay();

        $salesByDate = DB::table('orders')
            ->where('tenant_id', $tenantId)
            ->where('outlet_id', $outletId)
            ->where('status', 'success')
            ->whereBetween('order_time', [$start, $end])
            ->selectRaw('DATE(order_time) as bucket, SUM(total_amount) as total')
            ->groupBy('bucket')
            ->pluck('total', 'bucket');

        $profitByDate = $this->profitQuery($tenantId, $outletId)
            ->whereBetween('orders.order_time', [$start, $end])
            ->selectRaw('DATE(orders.order_time) as bucket, SUM((order_items.unit_price - products.cogs) * order_items.quantity) as total')
            ->groupBy('bucket')
            ->pluck('total', 'bucket');

        $labels = [];
        $sales = [];
        $profit = [];

        for ($bucket = 5; $bucket >= 0; $bucket--) {
            $chunkStart = now()->subDays(($bucket * 5) + 4)->startOfDay();
            $chunkEnd = now()->subDays($bucket * 5)->endOfDay();

            $labels[] = $chunkStart->format('d M').' - '.$chunkEnd->format('d M');

            $salesTotal = 0;
            $profitTotal = 0;

            for ($day = $chunkStart->copy(); $day->lte($chunkEnd); $day->addDay()) {
                $key = $day->toDateString();
                $salesTotal += (int) ($salesByDate[$key] ?? 0);
                $profitTotal += (int) ($profitByDate[$key] ?? 0);
            }

            $sales[] = $salesTotal;
            $profit[] = $profitTotal;
        }

        return [$labels, $sales, $profit];
    }

    /**
     * Penjualan seluruh waktu per kategori tetap: food, beverages, snack, other.
     */
    private function salesByCategory(string $tenantId, string $outletId): array
    {
        $rows = $this->profitQuery($tenantId, $outletId)
            ->selectRaw('products.category as category, SUM(order_items.subtotal) as revenue, SUM(order_items.quantity) as quantity')
            ->groupBy('products.category')
            ->get()
            ->keyBy('category');

        $totalRevenue = (int) $rows->sum('revenue');
        $categories = [];

        foreach (self::CATEGORIES as $category => $label) {
            $row = $rows->get($category);
            $revenue = (int) ($row->revenue ?? 0);

            $categories[] = [
                'category' => $category,
                'label' => $label,
                'revenue' => $revenue,
                'quantity' => (int) ($row->quantity ?? 0),
                'percentage' => $totalRevenue > 0
                    ? round(($revenue / $totalRevenue) * 100, 1)
                    : 0,
            ];
        }

        return $categories;
    }

    /**
     * Lima produk terlaris berdasarkan jumlah item terjual.
     */
    private function bestSellingProducts(string $tenantId, string $outletId): array
    {
        return $this->profitQuery($tenantId, $outletId)
            ->selectRaw('
                order_items.product_id,
                products.product_name,
                products.category,
                products.price,
                SUM(order_items.quantity) as sold_qty,
                SUM(order_items.subtotal) as revenue,
                SUM((order_items.unit_price - products.cogs) * order_items.quantity) as profit
            ')
            ->groupBy(
                'order_items.product_id',
                'products.product_name',
                'products.category',
                'products.price'
            )
            ->orderByDesc('sold_qty')
            ->limit(5)
            ->get()
            ->map(fn ($row) => [
                'product_id' => $row->product_id,
                'product_name' => $row->product_name,
                'category' => $row->category,
                'category_label' => self::CATEGORIES[$row->category] ?? ucfirst($row->category),
                'price' => (int) $row->price,
                'sold_qty' => (int) $row->sold_qty,
                'revenue' => (int) $row->revenue,
                'profit' => (int) $row->profit,
            ])
            ->all();
    }

    /**
     * Lima pesanan terbaru berdasarkan timestamp transaksi.
     */
    private function recentOrders(string $tenantId, string $outletId): array
    {
        return Order::query()
            ->where('tenant_id', $tenantId)
            ->where('outlet_id', $outletId)
            ->with(['items.product'])
            ->withCount('items')
            ->orderByDesc('order_time')
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->map(fn (Order $order) => [
                'id' => $order->id,
                'order_id' => $order->order_id,
                'order_time' => $order->order_time?->toIso8601String(),
                'customer_name' => $order->customer_name,
                'payment_method' => $order->payment_method,
                'total_amount' => (int) $order->total_amount,
                'status' => $order->status,
                'items_count' => (int) $order->items_count,
                'items' => $order->items->map(fn ($item) => [
                    'product_name' => $item->product?->product_name,
                    'quantity' => (int) $item->quantity,
                    'unit_price' => (int) $item->unit_price,
                    'subtotal' => (int) $item->subtotal,
                ])->all(),
            ])
            ->all();
    }

    /**
     * Query dasar order_items yang hanya menghitung order sukses.
     */
    private function profitQuery(string $tenantId, string $outletId): Builder
    {
        return DB::table('order_items')
            ->join('orders', function ($join) {
                $join->on('orders.order_id', '=', 'order_items.order_id')
                    ->on('orders.outlet_id', '=', 'order_items.outlet_id');
            })
            ->join('products', 'products.product_id', '=', 'order_items.product_id')
            ->where('order_items.tenant_id', $tenantId)
            ->where('order_items.outlet_id', $outletId)
            ->where('orders.status', 'success');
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
