@php
    $thb = fn ($v) => '฿' . number_format((float) $v, 2);
    $cols = ['orders' => 'Orders', 'units' => 'Units', 'revenue' => 'Revenue', 'fees' => 'Platform fees', 'shipping' => 'Shipping', 'cogs' => 'COGS', 'expenses' => 'Expenses', 'profit' => 'Profit'];
    $money = ['revenue', 'fees', 'shipping', 'cogs', 'expenses', 'profit'];
@endphp

<x-filament-panels::page>
    <x-filament::section>
        <div class="flex flex-wrap items-end gap-4">
            <label class="text-sm">
                <span class="mb-1 block text-gray-500 dark:text-gray-400">From</span>
                <x-filament::input.wrapper>
                    <x-filament::input type="date" wire:model.live="from" />
                </x-filament::input.wrapper>
            </label>
            <label class="text-sm">
                <span class="mb-1 block text-gray-500 dark:text-gray-400">To</span>
                <x-filament::input.wrapper>
                    <x-filament::input type="date" wire:model.live="to" />
                </x-filament::input.wrapper>
            </label>
            <p class="text-xs text-gray-500 dark:text-gray-400">
                Profit = revenue − platform fees − shipping you paid − cost of goods − expenses.
                Only shipped / completed orders count.
            </p>
        </div>
    </x-filament::section>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        @foreach (['revenue' => 'Revenue', 'cogs' => 'Cost of goods', 'expenses' => 'Fees + shipping + expenses', 'profit' => 'Profit'] as $key => $label)
            <x-filament::section>
                <p class="text-sm text-gray-500 dark:text-gray-400">{{ $label }}</p>
                <p @class([
                    'mt-1 text-2xl font-semibold tabular-nums',
                    'text-danger-600 dark:text-danger-400' => $key === 'profit' && $totals['profit'] < 0,
                    'text-success-600 dark:text-success-400' => $key === 'profit' && $totals['profit'] >= 0,
                ])>
                    {{ $thb($key === 'expenses' ? $totals['fees'] + $totals['shipping'] + $totals['expenses'] : $totals[$key]) }}
                </p>
            </x-filament::section>
        @endforeach
    </div>

    @foreach ([['By platform', $byPlatform, false], ['By month and platform', $rows, true]] as [$heading, $data, $withMonth])
        <x-filament::section :heading="$heading">
            @if (empty($data))
                <p class="text-sm text-gray-500 dark:text-gray-400">No data in this period.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-left text-gray-500 dark:border-white/10 dark:text-gray-400">
                                @if ($withMonth)
                                    <th class="py-2 pe-4 font-medium">Month</th>
                                @endif
                                <th class="py-2 pe-4 font-medium">Platform</th>
                                @foreach ($cols as $label)
                                    <th class="py-2 pe-4 text-end font-medium">{{ $label }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($data as $row)
                                <tr class="border-b border-gray-100 dark:border-white/5">
                                    @if ($withMonth)
                                        <td class="py-2 pe-4 tabular-nums">{{ $row['month'] }}</td>
                                    @endif
                                    <td class="py-2 pe-4 font-medium">{{ $row['platform'] }}</td>
                                    @foreach ($cols as $key => $label)
                                        <td @class([
                                            'py-2 pe-4 text-end tabular-nums',
                                            'font-semibold' => $key === 'profit',
                                            'text-danger-600 dark:text-danger-400' => $key === 'profit' && $row['profit'] < 0,
                                        ])>
                                            {{ in_array($key, $money, true) ? $thb($row[$key]) : $row[$key] }}
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr class="font-semibold">
                                <td class="py-2 pe-4" @if ($withMonth) colspan="2" @endif>Total</td>
                                @foreach ($cols as $key => $label)
                                    <td class="py-2 pe-4 text-end tabular-nums">
                                        {{ in_array($key, $money, true) ? $thb($totals[$key]) : $totals[$key] }}
                                    </td>
                                @endforeach
                            </tr>
                        </tfoot>
                    </table>
                </div>
            @endif
        </x-filament::section>
    @endforeach
</x-filament-panels::page>
