<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** OAuth connection to one marketplace shop. Tokens are encrypted at rest. */
class PlatformToken extends Model
{
    protected $fillable = ['platform', 'shop_name', 'shop_cipher', 'shop_id', 'access_token', 'refresh_token', 'access_expires_at', 'refresh_expires_at',
        'last_synced_at', 'last_stock_synced_at', 'last_error', 'last_summary', 'alerted_at'];

    protected $hidden = ['access_token', 'refresh_token'];

    protected $casts = [
        'access_token' => 'encrypted',
        'refresh_token' => 'encrypted',
        'access_expires_at' => 'datetime',
        'refresh_expires_at' => 'datetime',
        'last_synced_at' => 'datetime',
        'last_stock_synced_at' => 'datetime',
        'alerted_at' => 'datetime',
        'last_summary' => 'array',
    ];

    public static function for(string $platform): ?self
    {
        return static::where('platform', $platform)->latest('id')->first();
    }

    public function accessExpiresSoon(int $minutes = 60): bool
    {
        return ! $this->access_expires_at || $this->access_expires_at->lt(now()->addMinutes($minutes));
    }
}
