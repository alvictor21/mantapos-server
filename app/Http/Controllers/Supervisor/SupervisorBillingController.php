<?php

namespace App\Http\Controllers\Supervisor;

use App\Http\Controllers\Controller;
use App\Models\BillingHistory;
use App\Models\Subscription;
use App\Models\SupervisorUser;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;

class SupervisorBillingController extends Controller
{
    /**
     * Ringkasan langganan + daftar paket + riwayat faktur milik tenant yang login.
     * GET /api/supervisor/billing
     */
    public function index(Request $request): JsonResponse
    {
        $user = $this->authenticatedUser($request);

        if (!$user || !$user->tenant) {
            return $this->unauthorized();
        }

        $tenant = $user->tenant;

        // Akun lama mungkin belum punya baris subscription; dibuat otomatis sebagai trial.
        $subscription = Subscription::firstOrCreate(
            ['tenant_id' => $tenant->tenant_id],
            [
                'business_name' => $tenant->business_name,
                'service_type'  => 'trial',
                'status'        => 'active',
                'active_date'   => now(),
                'due_date'      => now()->addDays(config('plans.trial_days', 14)),
            ]
        );

        if ($subscription->service_type !== $tenant->service_type) {
            $subscription->service_type = $tenant->service_type;
            $subscription->status = $tenant->status;
            $subscription->save();
        }

        $latestInvoice = BillingHistory::where('tenant_id', $tenant->tenant_id)
            ->latest('invoice_date')
            ->first();

        $billingType = $latestInvoice?->billing_type ?? 'monthly';
        $planKey = $tenant->service_type;
        $plan = config("plans.plans.{$planKey}");
        $monthlyPrice = (int) ($plan['price_monthly'] ?? 0);
        $price = $billingType === 'yearly' ? $monthlyPrice * 12 : $monthlyPrice;

        $dueDate = $subscription->due_date ? Carbon::parse($subscription->due_date) : null;

        return response()->json([
            'success' => true,
            'data' => [
                'subscription' => [
                    'plan'           => $planKey,
                    'plan_name'      => $plan['name'] ?? ucfirst($planKey),
                    'status'         => $subscription->status,
                    'billing_type'   => $billingType,
                    'price_monthly'  => $monthlyPrice,
                    'price'          => $price,
                    'formatted_price' => $this->rupiah($price),
                    'active_date'    => $subscription->active_date ? Carbon::parse($subscription->active_date)->format('d M Y') : null,
                    'due_date'       => $dueDate?->format('d M Y'),
                    'days_remaining' => $dueDate ? max(0, (int) now()->diffInDays($dueDate, false)) : null,
                    'outlets'        => $plan['outlets'] ?? '-',
                    'trial_days'     => (int) config('plans.trial_days', 14),
                ],
                'plans' => $this->plans(),
                'invoices' => $this->invoices($tenant->tenant_id),
            ],
        ]);
    }

    /**
     * Simulasi pembayaran: pilih paket + siklus, langsung lunas & masuk riwayat tagihan.
     * POST /api/supervisor/billing/upgrade
     */
    public function upgrade(Request $request): JsonResponse
    {
        $user = $this->authenticatedUser($request);

        if (!$user || !$user->tenant) {
            return $this->unauthorized();
        }

        $planKeys = implode(',', array_keys(config('plans.plans', [])));

        $validator = Validator::make($request->all(), [
            'service_type'   => "required|string|in:{$planKeys}",
            'billing_type'   => 'required|in:monthly,yearly',
            'payment_method' => 'nullable|in:simulation,transfer,qris,credit_card',
        ], [
            'service_type.required' => 'Paket layanan wajib dipilih.',
            'service_type.in'       => 'Paket layanan tidak valid.',
            'billing_type.required' => 'Tipe pembayaran wajib dipilih.',
            'billing_type.in'       => 'Tipe pembayaran tidak valid.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal.',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $data = $validator->validated();
        $planKey = $data['service_type'];
        $billingType = $data['billing_type'];
        $paymentMethod = $data['payment_method'] ?? 'simulation';

        $plan = config("plans.plans.{$planKey}");
        $monthlyPrice = (int) $plan['price_monthly'];
        $nominal = $billingType === 'yearly' ? $monthlyPrice * 12 : $monthlyPrice;

        $now = now();
        $periodEnd = $billingType === 'yearly'
            ? $now->copy()->addYear()
            : $now->copy()->addMonth();

        try {
            DB::beginTransaction();

            $tenant = $user->tenant;
            $tenant->service_type = $planKey;
            $tenant->status = 'active';
            $tenant->save();

            $subscription = Subscription::firstOrNew(['tenant_id' => $tenant->tenant_id]);
            $subscription->fill([
                'business_name' => $tenant->business_name,
                'service_type'  => $planKey,
                'status'        => 'active',
                'active_date'   => $now,
                'due_date'      => $periodEnd,
            ])->save();

            $invoice = BillingHistory::create([
                'tenant_id'      => $tenant->tenant_id,
                'invoice_number' => $this->generateInvoiceNumber(),
                'service_type'   => $planKey,
                'billing_type'   => $billingType,
                'nominal'        => $nominal,
                'payment_method' => $paymentMethod,
                'status'         => 'paid',
                'invoice_date'   => $now,
                'period_start'   => $now->toDateString(),
                'period_end'     => $periodEnd->toDateString(),
                'paid_at'        => $now,
                'description'    => 'Langganan MantaPOS ' . $plan['name']
                    . ' (' . ($billingType === 'yearly' ? 'Pembayaran Tahunan' : 'Pembayaran Bulanan') . ')',
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Pembayaran simulasi berhasil. Paket ' . $plan['name'] . ' aktif hingga '
                    . $periodEnd->format('d M Y') . '.',
                'data' => [
                    'invoice' => [
                        'invoiceNo' => $invoice->invoice_number,
                        'amount'    => $this->rupiah($nominal),
                        'status'    => 'Paid',
                    ],
                    'plan'       => $planKey,
                    'plan_name'  => $plan['name'],
                    'due_date'   => $periodEnd->format('d M Y'),
                    'tenant'     => [
                        'service_type' => $tenant->service_type,
                        'status'       => $tenant->status,
                    ],
                ],
            ], 201);
        } catch (Throwable $e) {
            DB::rollBack();
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Pembayaran gagal diproses. Silakan coba kembali.',
            ], 500);
        }
    }

    /**
     * Daftar paket berbayar dengan harga bulanan & tahunan (bulanan x 12).
     */
    private function plans(): array
    {
        return collect(config('plans.plans', []))
            ->map(function (array $plan, string $key) {
                $monthly = (int) $plan['price_monthly'];

                return [
                    'key'           => $key,
                    'name'          => $plan['name'],
                    'description'   => $plan['description'],
                    'outlets'       => $plan['outlets'],
                    'features'      => $plan['features'],
                    'price_monthly' => $monthly,
                    'price_yearly'  => $monthly * 12,
                    'formatted_monthly' => $this->rupiah($monthly),
                    'formatted_yearly'  => $this->rupiah($monthly * 12),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Faktur/tagihan hanya untuk tenant yang sedang login.
     */
    private function invoices(string $tenantId): array
    {
        return BillingHistory::where('tenant_id', $tenantId)
            ->latest('invoice_date')
            ->get()
            ->map(function (BillingHistory $invoice) {
                return [
                    'invoiceNo'  => $invoice->invoice_number,
                    'date'       => $invoice->invoice_date?->format('d M Y'),
                    'description'=> $invoice->description,
                    'amount'     => $this->rupiah((int) $invoice->nominal),
                    'rawAmount'  => (int) $invoice->nominal,
                    'plan'       => ucfirst($invoice->service_type),
                    'billingType'=> $invoice->billing_type,
                    'method'     => strtoupper($invoice->payment_method),
                    'status'     => ucfirst($invoice->status),
                ];
            })
            ->all();
    }

    private function authenticatedUser(Request $request): ?SupervisorUser
    {
        $decoded = $request->attributes->get('supervisor_user');

        if (!$decoded || ($decoded['role'] ?? '') !== 'supervisor') {
            return null;
        }

        return SupervisorUser::with('tenant')->find($decoded['id'] ?? null);
    }

    private function unauthorized(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Unauthenticated. Sesi login supervisor tidak ditemukan.',
        ], 401);
    }

    private function rupiah(int $value): string
    {
        return 'Rp ' . number_format($value, 0, ',', '.');
    }

    private function generateInvoiceNumber(): string
    {
        do {
            $number = 'INV-' . now()->format('Ymd') . '-' . strtoupper(Str::random(6));
        } while (BillingHistory::where('invoice_number', $number)->exists());

        return $number;
    }
}
