<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;

class SupervisorUser extends Authenticatable
{
    use HasFactory;

    protected $table = 'supervisor_users';

    protected $fillable = [
        'spv_username',
        'spv_password',
        'spv_firstname',
        'spv_lastname',
        'tenant_id',
        'spv_email',
    ];

    protected $hidden = [
        'spv_password',
    ];

    public function tenant()
    {
        return $this->belongsTo(Tenant::class, 'tenant_id', 'tenant_id');
    }

    public function brand()
    {
        return $this->hasOne(Brand::class, 'tenant_id', 'tenant_id');
    }

    /**
     * Kolom password supervisor bernama spv_password, bukan password.
     */
    public function getAuthPassword()
    {
        return $this->spv_password;
    }
}
