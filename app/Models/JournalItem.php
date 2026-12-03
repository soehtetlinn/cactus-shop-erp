<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JournalItem extends Model
{
    protected $fillable = ['journal_entry_id', 'account_id', 'label', 'partner', 'debit', 'credit'];

    protected $attributes = ['debit' => 0, 'credit' => 0];

    protected $casts = ['debit' => 'decimal:2', 'credit' => 'decimal:2'];

    protected static function booted(): void
    {
        $guard = function (JournalItem $item) {
            if ($item->entry?->isPosted()) {
                throw new \RuntimeException('Lines of a posted entry cannot be changed.');
            }
        };
        static::saving($guard);
        static::deleting($guard);
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
