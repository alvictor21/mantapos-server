<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    protected $table = 'orders';

    protected $fillable = [
        'tenant_id',
        'outlet_id',
        'order_id',
        'order_time',
        'customer_id',
        'customer_name',
        'total_amount',
        'payment_method',
        'status',
    ];

    protected $casts = [
        'order_time' => 'datetime',
        'total_amount' => 'integer',
    ];

    public function items()
    {
        return $this->hasMany(OrderItem::class, 'order_id', 'order_id');
    }
}
