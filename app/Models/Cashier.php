<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;

class Cashier extends Authenticatable
{
    use HasFactory;

    protected $table = 'cashiers';

    protected $fillable = [
        'tenant_id',
        'outlet_id',
        'outlet_email',
        'outlet_password',
        'cashier_pin',
        'status',
    ];

    protected $hidden = [
        'outlet_password',
    ];

    public function outlet()
    {
        return $this->belongsTo(Outlet::class, 'outlet_id', 'outlet_id');
    }

    public function tenant()
    {
        return $this->belongsTo(Tenant::class, 'tenant_id', 'tenant_id');
    }

    /**
     * Get the password for authentication (cashiers.outlet_password).
     */
    public function getAuthPassword()
    {
        return $this->outlet_password;
    }
}
