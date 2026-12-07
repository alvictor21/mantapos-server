<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    protected $table = 'customers';

    protected $fillable = [
        'tenant_id',
        'outlet_id',
        'customer_id',
        'customer_name',
        'customer_phone',
        'visits',
        'member_status',
    ];

    protected $casts = [
        'visits' => 'integer',
    ];

    public function orders()
    {
        return $this->hasMany(Order::class, 'customer_id', 'customer_id');
    }
}
