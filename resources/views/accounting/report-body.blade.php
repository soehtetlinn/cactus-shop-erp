{{-- Shared report body for the Filament page and the PDF. Needs $report, $data. --}}
@php $m = fn ($v) => number_format((float) $v, 2); @endphp
@if ($report === 'trial_balance')
    <table class="acc">
        <thead><tr><th>Code</th><th>Account</th><th class="r">Debit</th><th class="r">Credit</th><th class="r">Balance Dr</th><th class="r">Balance Cr</th></tr></thead>
        <tbody>
        @forelse ($data['rows'] as $row)
            <tr><td>{{ $row['code'] }}</td><td>{{ $row['name'] }}</td><td class="r">{{ $m($row['debit']) }}</td><td class="r">{{ $m($row['credit']) }}</td><td class="r">{{ $row['balance_debit'] ? $m($row['balance_debit']) : '' }}</td><td class="r">{{ $row['balance_credit'] ? $m($row['balance_credit']) : '' }}</td></tr>
        @empty
            <tr><td colspan="6">No posted entries in this period.</td></tr>
        @endforelse
        </tbody>
        <tfoot><tr><th colspan="4">Total</th><th class="r">{{ $m($data['totals']['balance_debit']) }}</th><th class="r">{{ $m($data['totals']['balance_credit']) }}</th></tr></tfoot>
    </table>
@elseif ($report === 'balance_sheet')
    <table class="acc">
        @foreach (['asset' => ['Assets', 'total_assets'], 'liability' => ['Liabilities', 'total_liabilities'], 'equity' => ['Equity', 'total_equity']] as $key => [$label, $total])
            <tr class="head"><th colspan="3">{{ $label }}</th></tr>
            @foreach ($data[$key] as $row)
                <tr><td>{{ $row['code'] }}</td><td>{{ $row['name'] }}</td><td class="r">{{ $m($row['amount']) }}</td></tr>
            @endforeach
            <tr class="total"><th colspan="2">Total {{ strtolower($label) }}</th><th class="r">{{ $m($data[$total]) }}</th></tr>
        @endforeach
        <tr class="total"><th colspan="2">Liabilities + equity</th><th class="r">{{ $m($data['total_liabilities'] + $data['total_equity']) }}</th></tr>
    </table>
    @unless ($data['balanced'])<p class="warn">Assets do not equal liabilities + equity — check draft or one-sided entries.</p>@endunless
@elseif ($report === 'general_ledger')
    @forelse ($data['accounts'] as $acc)
        <h3 class="acc-h">{{ $acc['code'] }} {{ $acc['name'] }}</h3>
        <table class="acc">
            <thead><tr><th>Date</th><th>Entry</th><th>Jrnl</th><th>Reference</th><th>Label</th><th class="r">Debit</th><th class="r">Credit</th><th class="r">Balance</th></tr></thead>
            <tbody>
                <tr class="muted"><td colspan="7">Opening balance</td><td class="r">{{ $m($acc['opening']) }}</td></tr>
                @foreach ($acc['lines'] as $l)
                    <tr><td>{{ $l['date'] }}</td><td>{{ $l['number'] }}</td><td>{{ $l['journal'] }}</td><td>{{ $l['reference'] }}</td><td>{{ $l['label'] }}</td><td class="r">{{ $l['debit'] ? $m($l['debit']) : '' }}</td><td class="r">{{ $l['credit'] ? $m($l['credit']) : '' }}</td><td class="r">{{ $m($l['balance']) }}</td></tr>
                @endforeach
                <tr class="total"><th colspan="7">Closing balance</th><th class="r">{{ $m($acc['closing']) }}</th></tr>
            </tbody>
        </table>
    @empty
        <p>No posted entries in this period.</p>
    @endforelse
@else
    <table class="acc">
        <tr class="head"><th colspan="3">Income</th></tr>
        @foreach ($data['income'] as $row)<tr><td>{{ $row['code'] }}</td><td>{{ $row['name'] }}</td><td class="r">{{ $m($row['amount']) }}</td></tr>@endforeach
        <tr class="total"><th colspan="2">Total income</th><th class="r">{{ $m($data['total_income']) }}</th></tr>
        <tr class="head"><th colspan="3">Expenses</th></tr>
        @foreach ($data['expense'] as $row)<tr><td>{{ $row['code'] }}</td><td>{{ $row['name'] }}</td><td class="r">{{ $m($row['amount']) }}</td></tr>@endforeach
        <tr class="total"><th colspan="2">Total expenses</th><th class="r">{{ $m($data['total_expense']) }}</th></tr>
        <tr class="total net"><th colspan="2">Net profit</th><th class="r">{{ $m($data['net_profit']) }}</th></tr>
    </table>
@endif
