@extends('storefront.layout', [
    'title' => ($notFound ?? false) ? 'Not found – '.$shop['name'] : $shop['name'].($shop['tagline'] ? ' – '.$shop['tagline'] : ''),
    'description' => $shop['tagline'] ?: $shop['name'],
    'canonical' => '',
])
@php
    $t = fn (string $th, string $en) => '<span class="t-th">'.e($th).'</span><span class="t-en">'.e($en).'</span>';
    $thb = fn ($v) => '฿'.number_format((float) $v, (float) $v == floor((float) $v) ? 0 : 2);
@endphp
@push('head')
<script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'Store', 'name' => $shop['name'], 'description' => $shop['tagline'] ?: null, 'url' => $base ?: null, 'currenciesAccepted' => 'THB', 'sameAs' => array_values(array_filter([...array_values($shop['pages']), ...array_values($shop['contact'])]))], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
@endpush
@section('content')
    <section class="hero">
        @if ($notFound ?? false)
            <h1>{!! $t('ไม่พบหน้านี้', 'Page not found') !!}</h1>
            <p><a href="/">{!! $t('กลับหน้าแรก', 'Back to the shop') !!}</a></p>
        @else
            <h1>{{ $shop['name'] }}</h1>
            @if ($shop['tagline'])<p>{{ $shop['tagline'] }}</p>@endif
        @endif
    </section>

    @if ($categories)
        <div class="chips" id="chips">
            <button class="on" data-cat="">{!! $t('ทั้งหมด', 'All') !!}</button>
            @foreach ($categories as $c)<button data-cat="{{ $c }}">{{ $c }}</button>@endforeach
        </div>
    @endif

    @if (! ($notFound ?? false))
        <div class="grid" id="grid">
            @forelse ($products as $p)
                <a class="card" href="{{ $root }}p/{{ $p['slug'] }}/" data-cat="{{ $p['category'] }}">
                    @if ($p['badge'])<span class="badge">{{ $p['badge'] }}</span>@endif
                    @if ($p['photos'])<img src="{{ Str::startsWith($p['photos'][0], 'http') ? $p['photos'][0] : $root.$p['photos'][0] }}" alt="{{ $p['name']['th'] }}" loading="lazy">@else<div class="ph"></div>@endif
                    <div class="in">
                        <h2>{!! $t($p['name']['th'], $p['name']['en']) !!}</h2>
                        <span class="price">{{ $thb($p['price']) }}</span>@if ($p['compare_at'] && $p['compare_at'] > $p['price'])<span class="was">{{ $thb($p['compare_at']) }}</span>@endif
                        <div>
                            @if (! $p['in_stock'])<span class="out">{!! $t('สินค้าหมด', 'Sold out') !!}</span>
                            @elseif ($p['stock'] !== null)<span class="low">{!! $t('เหลือ '.$p['stock'].' ชิ้น', 'Only '.$p['stock'].' left') !!}</span>@endif
                        </div>
                    </div>
                </a>
            @empty
                <p class="empty">{!! $t('เร็ว ๆ นี้', 'Coming soon') !!}</p>
            @endforelse
        </div>
    @endif
@endsection
@push('scripts')
<script>
    document.querySelectorAll('#chips button').forEach(function (b) {
        b.addEventListener('click', function () {
            document.querySelectorAll('#chips button').forEach(function (x) { x.classList.toggle('on', x === b); });
            document.querySelectorAll('#grid .card').forEach(function (c) { c.style.display = !b.dataset.cat || c.dataset.cat === b.dataset.cat ? '' : 'none'; });
        });
    });
</script>
@endpush
