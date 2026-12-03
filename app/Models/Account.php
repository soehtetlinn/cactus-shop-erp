<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Chart of accounts entry. */
class Account extends Model
{
    public const TYPES = [
        'asset' => 'Asset',
        'liability' => 'Liability',
        'equity' => 'Equity',
        'income' => 'Income',
        'expense' => 'Expense',
    ];

    protected $fillable = ['code', 'name', 'name_th', 'type', 'subtype', 'active', 'note'];

    protected $attributes = ['active' => true];

    protected $casts = ['active' => 'boolean'];

    public function items(): HasMany
    {
        return $this->hasMany(JournalItem::class);
    }

    /** Assets and expenses grow on the debit side. */
    public function isDebitNormal(): bool
    {
        return in_array($this->type, ['asset', 'expense'], true);
    }

    public static function byCode(string $code): ?self
    {
        return static::where('code', $code)->first();
    }

    public function getLabelAttribute(): string
    {
        return "{$this->code} {$this->name}";
    }

    /**
     * Balance from posted items, in the account's natural sign (positive = normal balance).
     */
    public function balance(?string $from = null, ?string $to = null): float
    {
        $row = JournalItem::query()
            ->where('account_id', $this->id)
            ->whereHas('entry', fn (Builder $q) => $q->posted()->dateBetween($from, $to))
            ->selectRaw('COALESCE(SUM(debit),0) d, COALESCE(SUM(credit),0) c')
            ->first();

        $net = (float) $row->d - (float) $row->c;

        return round($this->isDebitNormal() ? $net : -$net, 2);
    }
}
