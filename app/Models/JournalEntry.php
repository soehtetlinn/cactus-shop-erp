<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A double-entry journal entry. Drafts can be edited freely; posting checks that
 * debits equal credits and that the date is after the lock date. Posted entries
 * are never edited or deleted — they are reversed instead.
 */
class JournalEntry extends Model
{
    public const DRAFT = 'draft';

    public const POSTED = 'posted';

    protected $fillable = ['journal_id', 'date', 'reference', 'memo', 'source_type', 'source_id', 'source_kind', 'created_by'];

    protected $attributes = ['state' => self::DRAFT];

    protected $casts = ['date' => 'date', 'posted_at' => 'datetime'];

    protected static function booted(): void
    {
        static::creating(function (JournalEntry $entry) {
            $entry->date ??= now()->toDateString();
            $entry->created_by ??= auth()->id();
        });

        static::updating(function (JournalEntry $entry) {
            if ($entry->getOriginal('state') === self::POSTED && $entry->state === self::POSTED
                && $entry->isDirty(['journal_id', 'date', 'source_type', 'source_id'])) {
                throw new \RuntimeException('Posted entries cannot be changed. Reverse it instead.');
            }
        });

        static::deleting(function (JournalEntry $entry) {
            if ($entry->state === self::POSTED) {
                throw new \RuntimeException("Entry {$entry->number} is posted and cannot be deleted. Reverse it instead.");
            }
        });
    }

    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(JournalItem::class);
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function reversedEntry(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversed_entry_id');
    }

    public function scopePosted(Builder $q): Builder
    {
        return $q->where('state', self::POSTED);
    }

    public function scopeDateBetween(Builder $q, ?string $from, ?string $to): Builder
    {
        return $q->when($from, fn ($q) => $q->whereDate('date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('date', '<=', $to));
    }

    public static function lockDate(): ?Carbon
    {
        $value = Setting::get('accounting_lock_date');

        return filled($value) ? Carbon::parse($value)->startOfDay() : null;
    }

    public static function isLocked(Carbon|string $date): bool
    {
        $lock = self::lockDate();

        return $lock !== null && Carbon::parse($date)->startOfDay()->lte($lock);
    }

    public function totalDebit(): float
    {
        return round((float) $this->items()->sum('debit'), 2);
    }

    public function totalCredit(): float
    {
        return round((float) $this->items()->sum('credit'), 2);
    }

    public function isBalanced(): bool
    {
        return abs($this->totalDebit() - $this->totalCredit()) < 0.005 && $this->totalDebit() > 0;
    }

    public function isPosted(): bool
    {
        return $this->state === self::POSTED;
    }

    public function post(): void
    {
        if ($this->isPosted()) {
            return;
        }
        if ($this->items()->where('debit', '>', 0)->where('credit', '>', 0)->exists()) {
            throw new \RuntimeException('A line cannot have both a debit and a credit.');
        }
        if (! $this->isBalanced()) {
            throw new \RuntimeException(sprintf('Entry is not balanced: debit %.2f, credit %.2f.', $this->totalDebit(), $this->totalCredit()));
        }
        if (self::isLocked($this->date)) {
            throw new \RuntimeException('The date '.$this->date->toDateString().' is on or before the lock date ('.self::lockDate()->toDateString().').');
        }

        DB::transaction(function () {
            $this->number ??= $this->nextNumber();
            $this->forceFill(['state' => self::POSTED, 'posted_at' => now()])->save();
        });
    }

    public function resetToDraft(): void
    {
        if (! $this->isPosted()) {
            return;
        }
        if (self::isLocked($this->date)) {
            throw new \RuntimeException('This entry is in a locked period. Reverse it instead.');
        }
        $this->forceFill(['state' => self::DRAFT, 'posted_at' => null])->saveQuietly();
    }

    /** Create and post the mirror entry (debits ↔ credits). */
    public function reverse(?string $date = null, ?string $kind = null): self
    {
        if (! $this->isPosted()) {
            throw new \RuntimeException('Only posted entries can be reversed.');
        }

        $date = $date ?? now()->toDateString();
        if (self::isLocked($date)) {
            $date = self::lockDate()->addDay()->toDateString();
        }

        return DB::transaction(function () use ($date, $kind) {
            $reversal = self::create([
                'journal_id' => $this->journal_id,
                'date' => $date,
                'reference' => $this->reference,
                'memo' => 'Reversal of '.($this->number ?? '#'.$this->id),
                'source_type' => $this->source_type,
                'source_id' => $this->source_id,
                'source_kind' => $kind ?? (($this->source_kind ?? 'manual').'_reversal'),
            ]);
            $reversal->forceFill(['reversed_entry_id' => $this->id])->save();

            foreach ($this->items as $item) {
                $reversal->items()->create([
                    'account_id' => $item->account_id,
                    'label' => $item->label,
                    'partner' => $item->partner,
                    'debit' => $item->credit,
                    'credit' => $item->debit,
                ]);
            }
            $reversal->post();

            return $reversal;
        });
    }

    private function nextNumber(): string
    {
        $prefix = ($this->journal?->code ?? 'MISC').'/'.$this->date->format('Y').'/';
        $last = self::where('number', 'like', $prefix.'%')->lockForUpdate()->orderByDesc('number')->value('number');
        $seq = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $seq, 5, '0', STR_PAD_LEFT);
    }
}
