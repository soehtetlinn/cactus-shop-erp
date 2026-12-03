@php
    $thb = fn ($v) => '฿' . number_format((float) $v, 2);
@endphp

<x-filament-widgets::widget>
    <x-filament::section :heading="'By platform — ' . $month">
        @if (empty($rows))
            <p class="text-sm text-gray-500 dark:text-gray-400">
                No shipped or completed orders this month yet.
            </p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 text-left text-gray-500 dark:border-white/10 dark:text-gray-400">
                            <th class="py-2 pe-4 font-medium">Platform</th>
                            <th class="py-2 pe-4 text-end font-medium">Orders</th>
                            <th class="py-2 pe-4 text-end font-medium">Units</th>
                            <th class="py-2 pe-4 text-end font-medium">Revenue</th>
                            <th class="py-2 pe-4 text-end font-medium">Fees</th>
                            <th class="py-2 pe-4 text-end font-medium">COGS</th>
                            <th class="py-2 pe-4 text-end font-medium">Shipping + expenses</th>
                            <th class="py-2 text-end font-medium">Profit</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr class="border-b border-gray-100 dark:border-white/5">
                                <td class="py-2 pe-4 font-medium">{{ $row['platform'] }}</td>
                                <td class="py-2 pe-4 text-end tabular-nums">{{ $row['orders'] }}</td>
                                <td class="py-2 pe-4 text-end tabular-nums">{{ $row['units'] }}</td>
                                <td class="py-2 pe-4 text-end tabular-nums">{{ $thb($row['revenue']) }}</td>
                                <td class="py-2 pe-4 text-end tabular-nums">{{ $thb($row['fees']) }}</td>
                                <td class="py-2 pe-4 text-end tabular-nums">{{ $thb($row['cogs']) }}</td>
                                <td class="py-2 pe-4 text-end tabular-nums">{{ $thb($row['shipping'] + $row['expenses']) }}</td>
                                <td @class([
                                    'py-2 text-end font-semibold tabular-nums',
                                    'text-danger-600 dark:text-danger-400' => $row['profit'] < 0,
                                    'text-success-600 dark:text-success-400' => $row['profit'] >= 0,
                                ])>{{ $thb($row['profit']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
