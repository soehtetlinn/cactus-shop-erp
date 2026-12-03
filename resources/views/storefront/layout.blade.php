@php
    $t = fn (string $th, string $en) => '<span class="t-th">'.e($th).'</span><span class="t-en">'.e($en).'</span>';
    $thb = fn ($v) => '฿'.number_format((float) $v, (float) $v == floor((float) $v) ? 0 : 2);
@endphp
<!DOCTYPE html>
<html lang="th" data-lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    <meta name="description" content="{{ $description }}">
    @if ($base && isset($canonical))<link rel="canonical" href="{{ $base }}/{{ $canonical }}">@endif
    <meta property="og:type" content="{{ $ogType ?? 'website' }}">
    <meta property="og:title" content="{{ $title }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:site_name" content="{{ $shop['name'] }}">
    @isset($ogImage)<meta property="og:image" content="{{ $ogImage }}">@endisset
    <meta name="theme-color" content="#047857">
    <style>
        :root { --g: #047857; --g2: #065f46; --bg: #f6f8f7; --ink: #111827; --mut: #6b7280; --line: #e5e7eb; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", "Noto Sans Thai", sans-serif; background: var(--bg); color: var(--ink); }
        a { color: inherit; }
        html[data-lang="th"] .t-en, html[data-lang="en"] .t-th { display: none; }
        header { background: #fff; border-bottom: 1px solid var(--line); position: sticky; top: 0; z-index: 5; }
        .wrap { max-width: 1100px; margin: 0 auto; padding: 0 16px; }
        .bar { display: flex; align-items: center; justify-content: space-between; height: 60px; gap: 12px; }
        .brand { font-weight: 800; font-size: 1.2rem; color: var(--g); text-decoration: none; }
        .lang button { border: 1px solid var(--line); background: #fff; padding: 6px 10px; border-radius: 8px; cursor: pointer; font-weight: 600; }
        html[data-lang="th"] .lang .b-th, html[data-lang="en"] .lang .b-en { background: var(--g); color: #fff; border-color: var(--g); }
        .hero { padding: 28px 0 8px; } .hero h1 { margin: 0 0 6px; font-size: 1.6rem; } .hero p { margin: 0; color: var(--mut); }
        .chips { display: flex; flex-wrap: wrap; gap: 8px; margin: 18px 0; }
        .chips button { border: 1px solid var(--line); background: #fff; border-radius: 999px; padding: 6px 14px; cursor: pointer; }
        .chips button.on { background: var(--g); color: #fff; border-color: var(--g); }
        .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 16px; padding-bottom: 32px; }
        .card { background: #fff; border-radius: 14px; overflow: hidden; border: 1px solid var(--line); text-decoration: none; display: flex; flex-direction: column; position: relative; }
        .card img, .ph { width: 100%; aspect-ratio: 1; object-fit: cover; background: #e9efec; display: block; }
        .card .in { padding: 10px 12px 14px; } .card h2 { font-size: .95rem; margin: 0 0 6px; font-weight: 600; line-height: 1.35; }
        .price { font-weight: 800; color: var(--g2); } .was { color: var(--mut); text-decoration: line-through; font-size: .85rem; margin-left: 6px; }
        .badge { position: absolute; top: 10px; left: 10px; background: #dc2626; color: #fff; font-size: .75rem; padding: 3px 8px; border-radius: 6px; font-weight: 700; }
        .out { color: #b91c1c; font-size: .8rem; font-weight: 600; } .low { color: #b45309; font-size: .8rem; font-weight: 600; }
        .btns { display: flex; flex-wrap: wrap; gap: 8px; margin: 14px 0; }
        .btn { display: inline-block; padding: 10px 16px; border-radius: 10px; text-decoration: none; font-weight: 700; color: #fff; }
        .tiktok { background: #111; } .shopee { background: #ee4d2d; } .lazada { background: #0f146d; } .line { background: #06c755; } .tg { background: #229ed9; }
        .detail { display: grid; grid-template-columns: 1fr; gap: 24px; padding: 24px 0 40px; } @media (min-width: 800px) { .detail { grid-template-columns: 1fr 1fr; } }
        .gallery img { width: 100%; border-radius: 14px; margin-bottom: 10px; background: #e9efec; }
        table.v { width: 100%; border-collapse: collapse; background: #fff; border-radius: 10px; overflow: hidden; } table.v td, table.v th { padding: 8px 10px; border-bottom: 1px solid var(--line); text-align: left; }
        .desc { white-space: pre-line; line-height: 1.6; }
        footer { border-top: 1px solid var(--line); background: #fff; padding: 22px 0; color: var(--mut); font-size: .9rem; }
        .empty { padding: 40px 0; color: var(--mut); }
    </style>
    @stack('head')
</head>
<body>
<header>
    <div class="wrap bar">
        <a class="brand" href="{{ $root }}">{{ $shop['name'] }}</a>
        <div class="lang">
            <button class="b-th" onclick="setLang('th')" aria-label="ภาษาไทย">TH</button>
            <button class="b-en" onclick="setLang('en')" aria-label="English">EN</button>
        </div>
    </div>
</header>
<main class="wrap">
    @yield('content')
</main>
<footer>
    <div class="wrap">
        <div class="btns">
            @if ($shop['contact']['line'])<a class="btn line" href="{{ $shop['contact']['line'] }}" rel="noopener" target="_blank">LINE</a>@endif
            @if ($shop['contact']['telegram'])<a class="btn tg" href="{{ $shop['contact']['telegram'] }}" rel="noopener" target="_blank">Telegram</a>@endif
            @foreach (['tiktok' => 'TikTok Shop', 'shopee' => 'Shopee', 'lazada' => 'Lazada'] as $k => $label)
                @if ($shop['pages'][$k])<a class="btn {{ $k }}" href="{{ $shop['pages'][$k] }}" rel="noopener" target="_blank">{{ $label }}</a>@endif
            @endforeach
        </div>
        © {{ $year }} {{ $shop['name'] }}
    </div>
</footer>
<script>
    function setLang(l) { document.documentElement.dataset.lang = l; document.documentElement.lang = l; try { localStorage.setItem('lang', l); } catch (e) {} }
    (function () { var l = null; try { l = localStorage.getItem('lang'); } catch (e) {} if (!l && !/^th/i.test(navigator.language || 'th')) l = 'en'; if (l) setLang(l); })();
</script>
@stack('scripts')
</body>
</html>
