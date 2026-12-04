<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Outlet extends Model
{
    use HasFactory;

    protected $table = 'outlets';

    protected $fillable = [
        'tenant_id',
        'outlet_name',
        'outlet_id',
        'outlet_address',
    ];

    public function tenant()
    {
        return $this->belongsTo(Tenant::class, 'tenant_id', 'tenant_id');
    }

    public function cashier()
    {
        return $this->hasOne(Cashier::class, 'outlet_id', 'outlet_id');
    }

    public function products()
    {
        return $this->hasMany(Product::class, 'outlet_id', 'outlet_id');
    }
}
