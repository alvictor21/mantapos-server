<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Brand extends Model
{
    use HasFactory;

    protected $table = 'brands';

    protected $fillable = [
        'tenant_id',
        'business_name',
        'business_email',
        'business_phone',
        'business_category',
        'tarif_ppn',
        'header_struk',
        'footer_struk',
    ];

    protected $casts = [
        'tarif_ppn' => 'decimal:2',
    ];

    public function tenant()
    {
        return $this->belongsTo(Tenant::class, 'tenant_id', 'tenant_id');
    }

    public function supervisor()
    {
        return $this->hasOne(SupervisorUser::class, 'tenant_id', 'tenant_id');
    }
}
