@extends('layouts.guest')

@section('title', 'Tidak ada koneksi')

@section('content')
<div class="offline">
    @include('partials.brand-mark', ['size' => 56])
    <h1>Tidak ada koneksi internet</h1>
    <p>Presensi membutuhkan internet dan lokasi GPS. Periksa data seluler atau Wi-Fi, lalu coba lagi.</p>
    <button type="button" class="btn btn--primary btn--lg" data-reload><x-icon name="refresh" :size="18" /> Coba lagi</button>
    <p class="hint">{{ $schoolSettings->schoolName() }}</p>
</div>
@endsection
