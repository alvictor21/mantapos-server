<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    protected $table = 'products';

     protected $fillable = [
        'tenant_id',
        'outlet_id',
        'product_name',
        'product_id',
        'category',
        'stock',
        'cogs',
        'price',
        'status',
        'gambar_produk',
    ];

    public function outlets()
    {
        return $this->belongsTo(Outlet::class, 'outlet_id', 'outlet_id');
    }
}
