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
<html lang="id" class="papan-html">
<head>
    @include('partials.head')
    <link rel="preload" href="{{ asset('fonts/newsreader-latin-wght-normal.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ asset('css/board.css') }}?v={{ filemtime(public_path('css/board.css')) }}">
    <title>Daftar Hadir Hari Ini · {{ $name }}</title>
    <meta name="description" content="Daftar hadir guru dan tenaga kependidikan {{ $name }} hari ini.">
</head>
<body class="papan">
<a class="skip-link" href="#daftar-hadir">Lewati ke daftar hadir</a>

{{-- Tekstur tinta cap stempel. --}}
<svg class="papan-defs" width="0" height="0" aria-hidden="true" focusable="false">
    <filter id="tinta" x="-6%" y="-12%" width="112%" height="124%">
        <feTurbulence type="fractalNoise" baseFrequency=".85" numOctaves="2" seed="11" result="serat"/>
        <feColorMatrix in="serat" type="matrix" values="0 0 0 0 0  0 0 0 0 0  0 0 0 0 0  -2.4 0 0 0 2.05" result="bercak"/>
        <feComposite in="SourceGraphic" in2="bercak" operator="in" result="bertinta"/>
        <feDisplacementMap in="bertinta" in2="serat" scale="1.4" xChannelSelector="R" yChannelSelector="G"/>
    </filter>
</svg>

<div class="lembar">
    <header class="kop">
        <div class="kop__logo">
            @if ($logoUrl)
                <img src="{{ $logoUrl }}" alt="Logo {{ $name }}" width="104" height="104">
            @else
                @include('partials.brand-mark', ['size' => 72])
            @endif
        </div>
        <div class="kop__identitas">
            <p class="kop__nama">{{ $name }}</p>
            @if ($tagline)<p class="kop__slogan">{{ $tagline }}</p>@endif
            @if ($address)<p class="kop__alamat">{{ preg_replace('/\s*\R\s*/', ', ', $address) }}</p>@endif
            @if ($phone || $email || $npsn)
                <p class="kop__kontak">
                    @if ($phone)<span>Telp. <a href="tel:{{ preg_replace('/[^0-9+]/', '', $phone) }}">{{ $phone }}</a></span>@endif
                    @if ($email)<span><a href="mailto:{{ $email }}">{{ $email }}</a></span>@endif
                    @if ($npsn)<span>NPSN {{ $npsn }}</span>@endif
                </p>
            @endif
        </div>
        <div class="kop__waktu">
            <p class="kop__tanggal"><time datetime="{{ $today->toDateString() }}">{{ $today->translatedFormat('l, j F Y') }}</time></p>
            <p class="kop__jam"><span data-clock>{{ now()->format('H.i') }}</span>@if (! str_starts_with($zone, '+') && ! str_starts_with($zone, '-'))<small>{{ $zone }}</small>@endif</p>
        </div>
    </header>

    <main id="daftar-hadir" class="isi" tabindex="-1"
          data-board data-src="{{ route('board') }}" data-date="{{ $today->toDateString() }}" data-now="{{ now()->getTimestampMs() }}" data-tz="{{ config('app.timezone') }}" data-refresh="60">
        @include('board.content')
    </main>

    <footer class="kaki">
        <div class="kaki__info">
            @if ($principal)<p>Kepala Sekolah: <strong>{{ $principal }}</strong></p>@endif
            @if ($website)<p><a href="{{ $website }}" rel="noopener">{{ preg_replace('#^https?://(www\.)?|/$#i', '', $website) }}</a></p>@endif
        </div>
        @auth
            <a href="{{ auth()->user()->homeRoute() }}" class="kaki__tombol"><x-icon name="home" :size="18" /> Buka aplikasi</a>
        @else
            <a href="{{ route('login') }}" class="kaki__tombol"><x-icon name="login" :size="18" /> Masuk guru & staf</a>
        @endauth
    </footer>
</div>

<div class="gulir-jalur" data-scroll-track hidden aria-hidden="true"><span data-scroll-progress></span></div>
<p class="gulir" data-scroll-note hidden role="status"><span data-scroll-text></span></p>

<script src="{{ asset('js/board.js') }}?v={{ filemtime(public_path('js/board.js')) }}" defer></script>
</body>
</html>
