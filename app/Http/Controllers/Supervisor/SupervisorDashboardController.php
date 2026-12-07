<?php

namespace App\Http\Controllers\Supervisor;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Outlet;
use App\Models\SupervisorUser;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class SupervisorDashboardController extends Controller
{
    private const PERIODS = ['today', '7d', '30d'];

    /**
     * Ringkasan konsolidasi seluruh outlet milik tenant supervisor.
     * GET /api/supervisor/dashboard?period=today|7d|30d
     */
    public function index(Request $request): JsonResponse
    {
        $tenantId = $this->tenantId($request);

        if (! $tenantId) {
            return $this->unauthorized();
        }

        $period = $request->query('period', 'today');
        $period = in_array($period, self::PERIODS, true) ? $period : 'today';

        [$start, $end] = $this->periodRange($period);
        [$previousStart, $previousEnd] = $this->previousPeriodRange($period);

        // Outlet adalah sumber relasi utama: semua transaksi dikelompokkan per outlet_id.
        $outlets = Outlet::query()
            ->where('tenant_id', $tenantId)
            ->orderBy('outlet_name')
            ->get(['outlet_id', 'outlet_name']);

        $outletIds = $outlets->pluck('outlet_id')->all();

        $current = $this->salesByOutlet($tenantId, $outletIds, $start, $end);
        $previous = $this->salesByOutlet($tenantId, $outletIds, $previousStart, $previousEnd);

        $currentSales = (int) $current->sum('total');
        $currentOrders = (int) $current->sum('orders');
        $previousSales = (int) $previous->sum('total');
        $previousOrders = (int) $previous->sum('orders');

        $currentAov = $currentOrders > 0 ? (int) round($currentSales / $currentOrders) : 0;
        $previousAov = $previousOrders > 0 ? (int) round($previousSales / $previousOrders) : 0;

        $branches = $this->branches($outlets, $current);
        $topBranch = $branches->first();
        $previousTopSales = $topBranch
            ? (int) ($previous->get($topBranch['outlet_id'])->total ?? 0)
            : 0;

        return response()->json([
            'success' => true,
            'data' => [
                'period' => $period,
                'outlet_count' => $outlets->count(),
                'stats' => [
                    'sales' => $this->statItem($currentSales, $previousSales),
                    'orders' => $this->statItem($currentOrders, $previousOrders),
                    'top_branch' => array_merge(
                        $this->statItem((int) ($topBranch['sales'] ?? 0), $previousTopSales),
                        [
                            'outlet_id' => $topBranch['outlet_id'] ?? null,
                            'name' => $topBranch['name'] ?? '-',
                            'share' => $topBranch && $currentSales > 0
                                ? round(($topBranch['sales'] / $currentSales) * 100, 1)
                                : 0,
                        ]
                    ),
                    'aov' => $this->statItem($currentAov, $previousAov),
                ],
                'branch_comparison' => [
                    'labels' => $branches->pluck('name')->all(),
                    'outlet_ids' => $branches->pluck('outlet_id')->all(),
                    'sales' => $branches->pluck('sales')->all(),
                    'total_sales' => $currentSales,
                ],
                'hourly_trend' => $this->hourlyTrend($tenantId, $outletIds, $start, $end),
            ],
        ]);
    }

    /**
     * Ambil total omset dan jumlah order per outlet pada rentang waktu tertentu.
     */
    private function salesByOutlet(
        string $tenantId,
        array $outletIds,
        Carbon $start,
        Carbon $end
    ): Collection {
        if (empty($outletIds)) {
            return collect();
        }

        return Order::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('outlet_id', $outletIds)
            ->where('status', 'success')
            ->whereBetween('order_time', [$start, $end])
            ->selectRaw('outlet_id, COALESCE(SUM(total_amount), 0) as total, COUNT(*) as orders')
            ->groupBy('outlet_id')
            ->get()
            ->keyBy('outlet_id');
    }

    /**
     * Daftar cabang diurutkan berdasarkan omset periode berjalan.
     */
    private function branches(Collection $outlets, Collection $sales): Collection
    {
        return $outlets
            ->map(fn (Outlet $outlet) => [
                'outlet_id' => $outlet->outlet_id,
                'name' => $outlet->outlet_name,
                'sales' => (int) ($sales->get($outlet->outlet_id)->total ?? 0),
            ])
            ->sortByDesc('sales')
            ->values();
    }

    /**
     * Tren omset gabungan per 3 jam (8 bucket) sesuai periode aktif.
     */
    private function hourlyTrend(
        string $tenantId,
        array $outletIds,
        Carbon $start,
        Carbon $end
    ): array {
        $rows = empty($outletIds) ? collect() : Order::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('outlet_id', $outletIds)
            ->where('status', 'success')
            ->whereBetween('order_time', [$start, $end])
            ->selectRaw('HOUR(order_time) as hour, COALESCE(SUM(total_amount), 0) as total')
            ->groupBy('hour')
            ->pluck('total', 'hour');

        $labels = [];
        $sales = [];

        for ($bucket = 0; $bucket < 8; $bucket++) {
            $startHour = $bucket * 3;
            $labels[] = str_pad((string) $startHour, 2, '0', STR_PAD_LEFT).':00';
            $total = 0;

            for ($hour = $startHour; $hour < $startHour + 3; $hour++) {
                $total += (int) ($rows[$hour] ?? 0);
            }

            $sales[] = $total;
        }

        $peakIndex = array_search(max($sales), $sales, true);

        return [
            'labels' => $labels,
            'sales' => $sales,
            'peak' => array_sum($sales) > 0
                ? ['label' => $labels[$peakIndex], 'value' => $sales[$peakIndex]]
                : null,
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
            'previous' => $previous,
            'change' => $change,
            'is_positive' => $change >= 0,
        ];
    }

    private function periodRange(string $period): array
    {
        return match ($period) {
            '7d' => [now()->subDays(6)->startOfDay(), now()->endOfDay()],
            '30d' => [now()->subDays(29)->startOfDay(), now()->endOfDay()],
            default => [now()->startOfDay(), now()->endOfDay()],
        };
    }

    private function previousPeriodRange(string $period): array
    {
        return match ($period) {
            '7d' => [now()->subDays(13)->startOfDay(), now()->subDays(7)->endOfDay()],
            '30d' => [now()->subDays(59)->startOfDay(), now()->subDays(30)->endOfDay()],
            default => [now()->subDay()->startOfDay(), now()->subDay()->endOfDay()],
        };
    }

    private function tenantId(Request $request): ?string
    {
        $decoded = $request->attributes->get('supervisor_user');

        if (! $decoded || ($decoded['role'] ?? '') !== 'supervisor') {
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
}
