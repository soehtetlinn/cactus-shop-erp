<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Journal extends Model
{
    public const TYPES = ['sale' => 'Sales', 'purchase' => 'Purchase', 'bank' => 'Bank', 'cash' => 'Cash', 'general' => 'Miscellaneous'];

    protected $fillable = ['code', 'name', 'type', 'default_account_id'];

    public function defaultAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'default_account_id');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(JournalEntry::class);
    }

    public static function byCode(string $code): ?self
    {
        return static::where('code', $code)->first();
    }
}
