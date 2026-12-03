<x-filament-panels::page>
    <div class="grid gap-4 md:grid-cols-3">
        @foreach ($platforms as $key => $p)
            @php($t = $p['token'])
            <x-filament::section>
                <x-slot name="heading">{{ $p['name'] }}</x-slot>
                <x-slot name="afterHeader">
                    @if (! $p['enabled'])
                        <x-filament::badge color="gray">Off — keys not in .env</x-filament::badge>
                    @elseif ($t)
                        <x-filament::badge color="{{ $t->last_error ? 'danger' : 'success' }}">{{ $t->last_error ? 'Error' : 'Connected' }}</x-filament::badge>
                    @else
                        <x-filament::badge color="warning">Not connected</x-filament::badge>
                    @endif
                </x-slot>

                <dl class="grid grid-cols-2 gap-x-3 gap-y-1 text-sm">
                    @if ($t)
                        <dt class="text-gray-500 dark:text-gray-400">Shop</dt><dd>{{ $t->shop_name }}</dd>
                        <dt class="text-gray-500 dark:text-gray-400">Access token</dt><dd>{{ $t->access_expires_at?->diffForHumans() ?? '—' }}</dd>
                        <dt class="text-gray-500 dark:text-gray-400">Re-authorize by</dt>
                        <dd @class(['text-danger-600 font-semibold' => $t->refresh_expires_at && $t->refresh_expires_at->lt(now()->addDays(14))])>{{ $t->refresh_expires_at?->format('Y-m-d') ?? '—' }}</dd>
                        <dt class="text-gray-500 dark:text-gray-400">Orders synced</dt><dd>{{ $t->last_synced_at?->diffForHumans() ?? 'never' }}</dd>
                        <dt class="text-gray-500 dark:text-gray-400">Stock synced</dt><dd>{{ $t->last_stock_synced_at?->diffForHumans() ?? 'never' }}</dd>
                        @if ($t->last_summary)
                            <dt class="text-gray-500 dark:text-gray-400">Last run</dt>
                            <dd>{{ $t->last_summary['orders_seen'] ?? 0 }} seen, {{ $t->last_summary['created'] ?? 0 }} new, {{ $t->last_summary['updated'] ?? 0 }} updated</dd>
                        @endif
                    @elseif ($p['enabled'])
                        <dd class="col-span-2 text-gray-500 dark:text-gray-400">Click Authorize and sign in as the shop owner.</dd>
                    @else
                        <dd class="col-span-2 text-gray-500 dark:text-gray-400">Add the {{ $p['name'] }} keys to .env to turn this on.</dd>
                    @endif
                </dl>

                @if ($t?->last_error)
                    <p class="mt-2 text-sm text-danger-600 break-words">{{ \Illuminate\Support\Str::limit($t->last_error, 300) }}</p>
                @endif
                @if ($t && ! empty($t->last_summary['unmatched_skus']))
                    <p class="mt-2 text-xs text-warning-600">SKUs not in the ERP (orders skipped): {{ implode(', ', array_slice($t->last_summary['unmatched_skus'], 0, 20)) }}</p>
                @endif

                <div class="mt-4 flex flex-wrap gap-2">
                    @if ($p['enabled'])
                        <x-filament::button tag="a" :href="$p['authorize']" size="sm" icon="heroicon-o-key" color="{{ $t ? 'gray' : 'primary' }}">
                            {{ $t ? 'Re-authorize' : 'Authorize' }}
                        </x-filament::button>
                    @endif
                    @if ($t && $p['enabled'])
                        <x-filament::button wire:click="syncNow('{{ $key }}')" wire:loading.attr="disabled" size="sm" icon="heroicon-o-arrow-path">Sync now</x-filament::button>
                        <x-filament::button wire:click="disconnect('{{ $key }}')" wire:confirm="Remove the saved {{ $p['name'] }} tokens?" size="sm" color="danger" outlined>Disconnect</x-filament::button>
                    @endif
                </div>
            </x-filament::section>
        @endforeach
    </div>

    <p class="text-xs text-gray-500 dark:text-gray-400">
        Callback / redirect URL to register in each partner console: <code>{{ $callback }}</code> (Shopee adds <code>?p=shopee</code> itself).
        Orders and stock sync every hour; orders are matched by seller SKU = ERP SKU.
    </p>

    {{ $this->table }}
</x-filament-panels::page>
