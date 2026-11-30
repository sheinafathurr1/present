@php
    $name = $schoolSettings->schoolName();
    $logoUrl = $schoolSettings->logoUrl();
    $tagline = $schoolSettings->profile('school_tagline');
    $npsn = $schoolSettings->profile('school_npsn');
    $principal = $schoolSettings->profile('principal_name');
    $address = $schoolSettings->profile('school_address');
    $phone = $schoolSettings->profile('school_phone');
    $email = $schoolSettings->profile('school_email');
    $website = $schoolSettings->profile('school_website');
    $zone = now()->format('T');
@endphp
<!DOCTYPE html>
<html lang="id" class="board-html">
<head>
    @include('partials.head')
    <title>Daftar Hadir Hari Ini · {{ $name }}</title>
    <meta name="description" content="Daftar hadir guru & staf {{ $name }} hari ini.">
</head>
<body class="board-page">
<a class="skip-link" href="#daftar-hadir">Lewati ke daftar hadir</a>

<header class="board-hero">
    <div class="board-wrap board-hero__inner">
        <div class="board-school">
            @if ($logoUrl)
                <img class="board-school__logo" src="{{ $logoUrl }}" alt="Logo {{ $name }}" width="88" height="88">
            @else
                @include('partials.brand-mark', ['size' => 72])
            @endif
            <div class="board-school__text">
                <h1>{{ $name }}</h1>
                @if ($tagline)<p class="board-school__tagline">{{ $tagline }}</p>@endif
                @if ($npsn || $principal)
                    <p class="board-school__meta">
                        @if ($npsn)<span>NPSN {{ $npsn }}</span>@endif
                        @if ($principal)<span>Kepala sekolah: {{ $principal }}</span>@endif
                    </p>
                @endif
            </div>
        </div>
        <div class="board-today">
            <p class="board-today__label">Hari ini</p>
            <p class="board-today__date"><time datetime="{{ $today->toDateString() }}">{{ $today->translatedFormat('l, j F Y') }}</time></p>
            <p class="board-today__clock"><span data-clock>{{ now()->format('H:i') }}</span>@if (! str_starts_with($zone, '+') && ! str_starts_with($zone, '-')) <small>{{ $zone }}</small>@endif</p>
        </div>
    </div>
</header>

<main id="daftar-hadir" class="board-wrap board-main" tabindex="-1"
      data-board data-date="{{ $today->toDateString() }}" data-now="{{ now()->getTimestampMs() }}" data-tz="{{ config('app.timezone') }}" data-refresh="60">
    @include('board.content')
</main>

<footer class="board-footer">
    <div class="board-wrap board-footer__inner">
        @if ($address || $phone || $email || $website)
            <ul class="board-contact" aria-label="Kontak sekolah">
                @if ($address)<li><x-icon name="pin" :size="16" /><address>{{ $address }}</address></li>@endif
                @if ($phone)<li><x-icon name="phone" :size="16" /><a href="tel:{{ preg_replace('/[^0-9+]/', '', $phone) }}">{{ $phone }}</a></li>@endif
                @if ($email)<li><x-icon name="mail" :size="16" /><a href="mailto:{{ $email }}">{{ $email }}</a></li>@endif
                @if ($website)<li><x-icon name="globe" :size="16" /><a href="{{ $website }}" rel="noopener">{{ preg_replace('#^https?://(www\.)?|/$#i', '', $website) }}</a></li>@endif
            </ul>
        @else
            <p class="board-contact">{{ $name }}</p>
        @endif
        @auth
            <a href="{{ auth()->user()->homeRoute() }}" class="btn btn--secondary"><x-icon name="home" :size="18" /> Buka aplikasi</a>
        @else
            <a href="{{ route('login') }}" class="btn btn--secondary"><x-icon name="login" :size="18" /> Masuk guru & staf</a>
        @endauth
    </div>
</footer>

<script src="{{ asset('js/board.js') }}?v={{ filemtime(public_path('js/board.js')) }}" defer></script>
</body>
</html>
