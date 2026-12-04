<?php

namespace App\Http\Controllers\Supreme;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Tenant;

class SupremeTenantController extends Controller
{
    /**
     * List all tenants with search and status filtering.
     */
    public function index(Request $request)
    {
        $query = Tenant::with(['brand', 'supervisor', 'outlets', 'subscriptions', 'billingHistories']);

        // Filter status
        if ($request->has('status') && $request->status !== 'All' && !empty($request->status)) {
            $query->where('status', strtolower($request->status));
        }

        // Search query
        if ($request->has('search') && !empty($request->search)) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('business_name', 'like', "%{$search}%")
                  ->orWhere('tenant_id', 'like', "%{$search}%")
                  ->orWhere('spv_email', 'like', "%{$search}%");
            });
        }

        $tenants = $query->latest()->get()->map(function ($tenant) {
            $brand = $tenant->brand;
            $spv = $tenant->supervisor;
            $latestSub = $tenant->subscriptions->sortByDesc('id')->first();
            $latestInvoice = $tenant->billingHistories->sortByDesc('invoice_date')->first();
            $monthlyPrice = (int) (config('plans.plans.' . $tenant->service_type . '.price_monthly') ?? 0);

            return [
                'id' => $tenant->tenant_id,
                'db_id' => $tenant->id,
                'businessName' => $tenant->business_name,
                'category' => $brand->business_category ?? 'F&B - Retail',
                'ownerName' => $spv ? trim("{$spv->spv_firstname} {$spv->spv_lastname}") : 'Supervisor',
                'ownerEmail' => $tenant->spv_email,
                'ownerPhone' => $brand->business_phone ?? '-',
                'address' => $tenant->outlets->first()->outlet_address ?? 'Belum diisi',
                'plan' => ucfirst($tenant->service_type ?? 'Starter'),
                'billingCycle' => $latestInvoice && $latestInvoice->billing_type === 'yearly' ? 'Tahunan' : 'Bulanan',
                'outlets' => $tenant->outlets->count(),
                'status' => ucfirst($tenant->status),
                'registeredDate' => $tenant->created_at ? $tenant->created_at->format('d M Y') : '-',
                'expiryDate' => $latestSub && $latestSub->due_date ? date('d M Y', strtotime($latestSub->due_date)) : '-',
                'mrr' => $monthlyPrice > 0 ? 'Rp ' . number_format($monthlyPrice, 0, ',', '.') : 'Rp 0',
                'totalRevenue' => '-',
                'lastLogin' => 'Aktif',
                'paymentMethod' => 'Transfer Bank / QRIS',
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $tenants,
            'total' => $tenants->count(),
        ]);
    }

    /**
     * Get specific tenant details.
     */
    public function show($id)
    {
        $tenant = Tenant::with(['brand', 'supervisor', 'outlets', 'subscriptions', 'invoices'])
            ->where('tenant_id', $id)
            ->orWhere('id', $id)
            ->first();

        if (!$tenant) {
            return response()->json([
                'success' => false,
                'message' => 'Tenant tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $tenant,
        ]);
    }

    /**
     * Update tenant status (Active / Suspended / Expired).
     */
    public function updateStatus(Request $request, $id)
    {
        $request->validate([
            'status' => 'required|in:active,suspended,expired,trial',
        ]);

        $tenant = Tenant::where('tenant_id', $id)->orWhere('id', $id)->first();

        if (!$tenant) {
            return response()->json([
                'success' => false,
                'message' => 'Tenant tidak ditemukan.',
            ], 404);
        }

        $tenant->status = strtolower($request->status);
        $tenant->save();

        return response()->json([
            'success' => true,
            'message' => "Status tenant {$tenant->business_name} berhasil diubah menjadi {$tenant->status}.",
            'data' => [
                'tenant_id' => $tenant->tenant_id,
                'status' => ucfirst($tenant->status),
            ],
        ]);
    }
}
