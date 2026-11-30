{{-- Logo sekolah bila sudah diunggah; bila belum, lambang aplikasi (penanda lokasi dengan centang). --}}
@php
    $logoUrl = isset($schoolSettings) ? rescue(fn () => $schoolSettings->logoUrl(), null, false) : null;
@endphp
@if ($logoUrl)
    <span class="brand-mark brand-mark--logo" style="--size: {{ $size ?? 36 }}px" aria-hidden="true">
        <img src="{{ $logoUrl }}" alt="" width="{{ $size ?? 36 }}" height="{{ $size ?? 36 }}" decoding="async">
    </span>
@else
    <span class="brand-mark" style="--size: {{ $size ?? 36 }}px" aria-hidden="true">
        <svg viewBox="0 0 24 24" width="62%" height="62%" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" focusable="false">
            <path d="M12 21.5s-7.5-6.4-7.5-12A7.5 7.5 0 0 1 19.5 9.5c0 5.6-7.5 12-7.5 12z"/>
            <path d="m8.9 9.6 2.2 2.2 4-4"/>
        </svg>
    </span>
@endif
