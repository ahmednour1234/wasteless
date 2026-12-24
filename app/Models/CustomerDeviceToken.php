<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerDeviceToken extends Model
{
    protected $fillable = [
        'customer_id', 'token', 'platform', 'locale', 'last_seen_at',
    ];

    protected $casts = [
        'last_seen_at' => 'datetime',
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }
}
