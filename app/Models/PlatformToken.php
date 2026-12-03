<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlatformToken extends Model
{
    protected $fillable = ['platform', 'shop_name', 'shop_cipher', 'access_token', 'refresh_token', 'access_expires_at', 'refresh_expires_at'];

    protected $hidden = ['access_token', 'refresh_token'];

    protected $casts = [
        'access_token' => 'encrypted',
        'refresh_token' => 'encrypted',
        'access_expires_at' => 'datetime',
        'refresh_expires_at' => 'datetime',
    ];
}
