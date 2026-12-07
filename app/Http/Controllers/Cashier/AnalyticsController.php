<?php

namespace App\Http\Controllers\Cashier;

use App\Http\Controllers\Controller;
use App\Models\Cashier;
use App\Models\Product;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AnalyticsController extends Controller
{
    /**
     * Analitik memakai waktu Indonesia Barat karena data order disimpan dalam UTC.
     */
    private const REPORT_TZ = 'Asia/Jakarta';

    private const REPORT_OFFSET_FROM = '+00:00';

    private const REPORT_OFFSET_TO = '+07:00';

    private const ANALYTICS_DAYS = 30;

    private const MONTH_NAMES = [
        1 => 'Jan',
        2 => 'Feb',
        3 => 'Mar',
        4 => 'Apr',
        5 => 'Mei',
        6 => 'Jun',
        7 => 'Jul',
        8 => 'Agu',
        9 => 'Sep',
        10 => 'Okt',
        11 => 'Nov',
        12 => 'Des',
    ];

    private const DAY_SHORT_NAMES = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];

    private const DAY_FULL_NAMES = [
        'Senin',
        'Selasa',
        'Rabu',
        'Kamis',
        'Jumat',
        'Sabtu',
        'Minggu',
    ];

    private const CATEGORY_LABELS = [
        'food' => 'Food',
        'beverages' => 'Beverages',
        'snack' => 'Snack',
        'other' => 'Other',
    ];

    public function index(Request $request): JsonResponse
    {
        $cashier = $this->cashier($request);

        if (! $cashier) {
            return $this->unauthorized();
        }

        $tenantId = $cashier->tenant_id;
        $outletId = $cashier->outlet_id;

        $now = now(self::REPORT_TZ);
        $windowStart = $now->copy()->subDays(self::ANALYTICS_DAYS - 1)->startOfDay();
        $windowEnd = $now->copy()->endOfDay();

        $windowStartUtc = $windowStart->copy()->utc();
        $windowEndUtc = $windowEnd->copy()->utc();

        $productPerformance = $this->productPerformance(
            $tenantId,
            $outletId,
            $windowStartUtc,
            $windowEndUtc
        );

        $bestSellers = $productPerformance['best_sellers'];
        $slowMoving = $productPerformance['slow_moving'];
        $salesByDay = $this->salesByDay($tenantId, $outletId, $windowStartUtc, $windowEndUtc);
        $peakHours = $this->peakHours($tenantId, $outletId, $windowStartUtc, $windowEndUtc);

        return response()->json([
            'success' => true,
            'data' => [
                'meta' => [
                    'timezone' => self::REPORT_TZ,
                    'window_days' => self::ANALYTICS_DAYS,
                    'window_start' => $windowStart->toIso8601String(),
                    'window_end' => $windowEnd->toIso8601String(),
                    'generated_at' => $now->toIso8601String(),
                ],
                'summary' => $this->summary(
                    $tenantId,
                    $outletId,
                    $windowStartUtc,
                    $windowEndUtc
                ),
                'revenue' => $this->revenue($tenantId, $outletId),
                'sales_by_day' => $salesByDay,
                'peak_hours' => $peakHours,
                'best_sellers' => $bestSellers,
                'slow_moving' => $slowMoving,
                'decision_highlights' => $this->decisionHighlights(
                    $bestSellers,
                    $slowMoving,
                    $peakHours,
                    $salesByDay
                ),
            ],
        ]);
    }

    /**
     * Performa tiap produk: terjual, omset, profit, dan status slow moving.
     */
    private function productPerformance(
        string $tenantId,
        string $outletId,
        Carbon $start,
        Carbon $end
    ): array {
        $salesByProduct = $this->orderItemsQuery($tenantId, $outletId)
            ->whereBetween('orders.order_time', [$start, $end])
            ->selectRaw('
                order_items.product_id,
                SUM(order_items.quantity) as sold_qty,
                SUM(order_items.subtotal) as revenue,
                SUM((order_items.unit_price - products.cogs) * order_items.quantity) as profit,
                COUNT(DISTINCT order_items.order_id) as order_count
            ')
            ->groupBy('order_items.product_id')
            ->get()
            ->keyBy('product_id');

        $performance = Product::query()
            ->where('tenant_id', $tenantId)
            ->where('outlet_id', $outletId)
            ->get()
            ->map(function (Product $product) use ($salesByProduct) {
                $row = $salesByProduct->get($product->product_id);

                return [
                    'product_id' => $product->product_id,
                    'product_name' => $product->product_name,
                    'category' => $product->category,
                    'category_label' => self::CATEGORY_LABELS[$product->category] ?? ucfirst($product->category),
                    'price' => (int) $product->price,
                    'cogs' => (int) $product->cogs,
                    'stock' => (int) $product->stock,
                    'sold_qty' => (int) ($row->sold_qty ?? 0),
                    'revenue' => (int) ($row->revenue ?? 0),
                    'profit' => (int) ($row->profit ?? 0),
                    'order_count' => (int) ($row->order_count ?? 0),
                ];
            });

        $maxSold = (int) $performance->max('sold_qty');

        $bestSellers = $performance
            ->filter(fn (array $item) => $item['sold_qty'] > 0)
            ->sort(function (array $left, array $right) {
                return [$right['sold_qty'], $right['revenue']]
                    <=> [$left['sold_qty'], $left['revenue']];
            })
            ->take(5)
            ->values()
            ->map(fn (array $item, int $index) => array_merge($item, [
                'rank' => $index + 1,
                'share' => $maxSold > 0
                    ? round(($item['sold_qty'] / $maxSold) * 100, 1)
                    : 0,
            ]))
            ->all();

        $bestSellerIds = array_column($bestSellers, 'product_id');

        $slowMoving = $performance
            ->reject(fn (array $item) => in_array($item['product_id'], $bestSellerIds, true))
            ->sort(function (array $left, array $right) {
                return [$left['sold_qty'], $left['revenue'], $left['product_name']]
                    <=> [$right['sold_qty'], $right['revenue'], $right['product_name']];
            })
            ->take(5)
            ->values()
            ->map(fn (array $item, int $index) => array_merge($item, [
                'rank' => $index + 1,
                'share' => $maxSold > 0
                    ? round(($item['sold_qty'] / $maxSold) * 100, 1)
                    : 0,
                'status' => $this->slowMovingStatus($item['sold_qty']),
            ]))
            ->all();

        return [
            'best_sellers' => $bestSellers,
            'slow_moving' => $slowMoving,
        ];
    }

    private function slowMovingStatus(int $soldQty): string
    {
        if ($soldQty <= 0) {
            return 'Tidak Terjual';
        }

        if ($soldQty <= 5) {
            return 'Sangat Jarang';
        }

        if ($soldQty <= 15) {
            return 'Perlu Promo';
        }

        return 'Kurang Laris';
    }

    /**
     * Ringkasan performa outlet pada window analitik.
     */
    private function summary(
        string $tenantId,
        string $outletId,
        Carbon $start,
        Carbon $end
    ): array {
        $ordersQuery = DB::table('orders')
            ->where('tenant_id', $tenantId)
            ->where('outlet_id', $outletId)
            ->where('status', 'success')
            ->whereBetween('order_time', [$start, $end]);

        $totalOrders = (int) (clone $ordersQuery)->count();
        $totalRevenue = (int) (clone $ordersQuery)->sum('total_amount');
        $totalItems = (int) $this->orderItemsQuery($tenantId, $outletId)
            ->whereBetween('orders.order_time', [$start, $end])
            ->sum('order_items.quantity');
        $totalProfit = (int) $this->orderItemsQuery($tenantId, $outletId)
            ->whereBetween('orders.order_time', [$start, $end])
            ->selectRaw('COALESCE(SUM((order_items.unit_price - products.cogs) * order_items.quantity), 0) as profit')
            ->value('profit');

        return [
            'total_orders' => $totalOrders,
            'total_items' => $totalItems,
            'total_revenue' => $totalRevenue,
            'total_profit' => $totalProfit,
            'average_order_value' => $totalOrders > 0
                ? (int) round($totalRevenue / $totalOrders)
                : 0,
        ];
    }

    /**
     * Tren pendapatan harian (7 hari) dan bulanan (6 bulan).
     */
    private function revenue(string $tenantId, string $outletId): array
    {
        $now = now(self::REPORT_TZ);

        $dailyStart = $now->copy()->subDays(6)->startOfDay();
        $dailyEnd = $now->copy()->endOfDay();

        $dailyRows = DB::table('orders')
            ->where('tenant_id', $tenantId)
            ->where('outlet_id', $outletId)
            ->where('status', 'success')
            ->whereBetween('order_time', [
                $dailyStart->copy()->utc(),
                $dailyEnd->copy()->utc(),
            ])
            ->selectRaw($this->localDateExpression('order_time').' as bucket, SUM(total_amount) as total')
            ->groupBy('bucket')
            ->pluck('total', 'bucket');

        $dailyLabels = [];
        $dailyData = [];

        for ($daysAgo = 6; $daysAgo >= 0; $daysAgo--) {
            $date = $now->copy()->subDays($daysAgo);
            $key = $date->toDateString();

            $dailyLabels[] = $date->format('d').' '.self::MONTH_NAMES[$date->month];
            $dailyData[] = (int) ($dailyRows[$key] ?? 0);
        }

        $monthlyStart = $now->copy()->startOfMonth()->subMonths(5);
        $monthlyEnd = $now->copy()->endOfDay();

        $monthlyRows = DB::table('orders')
            ->where('tenant_id', $tenantId)
            ->where('outlet_id', $outletId)
            ->where('status', 'success')
            ->whereBetween('order_time', [
                $monthlyStart->copy()->utc(),
                $monthlyEnd->copy()->utc(),
            ])
            ->selectRaw($this->localMonthExpression('order_time').' as bucket, SUM(total_amount) as total')
            ->groupBy('bucket')
            ->pluck('total', 'bucket');

        $monthlyLabels = [];
        $monthlyData = [];

        for ($monthsAgo = 5; $monthsAgo >= 0; $monthsAgo--) {
            $month = $now->copy()->startOfMonth()->subMonths($monthsAgo);
            $key = $month->format('Y-m');

            $monthlyLabels[] = self::MONTH_NAMES[$month->month].' '.$month->format('Y');
            $monthlyData[] = (int) ($monthlyRows[$key] ?? 0);
        }

        return [
            'daily' => [
                'labels' => $dailyLabels,
                'data' => $dailyData,
            ],
            'monthly' => [
                'labels' => $monthlyLabels,
                'data' => $monthlyData,
            ],
        ];
    }

    /**
     * Rata-rata transaksi per hari dalam seminggu pada window analitik.
     */
    private function salesByDay(
        string $tenantId,
        string $outletId,
        Carbon $start,
        Carbon $end
    ): array {
        $localDate = $this->localDateExpression('order_time');

        $rows = DB::table('orders')
            ->where('tenant_id', $tenantId)
            ->where('outlet_id', $outletId)
            ->where('status', 'success')
            ->whereBetween('order_time', [$start, $end])
            ->selectRaw('
                WEEKDAY('.$this->localDateTimeExpression('order_time').') as bucket,
                COUNT(*) as total_orders,
                COUNT(DISTINCT '.$localDate.') as active_days
            ')
            ->groupBy('bucket')
            ->get()
            ->keyBy('bucket');

        $data = [];
        $totalOrders = [];

        for ($day = 0; $day <= 6; $day++) {
            $row = $rows->get($day);
            $orders = (int) ($row->total_orders ?? 0);
            $activeDays = (int) ($row->active_days ?? 0);

            $totalOrders[] = $orders;
            $data[] = $activeDays > 0 ? round($orders / $activeDays, 1) : 0;
        }

        $peakIndex = $this->maxIndex($data);
        $grandTotalOrders = array_sum($totalOrders);
        $grandActiveDays = (int) $rows->sum('active_days');
        $overallAverage = $grandActiveDays > 0
            ? $grandTotalOrders / $grandActiveDays
            : 0;
        $peakAverage = (float) ($data[$peakIndex] ?? 0);
        $percentageVsAverage = $overallAverage > 0
            ? round((($peakAverage - $overallAverage) / $overallAverage) * 100, 1)
            : 0;

        return [
            'labels' => self::DAY_SHORT_NAMES,
            'data' => $data,
            'total_orders' => $totalOrders,
            'has_data' => $grandTotalOrders > 0,
            'peak_index' => $peakIndex,
            'peak_label' => self::DAY_FULL_NAMES[$peakIndex],
            'peak_short_label' => self::DAY_SHORT_NAMES[$peakIndex],
            'peak_average' => $peakAverage,
            'percentage_vs_average' => $percentageVsAverage,
        ];
    }

    /**
     * Rata-rata order per jam per hari aktif, plus window jam tersibuk/tersepi.
     */
    private function peakHours(
        string $tenantId,
        string $outletId,
        Carbon $start,
        Carbon $end
    ): array {
        $localDateTime = $this->localDateTimeExpression('order_time');
        $localDate = $this->localDateExpression('order_time');

        $rows = DB::table('orders')
            ->where('tenant_id', $tenantId)
            ->where('outlet_id', $outletId)
            ->where('status', 'success')
            ->whereBetween('order_time', [$start, $end])
            ->selectRaw('
                HOUR('.$localDateTime.') as bucket,
                COUNT(*) as total_orders
            ')
            ->groupBy('bucket')
            ->get()
            ->keyBy('bucket');

        $activeDays = max(1, (int) DB::table('orders')
            ->where('tenant_id', $tenantId)
            ->where('outlet_id', $outletId)
            ->where('status', 'success')
            ->whereBetween('order_time', [$start, $end])
            ->selectRaw('COUNT(DISTINCT '.$localDate.') as active_days')
            ->value('active_days'));

        $labels = [];
        $data = [];
        $totalOrders = [];

        for ($hour = 0; $hour <= 23; $hour++) {
            $row = $rows->get($hour);
            $orders = (int) ($row->total_orders ?? 0);

            $labels[] = str_pad((string) $hour, 2, '0', STR_PAD_LEFT).':00';
            $totalOrders[] = $orders;
            $data[] = round($orders / $activeDays, 2);
        }

        $maxAverage = (float) ($data[$this->maxIndex($data)] ?? 0);
        $levels = [];

        foreach ($data as $value) {
            if ($maxAverage > 0 && $value >= $maxAverage) {
                $levels[] = 'peak';
            } elseif ($maxAverage > 0 && $value >= ($maxAverage * 0.4)) {
                $levels[] = 'normal';
            } else {
                $levels[] = 'low';
            }
        }

        $peakIndex = $this->maxIndex($data);
        $grandTotalOrders = array_sum($totalOrders);
        $insights = $grandTotalOrders > 0
            ? $this->hourlyInsights($data, $activeDays)
            : [];

        return [
            'labels' => $labels,
            'data' => $data,
            'total_orders' => $totalOrders,
            'has_data' => $grandTotalOrders > 0,
            'levels' => $levels,
            'active_days' => $activeDays,
            'peak_index' => $peakIndex,
            'peak_label' => $labels[$peakIndex],
            'peak_average' => $data[$peakIndex] ?? 0,
            'peak_window' => $insights[0] ?? null,
            'insights' => $insights,
        ];
    }

    /**
     * Cari 2 window jam tersibuk (tidak overlap) dan 1 window paling sepi.
     */
    private function hourlyInsights(array $hourlyAverages, int $activeDays): array
    {
        $windowTotals = [];

        for ($start = 7; $start <= 21; $start++) {
            $windowTotals[$start] = ($hourlyAverages[$start] ?? 0)
                + ($hourlyAverages[$start + 1] ?? 0);
        }

        $startsByBusy = array_keys($windowTotals);

        usort($startsByBusy, function (int $left, int $right) use ($windowTotals) {
            return $windowTotals[$right] <=> $windowTotals[$left];
        });

        $selected = [];

        foreach ($startsByBusy as $start) {
            $overlaps = false;

            foreach ($selected as $chosen) {
                if (abs($start - $chosen) < 2) {
                    $overlaps = true;
                    break;
                }
            }

            if (! $overlaps) {
                $selected[] = $start;
            }

            if (count($selected) === 2) {
                break;
            }
        }

        $quietStart = array_key_first($windowTotals);

        foreach ($windowTotals as $start => $total) {
            if ($total < $windowTotals[$quietStart]) {
                $quietStart = $start;
            }
        }

        $insights = [];

        foreach ($selected as $index => $start) {
            $averagePerHour = round($windowTotals[$start] / 2, 1);

            $insights[] = [
                'type' => $index === 0 ? 'peak' : 'busy',
                'start_hour' => $start,
                'end_hour' => $start + 2,
                'window' => $this->hourWindowLabel($start),
                'title' => $this->hourWindowTitle($start),
                'avg_orders' => $averagePerHour,
                'action' => $index === 0
                    ? 'Tempatkan staf terbaik di kasir & dapur untuk mencegah antrean panjang.'
                    : 'Siapkan bahan setengah jadi sebelum jam ramai agar penyajian lebih cepat.',
            ];
        }

        $insights[] = [
            'type' => 'quiet',
            'start_hour' => $quietStart,
            'end_hour' => $quietStart + 2,
            'window' => $this->hourWindowLabel($quietStart),
            'title' => 'Jam Sepi Pengunjung',
            'avg_orders' => round($windowTotals[$quietStart] / 2, 1),
            'action' => 'Jalankan promo Happy Hour (diskon 15% / bundling snack) untuk menarik pembeli.',
        ];

        return $insights;
    }

    /**
     * Susun kartu keputusan eksekutif dari hasil analitik.
     */
    private function decisionHighlights(
        array $bestSellers,
        array $slowMoving,
        array $peakHours,
        array $salesByDay
    ): array {
        $best = $bestSellers[0] ?? null;
        $slowest = $slowMoving[0] ?? null;
        $peakWindow = $peakHours['peak_window'] ?? null;

        return [
            'best_seller' => $best ? array_merge($best, [
                'advice' => 'Pastikan stok bahan baku aman setiap pagi sebelum toko buka.',
            ]) : null,
            'slowest_seller' => $slowest ? array_merge($slowest, [
                'advice' => $best && $slowest['sold_qty'] > 0
                    ? "Jadikan paket bundling dengan {$best['product_name']} atau jadikan promo jam sepi."
                    : 'Produk belum terjual. Evaluasi harga/resep atau hentikan produksi sementara.',
            ]) : null,
            'peak_hour' => $peakWindow ? array_merge($peakWindow, [
                'badge' => 'Peak Hour Utama',
            ]) : null,
            'busiest_day' => $salesByDay['has_data'] ? [
                'day' => $salesByDay['peak_label'],
                'short_day' => $salesByDay['peak_short_label'],
                'average_orders' => $salesByDay['peak_average'],
                'percentage_vs_average' => $salesByDay['percentage_vs_average'],
                'advice' => "Siapkan stok dan staf ekstra setiap hari {$salesByDay['peak_label']}.",
            ] : null,
        ];
    }

    private function hourWindowLabel(int $startHour): string
    {
        return sprintf(
            '%02d:00 – %02d:00 WIB',
            $startHour,
            $startHour + 2
        );
    }

    private function hourWindowTitle(int $startHour): string
    {
        if ($startHour >= 11 && $startHour <= 13) {
            return 'Puncak Makan Siang';
        }

        if ($startHour >= 17 && $startHour <= 20) {
            return 'Jam Tersibuk Harian';
        }

        if ($startHour <= 9) {
            return 'Jam Ramai Pagi';
        }

        return 'Jam Ramai Pengunjung';
    }

    private function maxIndex(array $values): int
    {
        if ($values === []) {
            return 0;
        }

        $maxIndex = 0;

        foreach ($values as $index => $value) {
            if ($value > $values[$maxIndex]) {
                $maxIndex = $index;
            }
        }

        return $maxIndex;
    }

    private function localDateExpression(string $column): string
    {
        return "DATE(CONVERT_TZ({$column}, '".self::REPORT_OFFSET_FROM."', '".self::REPORT_OFFSET_TO."'))";
    }

    private function localMonthExpression(string $column): string
    {
        return "DATE_FORMAT(CONVERT_TZ({$column}, '".self::REPORT_OFFSET_FROM."', '".self::REPORT_OFFSET_TO."'), '%Y-%m')";
    }

    private function localDateTimeExpression(string $column): string
    {
        return "CONVERT_TZ({$column}, '".self::REPORT_OFFSET_FROM."', '".self::REPORT_OFFSET_TO."')";
    }

    /**
     * Query dasar order_items yang hanya menghitung order sukses.
     */
    private function orderItemsQuery(string $tenantId, string $outletId): Builder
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
