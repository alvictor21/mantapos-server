<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BillingHistory extends Model
{
    use HasFactory;

    protected $table = 'billing_histories';

    protected $fillable = [
        'tenant_id',
        'invoice_number',
        'service_type',
        'billing_type',
        'nominal',
        'payment_method',
        'status',
        'invoice_date',
        'period_start',
        'period_end',
        'paid_at',
        'description',
    ];

    protected $casts = [
        'invoice_date' => 'datetime',
        'period_start' => 'date',
        'period_end' => 'date',
        'paid_at' => 'datetime',
    ];

    public function tenant()
    {
        return $this->belongsTo(Tenant::class, 'tenant_id', 'tenant_id');
    }
}
