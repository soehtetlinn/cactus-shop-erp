<x-filament-panels::page>
    <style>
        .acc { width: 100%; border-collapse: collapse; font-size: .875rem; }
        .acc th, .acc td { padding: .35rem .5rem; border-bottom: 1px solid rgba(127,127,127,.15); text-align: left; }
        .acc .r { text-align: right; font-variant-numeric: tabular-nums; }
        .acc .head th { padding-top: .9rem; font-weight: 600; }
        .acc .total th { font-weight: 600; }
        .acc .net th { font-size: 1rem; }
        .acc .muted td { opacity: .7; }
        .acc-h { font-weight: 600; margin: 1rem 0 .25rem; }
        .warn { color: #dc2626; margin-top: .5rem; }
    </style>
    <x-filament::section>
        <div class="flex flex-wrap items-end gap-4">
            <label class="text-sm">
                <span class="mb-1 block text-gray-500 dark:text-gray-400">Report</span>
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="report">
                        @foreach ($types as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </label>
            @if ($report !== 'balance_sheet')
                <label class="text-sm">
                    <span class="mb-1 block text-gray-500 dark:text-gray-400">From</span>
                    <x-filament::input.wrapper><x-filament::input type="date" wire:model.live="from" /></x-filament::input.wrapper>
                </label>
            @endif
            <label class="text-sm">
                <span class="mb-1 block text-gray-500 dark:text-gray-400">{{ $report === 'balance_sheet' ? 'As of' : 'To' }}</span>
                <x-filament::input.wrapper><x-filament::input type="date" wire:model.live="to" /></x-filament::input.wrapper>
            </label>
            @if ($report === 'general_ledger')
                <label class="text-sm">
                    <span class="mb-1 block text-gray-500 dark:text-gray-400">Account</span>
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="accountId">
                            <option value="">All accounts</option>
                            @foreach ($accounts as $id => $label)<option value="{{ $id }}">{{ $label }}</option>@endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </label>
            @endif
            <p class="text-xs text-gray-500 dark:text-gray-400">Posted entries only. Amounts in THB.</p>
        </div>
    </x-filament::section>

    <x-filament::section>
        @include('accounting.report-body', ['report' => $report, 'data' => $data])
    </x-filament::section>
</x-filament-panels::page>
