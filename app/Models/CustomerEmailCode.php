<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerEmailCode extends Model
{
    public const TYPE_VERIFY = 'verify';
    public const TYPE_RESET  = 'reset';

    protected $fillable = [
        'email', 'type', 'code_hash', 'attempts', 'expires_at', 'used_at',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'used_at'    => 'datetime',
    ];
}
