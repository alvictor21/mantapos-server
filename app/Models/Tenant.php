<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Tenant extends Model
{
    use HasFactory;

    protected $table = 'tenants';

    protected $fillable = [
        'tenant_id',
        'business_name',
        'spv_email',
        'service_type',
        'status',
    ];

    public function supervisor()
    {
        return $this->hasOne(SupervisorUser::class, 'tenant_id', 'tenant_id');
    }

    public function brand()
    {
        return $this->hasOne(Brand::class, 'tenant_id', 'tenant_id');
    }

    public function outlets()
    {
        return $this->hasMany(Outlet::class, 'tenant_id', 'tenant_id');
    }

    public function subscriptions()
    {
        return $this->hasMany(Subscription::class, 'tenant_id', 'tenant_id');
    }

    public function invoices()
    {
        return $this->hasMany(TenantSubscription::class, 'tenant_id', 'tenant_id');
    }

    public function billingHistories()
    {
        return $this->hasMany(BillingHistory::class, 'tenant_id', 'tenant_id');
    }
}
