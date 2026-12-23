@props(['title', 'batch'])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #171717; }
        h1 { font-size: 15px; margin: 0 0 4px; }
        p { margin: 0 0 12px; color: #404040; }
        table { width: 100%; border-collapse: collapse; }
        th, td { text-align: left; padding: 5px 6px; border-bottom: 1px solid #d4d4d4; vertical-align: top; }
        th { font-size: 9px; color: #404040; border-bottom: 1px solid #171717; }
        .num { text-align: right; white-space: nowrap; }
        .lines { white-space: pre-line; }
        .wrap { overflow-wrap: anywhere; }
        .group td { font-weight: bold; background: #f5f5f5; }
        .line td:first-child { padding-left: 18px; }
        tfoot td { font-weight: bold; border-top: 1px solid #171717; border-bottom: 0; }
    </style>
</head>
<body>
    <h1>{{ $title }}</h1>
    <p>{{ $batch->title }} · {{ __('Made :date', ['date' => datetime_wib(now())]) }}</p>

    {{ $slot }}
</body>
</html>
