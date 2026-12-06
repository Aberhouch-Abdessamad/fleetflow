<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserNotificationPreference extends Model
{
    protected $fillable = ['user_id', 'event', 'in_app', 'email', 'sms'];

    protected function casts(): array
    {
        return ['in_app' => 'boolean', 'email' => 'boolean', 'sms' => 'boolean'];
    }
}
