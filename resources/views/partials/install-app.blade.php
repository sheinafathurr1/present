{{--
    Ajakan memasang aplikasi di HP (PWA). $dismissible: banner di halaman presensi yang bisa
    ditutup; tanpa itu kartu tetap (halaman Akun) dengan petunjuk umum.
--}}
@php $dismissible = $dismissible ?? false; @endphp
<section class="card install-card" data-install @if ($dismissible) data-install-dismissible hidden @endif aria-labelledby="judul-pasang">
    <img class="install-card__icon" src="{{ \App\Http\Controllers\PwaController::iconUrl($schoolSettings, 'any', 192) }}" alt="" width="48" height="48">
    <div class="install-card__body">
        <h2 id="judul-pasang" class="install-card__title">Pasang aplikasi Presensi di HP</h2>
        <p class="hint" data-install-text>Sekali ketuk dari layar utama HP, tanpa membuka browser.</p>
        @unless ($dismissible)
            <p class="hint" data-install-generic>Buka menu browser (⋮), lalu pilih <strong>Instal aplikasi</strong> atau <strong>Tambahkan ke layar utama</strong>.</p>
        @endunless
        <p class="hint" data-install-ios hidden>Di iPhone: ketuk tombol <strong>Bagikan</strong> (kotak dengan panah ke atas) di Safari,
            lalu pilih <strong>Tambah ke Layar Utama</strong>.</p>
        <p class="hint" data-install-done hidden><x-icon name="check" :size="16" /> Aplikasi sudah terpasang di HP ini.</p>
        <div class="install-card__actions">
            <button type="button" class="btn btn--primary btn--sm" data-install-button hidden><x-icon name="download" :size="16" /> Pasang aplikasi</button>
            @if ($dismissible)
                <button type="button" class="btn btn--ghost btn--sm" data-install-dismiss>Nanti saja</button>
            @endif
        </div>
    </div>
</section>
