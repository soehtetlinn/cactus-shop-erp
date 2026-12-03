<?php

namespace App\Accounting;

use App\Models\Account;
use App\Models\JournalItem;
use Illuminate\Support\Collection;

/** Accounting reports from posted entries only. Dates are Y-m-d strings. */
class Reports
{
    public const TYPES = [
        'trial_balance' => 'Trial balance',
        'profit_loss' => 'Profit & loss',
        'balance_sheet' => 'Balance sheet',
        'general_ledger' => 'General ledger',
    ];

    /** Sum of posted debits/credits per account id, optionally limited by date. */
    private function sums(?string $from, ?string $to): Collection
    {
        return JournalItem::query()
            ->join('journal_entries as e', 'e.id', '=', 'journal_items.journal_entry_id')
            ->where('e.state', 'posted')
            ->when($from, fn ($q) => $q->whereDate('e.date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('e.date', '<=', $to))
            ->groupBy('journal_items.account_id')
            ->selectRaw('journal_items.account_id, SUM(journal_items.debit) d, SUM(journal_items.credit) c')
            ->get()
            ->keyBy('account_id');
    }

    private static function natural(Account $a, float $d, float $c): float
    {
        return round($a->isDebitNormal() ? $d - $c : $c - $d, 2);
    }

    /** @return array{rows: array, totals: array} */
    public function trialBalance(?string $from, ?string $to): array
    {
        $sums = $this->sums($from, $to);
        $rows = [];
        $td = $tc = 0.0;
        foreach (Account::orderBy('code')->get() as $a) {
            $s = $sums->get($a->id);
            if (! $s) {
                continue;
            }
            $net = round((float) $s->d - (float) $s->c, 2);
            $rows[] = [
                'code' => $a->code, 'name' => $a->name, 'type' => $a->type,
                'debit' => round((float) $s->d, 2), 'credit' => round((float) $s->c, 2),
                'balance_debit' => $net > 0 ? $net : 0.0, 'balance_credit' => $net < 0 ? -$net : 0.0,
            ];
            $td += max($net, 0);
            $tc += max(-$net, 0);
        }

        return ['rows' => $rows, 'totals' => ['balance_debit' => round($td, 2), 'balance_credit' => round($tc, 2)]];
    }

    public function profitAndLoss(?string $from, ?string $to): array
    {
        $sums = $this->sums($from, $to);
        $section = function (string $type) use ($sums) {
            $rows = [];
            foreach (Account::where('type', $type)->orderBy('code')->get() as $a) {
                $s = $sums->get($a->id);
                $amount = $s ? self::natural($a, (float) $s->d, (float) $s->c) : 0.0;
                if ($amount != 0) {
                    $rows[] = ['code' => $a->code, 'name' => $a->name, 'amount' => $amount];
                }
            }

            return $rows;
        };
        $income = $section('income');
        $expense = $section('expense');
        $ti = round(array_sum(array_column($income, 'amount')), 2);
        $te = round(array_sum(array_column($expense, 'amount')), 2);

        return ['income' => $income, 'expense' => $expense, 'total_income' => $ti, 'total_expense' => $te, 'net_profit' => round($ti - $te, 2)];
    }

    public function balanceSheet(?string $asOf): array
    {
        $sums = $this->sums(null, $asOf);
        $out = [];
        foreach (['asset', 'liability', 'equity'] as $type) {
            $rows = [];
            foreach (Account::where('type', $type)->orderBy('code')->get() as $a) {
                $s = $sums->get($a->id);
                $amount = $s ? self::natural($a, (float) $s->d, (float) $s->c) : 0.0;
                if ($amount != 0) {
                    $rows[] = ['code' => $a->code, 'name' => $a->name, 'amount' => $amount];
                }
            }
            $out[$type] = $rows;
        }
        $profit = $this->profitAndLoss(null, $asOf)['net_profit'];
        $out['equity'][] = ['code' => '', 'name' => 'Profit to date (not yet closed)', 'amount' => $profit];

        $ta = round(array_sum(array_column($out['asset'], 'amount')), 2);
        $tl = round(array_sum(array_column($out['liability'], 'amount')), 2);
        $teq = round(array_sum(array_column($out['equity'], 'amount')), 2);

        return $out + ['total_assets' => $ta, 'total_liabilities' => $tl, 'total_equity' => $teq, 'balanced' => abs($ta - $tl - $teq) < 0.01];
    }

    public function generalLedger(?string $from, ?string $to, ?int $accountId = null): array
    {
        $opening = $from ? $this->sums(null, date('Y-m-d', strtotime($from.' -1 day'))) : collect();
        $accounts = Account::orderBy('code')->when($accountId, fn ($q) => $q->whereKey($accountId))->get();
        $result = [];
        foreach ($accounts as $a) {
            $o = $opening->get($a->id);
            $balance = $o ? self::natural($a, (float) $o->d, (float) $o->c) : 0.0;
            $openingBalance = $balance;
            $lines = [];
            $items = JournalItem::query()
                ->with('entry.journal')
                ->where('account_id', $a->id)
                ->whereHas('entry', fn ($q) => $q->posted()->dateBetween($from, $to))
                ->get()
                ->sortBy(fn ($i) => $i->entry->date->format('Ymd').str_pad((string) $i->entry->id, 10, '0', STR_PAD_LEFT));
            foreach ($items as $i) {
                $balance = round($balance + self::natural($a, (float) $i->debit, (float) $i->credit), 2);
                $lines[] = [
                    'date' => $i->entry->date->toDateString(), 'number' => $i->entry->number, 'journal' => $i->entry->journal?->code,
                    'reference' => $i->entry->reference, 'label' => $i->label ?: $i->entry->memo, 'partner' => $i->partner,
                    'debit' => (float) $i->debit, 'credit' => (float) $i->credit, 'balance' => $balance,
                ];
            }
            if ($lines || $openingBalance != 0) {
                $result[] = ['code' => $a->code, 'name' => $a->name, 'opening' => $openingBalance, 'lines' => $lines, 'closing' => $balance];
            }
        }

        return $result;
    }

    /** Flatten any report to rows for spreadsheet export. */
    public function rows(string $type, ?string $from, ?string $to): array
    {
        return match ($type) {
            'trial_balance' => [
                ['Code', 'Account', 'Type', 'Debit', 'Credit', 'Balance Dr', 'Balance Cr'],
                ...array_map('array_values', $this->trialBalance($from, $to)['rows']),
            ],
            'profit_loss' => (function () use ($from, $to) {
                $r = $this->profitAndLoss($from, $to);

                return [
                    ['Code', 'Account', 'Amount'],
                    ['', 'INCOME', ''], ...array_map('array_values', $r['income']), ['', 'Total income', $r['total_income']],
                    ['', 'EXPENSES', ''], ...array_map('array_values', $r['expense']), ['', 'Total expenses', $r['total_expense']],
                    ['', 'NET PROFIT', $r['net_profit']],
                ];
            })(),
            'balance_sheet' => (function () use ($to) {
                $r = $this->balanceSheet($to);

                return [
                    ['Code', 'Account', 'Amount'],
                    ['', 'ASSETS', ''], ...array_map('array_values', $r['asset']), ['', 'Total assets', $r['total_assets']],
                    ['', 'LIABILITIES', ''], ...array_map('array_values', $r['liability']), ['', 'Total liabilities', $r['total_liabilities']],
                    ['', 'EQUITY', ''], ...array_map('array_values', $r['equity']), ['', 'Total equity', $r['total_equity']],
                ];
            })(),
            'general_ledger' => (function () use ($from, $to) {
                $rows = [['Account', 'Date', 'Entry', 'Journal', 'Reference', 'Label', 'Partner', 'Debit', 'Credit', 'Balance']];
                foreach ($this->generalLedger($from, $to) as $acc) {
                    $rows[] = ["{$acc['code']} {$acc['name']}", '', '', '', '', 'Opening balance', '', '', '', $acc['opening']];
                    foreach ($acc['lines'] as $l) {
                        $rows[] = ["{$acc['code']}", $l['date'], $l['number'], $l['journal'], $l['reference'], $l['label'], $l['partner'], $l['debit'], $l['credit'], $l['balance']];
                    }
                }

                return $rows;
            })(),
        };
    }
}
