<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PushNotificationLog extends Model
{
    protected $fillable = [
        'customer_id', 'type', 'bundle_id', 'title', 'body', 'fcm_message_id', 'error',
    ];
}
