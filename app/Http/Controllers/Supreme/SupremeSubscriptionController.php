<?php

namespace App\Http\Controllers\Supreme;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\BillingHistory;
use App\Models\Subscription;
use App\Models\TenantSubscription;
use App\Models\Tenant;
use Carbon\Carbon;

class SupremeSubscriptionController extends Controller
{
    /**
     * Get plan metrics, active subscriptions, and statistics.
     */
    public function index(Request $request)
    {
        // 1. Plan breakdown counts — harga & fitur diambil dari config/plans.php
        $planMeta = [
            'starter'      => ['color' => '#0B5968', 'badge' => 'Starter'],
            'business'     => ['color' => '#20B8AD', 'badge' => 'Best Seller'],
            'professional' => ['color' => '#7658D6', 'badge' => 'Populer'],
            'enterprise'   => ['color' => '#F4B740', 'badge' => 'Skala Besar'],
        ];

        $plansDefinition = collect(config('plans.plans', []))
            ->map(function (array $plan, string $key) use ($planMeta) {
                return [
                    'name'      => $plan['name'],
                    'price'     => 'Rp ' . number_format($plan['price_monthly'], 0, ',', '.'),
                    'raw_price' => $plan['price_monthly'],
                    'period'    => '/ bulan',
                    'features'  => $plan['features'],
                    'color'     => $planMeta[$key]['color'] ?? '#0B5968',
                    'badge'     => $planMeta[$key]['badge'] ?? ucfirst($key),
                ];
            })
            ->values()
            ->all();

        $plans = array_map(function ($p) {
            $count = Tenant::where('service_type', strtolower($p['name']))->count();
            return array_merge($p, [
                'tenantsCount' => $count,
                'mrrShare' => 'Rp ' . number_format($count * $p['raw_price'], 0, ',', '.'),
            ]);
        }, $plansDefinition);

        // 2. Subscriptions list
        $subscriptions = Subscription::with('tenant')->latest()->get()->map(function ($sub) {
            $now = Carbon::now();
            $due = $sub->due_date ? Carbon::parse($sub->due_date) : $now->copy()->addDays(30);
            $daysLeft = (int)$now->diffInDays($due, false);

            $monthlyPrice = (int) (config('plans.plans.' . $sub->service_type . '.price_monthly') ?? 0);
            $latestInvoice = BillingHistory::where('tenant_id', $sub->tenant_id)
                ->latest('invoice_date')
                ->first();

            $statusText = 'Active';
            if ($daysLeft <= 0) {
                $statusText = 'Expired';
            } elseif ($daysLeft <= 14) {
                $statusText = 'Expiring Soon';
            }

            return [
                'id' => 'SUB-' . str_pad($sub->id, 4, '0', STR_PAD_LEFT),
                'db_id' => $sub->id,
                'tenant_id' => $sub->tenant_id,
                'tenantName' => $sub->tenant->business_name ?? $sub->business_name ?? 'Tenant ' . $sub->tenant_id,
                'plan' => ucfirst($sub->service_type),
                'cycle' => $latestInvoice && $latestInvoice->billing_type === 'yearly' ? 'Tahunan' : 'Bulanan',
                'amount' => 'Rp ' . number_format($monthlyPrice, 0, ',', '.'),
                'startDate' => $sub->active_date ? Carbon::parse($sub->active_date)->format('d M Y') : '-',
                'expiryDate' => $sub->due_date ? Carbon::parse($sub->due_date)->format('d M Y') : '-',
                'daysLeft' => max(0, $daysLeft),
                'autoRenew' => true,
                'status' => $statusText,
            ];
        });

        return response()->json([
            'success' => true,
            'data' => [
                'plans' => $plans,
                'subscriptions' => $subscriptions,
            ],
        ]);
    }

    /**
     * Get invoice payment history.
     */
    public function invoices(Request $request)
    {
        // Faktur hasil simulasi pembayaran supervisor (tabel baru).
        $billingHistories = BillingHistory::with('tenant')->latest('invoice_date')->get()->map(function ($inv) {
            return [
                'id' => $inv->invoice_number,
                'db_id' => $inv->id,
                'tenant_id' => $inv->tenant_id,
                'tenantName' => $inv->tenant->business_name ?? 'Tenant ' . $inv->tenant_id,
                'plan' => ucfirst($inv->service_type),
                'amount' => 'Rp ' . number_format($inv->nominal, 0, ',', '.'),
                'date' => $inv->invoice_date ? Carbon::parse($inv->invoice_date)->format('d M Y') : '-',
                'dueDate' => $inv->period_end ? Carbon::parse($inv->period_end)->format('d M Y') : '-',
                'method' => strtoupper($inv->payment_method),
                'status' => $inv->status === 'paid' ? 'Paid' : ($inv->status === 'failed' ? 'Failed' : 'Pending'),
            ];
        });

        // Data lama yang masih tersimpan di tenant_subscriptions.
        $legacyInvoices = TenantSubscription::with('tenant')->latest()->get()->map(function ($inv) {
            return [
                'id' => $inv->invoice,
                'db_id' => $inv->id,
                'tenant_id' => $inv->tenant_id,
                'tenantName' => $inv->tenant->business_name ?? 'Tenant ' . $inv->tenant_id,
                'plan' => ucfirst($inv->service_type),
                'amount' => 'Rp ' . number_format($inv->nominal, 0, ',', '.'),
                'date' => $inv->invoice_date ? Carbon::parse($inv->invoice_date)->format('d M Y') : ($inv->created_at ? $inv->created_at->format('d M Y') : '-'),
                'dueDate' => $inv->due_date ? Carbon::parse($inv->due_date)->format('d M Y') : '-',
                'method' => strtoupper($inv->payment_method),
                'status' => $inv->status === 'accepted' ? 'Paid' : ($inv->status === 'rejected' ? 'Failed' : 'Pending'),
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $billingHistories->concat($legacyInvoices)->all(),
        ]);
    }

    /**
     * Extend / Renew tenant subscription.
     */
    public function renew(Request $request, $id)
    {
        $sub = Subscription::where('id', $id)->orWhere('tenant_id', $id)->first();

        if (!$sub) {
            return response()->json([
                'success' => false,
                'message' => 'Subscription tidak ditemukan.',
            ], 404);
        }

        $extensionMonths = $request->input('months', 1);
        $currentDue = $sub->due_date ? Carbon::parse($sub->due_date) : Carbon::now();
        $baseDate = $currentDue->isPast() ? Carbon::now() : $currentDue;

        $newDue = $baseDate->addMonths($extensionMonths);
        $sub->due_date = $newDue;
        $sub->status = 'active';
        $sub->save();

        return response()->json([
            'success' => true,
            'message' => "Masa aktif subscription berhasil diperpanjang hingga {$newDue->format('d M Y')}.",
            'data' => $sub,
        ]);
    }
}
