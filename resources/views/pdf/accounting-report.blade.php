<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #111; }
        h1 { font-size: 16px; margin: 0; } .sub { color: #555; margin: 2px 0 12px; }
        .acc { width: 100%; border-collapse: collapse; }
        .acc th, .acc td { padding: 3px 5px; border-bottom: 1px solid #ddd; text-align: left; }
        .acc .r { text-align: right; } .acc .head th { padding-top: 10px; background: #f3f4f6; }
        .acc-h { font-size: 12px; margin: 12px 0 4px; } .warn { color: #b91c1c; }
    </style>
</head>
<body>
    <h1>{{ $shop }} – {{ $title }}</h1>
    <p class="sub">{{ $report === 'balance_sheet' ? 'As of '.$toDate : ($fromDate ?? 'Start').' to '.$toDate }} · THB · printed {{ now()->format('Y-m-d H:i') }}</p>
    @include('accounting.report-body', ['report' => $report, 'data' => $data])
</body>
</html>
