@php
    $t = fn (string $th, string $en) => '<span class="t-th">'.e($th).'</span><span class="t-en">'.e($en).'</span>';
    $thb = fn ($v) => '฿'.number_format((float) $v, (float) $v == floor((float) $v) ? 0 : 2);
    $abs = fn (string $src) => Str::startsWith($src, 'http') ? $src : ($base ? $base.'/'.$src : null);
    $img = fn (string $src) => Str::startsWith($src, 'http') ? $src : $root.$src;
    $desc = Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags($p['description']['th']))), 155) ?: $p['name']['th'];
    $prices = collect($p['variants'])->pluck('price')->filter();
    $ld = [
        '@context' => 'https://schema.org', '@type' => 'Product',
        'name' => $p['name']['th'], 'alternateName' => $p['name']['en'] !== $p['name']['th'] ? $p['name']['en'] : null,
        'sku' => $p['sku'], 'description' => $desc, 'category' => $p['category'],
        'brand' => ['@type' => 'Brand', 'name' => $shop['name']],
        'image' => array_values(array_filter(array_map($abs, $p['photos']))),
        'offers' => [
            '@type' => 'AggregateOffer', 'priceCurrency' => 'THB',
            'lowPrice' => $prices->min() ?? $p['price'], 'highPrice' => $prices->max() ?? $p['price'], 'offerCount' => count($p['variants']),
            'availability' => $p['in_stock'] ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
            'url' => $base ? $base.'/p/'.$p['slug'].'/' : null,
        ],
    ];
@endphp
@extends('storefront.layout', [
    'title' => $p['name']['th'].' – '.$shop['name'],
    'description' => $desc,
    'canonical' => 'p/'.$p['slug'].'/',
    'ogType' => 'product',
    'ogImage' => $p['photos'] ? $abs($p['photos'][0]) : null,
])
@push('head')
<script type="application/ld+json">{!! json_encode(array_filter($ld, fn ($v) => $v !== null), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
@endpush
@section('content')
    <p style="margin:16px 0 0"><a href="{{ $root }}">← {!! $t('สินค้าทั้งหมด', 'All products') !!}</a></p>
    <div class="detail">
        <div class="gallery">
            @forelse ($p['photos'] as $src)
                <img src="{{ $img($src) }}" alt="{{ $p['name']['th'] }}" loading="{{ $loop->first ? 'eager' : 'lazy' }}">
            @empty
                <div class="ph" style="border-radius:14px"></div>
            @endforelse
        </div>
        <div>
            @if ($p['badge'])<span class="badge" style="position:static">{{ $p['badge'] }}</span>@endif
            <h1 style="margin:8px 0">{!! $t($p['name']['th'], $p['name']['en']) !!}</h1>
            <div style="font-size:1.4rem"><span class="price">{{ $thb($p['price']) }}</span>@if ($p['compare_at'] && $p['compare_at'] > $p['price'])<span class="was">{{ $thb($p['compare_at']) }}</span>@endif</div>
            <p>
                @if (! $p['in_stock'])<span class="out">{!! $t('สินค้าหมด', 'Sold out') !!}</span>
                @elseif ($p['stock'] !== null)<span class="low">{!! $t('เหลือ '.$p['stock'].' ชิ้น', 'Only '.$p['stock'].' left') !!}</span>@endif
            </p>
            <div class="btns">
                @foreach (['tiktok' => 'TikTok Shop', 'shopee' => 'Shopee', 'lazada' => 'Lazada'] as $k => $label)
                    @if ($p['links'][$k])<a class="btn {{ $k }}" href="{{ $p['links'][$k] }}" rel="noopener" target="_blank">{!! $t('ซื้อที่ ', 'Buy on ') !!}{{ $label }}</a>@endif
                @endforeach
                @if ($shop['contact']['line'])<a class="btn line" href="{{ $shop['contact']['line'] }}" rel="noopener" target="_blank">{!! $t('สั่งทาง LINE', 'Order on LINE') !!}</a>@endif
                @if ($shop['contact']['telegram'])<a class="btn tg" href="{{ $shop['contact']['telegram'] }}" rel="noopener" target="_blank">{!! $t('สั่งทาง Telegram', 'Order on Telegram') !!}</a>@endif
            </div>
            @if (count($p['variants']) > 1)
                <table class="v">
                    <tr><th>{!! $t('ตัวเลือก', 'Option') !!}</th><th>{!! $t('ราคา', 'Price') !!}</th><th></th></tr>
                    @foreach ($p['variants'] as $v)
                        <tr>
                            <td>{{ $v['name'] }}</td>
                            <td>{{ $thb($v['price']) }}</td>
                            <td>@if (! $v['in_stock'])<span class="out">{!! $t('หมด', 'Sold out') !!}</span>@elseif ($v['stock'] !== null)<span class="low">{!! $t('เหลือ '.$v['stock'], $v['stock'].' left') !!}</span>@endif</td>
                        </tr>
                    @endforeach
                </table>
            @endif
            <div class="desc t-th">{{ $p['description']['th'] }}</div>
            <div class="desc t-en">{{ $p['description']['en'] }}</div>
        </div>
    </div>
@endsection
