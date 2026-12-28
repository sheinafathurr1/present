<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="color-scheme" content="light">
<meta name="theme-color" content="#ffffff">
<meta name="robots" content="noindex, nofollow">
@if ($faviconUrl = rescue(fn () => $schoolSettings->logoUrl(), null, false))
<link rel="icon" href="{{ $faviconUrl }}">
@else
<link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
@endif
{{-- Aplikasi di HP (PWA) --}}
<link rel="manifest" href="{{ route('pwa.manifest') }}">
<link rel="apple-touch-icon" href="{{ rescue(fn () => \App\Http\Controllers\PwaController::iconUrl($schoolSettings, 'apple', 180), asset('icons/icon-apple-180.png'), false) }}">
<meta name="application-name" content="Presensi">
<meta name="apple-mobile-web-app-title" content="Presensi">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="presensi-sw" content="{{ route('pwa.sw', [], false) }}">
<link rel="preload" href="{{ asset('fonts/plus-jakarta-sans-latin-wght-normal.woff2') }}" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
