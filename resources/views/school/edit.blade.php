@extends('layouts.app')

@section('title', 'Profil Sekolah')

@section('content')
<div class="page-head">
    <div>
        <h1>Profil sekolah</h1>
        <p class="lead">Tampil di halaman publik, halaman login, dan menu aplikasi.</p>
    </div>
    @if ($settings->publicBoardEnabled())
        <div class="actions">
            <a href="{{ route('board') }}" class="btn btn--secondary" target="_blank" rel="noopener"><x-icon name="external" :size="18" /> Buka halaman publik</a>
        </div>
    @endif
</div>

{{-- Tombol "Hapus logo" berada di dalam formulir utama, tetapi mengirim formulir ini. --}}
<form method="POST" action="{{ route('school.logo.destroy') }}" id="hapus-logo" data-confirm="Hapus logo sekolah?"
      data-confirm-text="Aplikasi, halaman publik, dan ikon di HP kembali memakai lambang bawaan." data-confirm-ok="Hapus logo">
    @csrf
    @method('DELETE')
</form>

<form method="POST" action="{{ route('school.update') }}" enctype="multipart/form-data" class="form-layout" novalidate>
    @csrf
    @method('PUT')

    <section class="card" aria-labelledby="judul-logo">
        <h2 id="judul-logo" class="card__title"><x-icon name="image" /> Logo sekolah</h2>
        <div class="logo-field">
            <div class="logo-field__preview" data-logo-preview>
                @if ($settings->hasLogo())
                    <img src="{{ $settings->logoUrl() }}" alt="Logo {{ $settings->schoolName() }} saat ini">
                @else
                    @include('partials.brand-mark', ['size' => 72])
                @endif
            </div>
            <div class="logo-field__input">
                <div class="field @error('logo') has-error @enderror">
                    <label for="f-logo">{{ $settings->hasLogo() ? 'Ganti logo' : 'Unggah logo' }}</label>
                    <input id="f-logo" name="logo" type="file" class="input" accept="image/png,image/jpeg,image/webp" data-logo-input
                           aria-describedby="f-logo-hint @error('logo') f-logo-error @enderror">
                    <p class="hint" id="f-logo-hint">PNG, JPG, atau WebP, maks. 2 MB. Paling bagus berbentuk persegi dengan latar transparan (PNG). Diperkecil otomatis.</p>
                    @error('logo')<p class="error" id="f-logo-error"><x-icon name="alert" :size="16" /> {{ $message }}</p>@enderror
                </div>
                @if ($settings->hasLogo())
                    <button type="submit" form="hapus-logo" class="btn btn--ghost btn--sm"><x-icon name="trash" :size="16" /> Hapus logo</button>
                @else
                    <p class="hint">Belum ada logo: aplikasi memakai lambang bawaan.</p>
                @endif
            </div>
        </div>
    </section>

    <section class="card" aria-labelledby="judul-profil">
        <h2 id="judul-profil" class="card__title"><x-icon name="school" /> Profil</h2>
        <x-input name="school_name" label="Nama sekolah" :value="$settings->schoolName()" required maxlength="150" />
        <x-input name="school_tagline" label="Slogan atau visi singkat" :value="$settings->profile('school_tagline')" maxlength="200"
                 placeholder="mis. Sekolah ramah anak, disiplin, dan berprestasi" />
        <div class="form-grid">
            <x-input name="school_npsn" label="NPSN" :value="$settings->profile('school_npsn')" inputmode="numeric" maxlength="8" placeholder="8 angka" />
            <x-input name="principal_name" label="Nama kepala sekolah" :value="$settings->profile('principal_name')" maxlength="150" />
        </div>
        <x-textarea name="school_address" label="Alamat" :value="$settings->profile('school_address')" rows="2" maxlength="300" />
        <div class="form-grid">
            <x-input name="school_phone" label="Telepon" type="tel" :value="$settings->profile('school_phone')" maxlength="30" placeholder="mis. (021) 555-0123" />
            <x-input name="school_email" label="Email" type="email" :value="$settings->profile('school_email')" maxlength="150" autocapitalize="none" />
        </div>
        <x-input name="school_website" label="Situs web" :value="$settings->profile('school_website')" maxlength="200" inputmode="url" autocapitalize="none"
                 placeholder="mis. sdncontoh01.sch.id" />
        <p class="hint">Isian selain nama boleh dikosongkan; yang kosong tidak ditampilkan.</p>
    </section>

    <section class="card" aria-labelledby="judul-publik">
        <h2 id="judul-publik" class="card__title"><x-icon name="monitor" /> Halaman publik daftar hadir</h2>
        <p class="card__intro">Halaman yang bisa dibuka siapa saja tanpa login: tanggal hari ini, profil sekolah, dan siapa yang sudah hadir,
            belum hadir, atau izin. Cocok dipasang di TV ruang guru atau lobi: isinya diperbarui otomatis tiap menit, dan bila daftarnya
            lebih panjang dari layar, halaman bergulir sendiri.</p>

        <input type="hidden" name="public_board" value="0">
        <label class="check">
            <input type="checkbox" name="public_board" value="1" @checked(old('public_board', $settings->publicBoardEnabled()))>
            <span>Tampilkan halaman publik</span>
        </label>
        <input type="hidden" name="public_board_times" value="0">
        <label class="check">
            <input type="checkbox" name="public_board_times" value="1" @checked(old('public_board_times', $settings->publicBoardShowsTimes()))>
            <span>Tampilkan jam datang & pulang</span>
        </label>

        <div class="share-link">
            <label for="f-board-url" class="share-link__label">Alamat halaman</label>
            <div class="share-link__row">
                <input id="f-board-url" class="input input--mono" value="{{ url('/') }}" readonly data-copy-source>
                <button type="button" class="btn btn--secondary" data-copy="#f-board-url"><x-icon name="copy" :size="18" /> Salin</button>
            </div>
            <p class="hint share-link__note">Ini halaman utama aplikasi: siapa pun yang membuka alamat ini tanpa login langsung melihat daftar hadir.
                Guru & staf yang sudah login diarahkan ke aplikasinya; untuk mereka (dan untuk TV) daftar hadir juga ada di <code>{{ route('board') }}</code>.</p>
            <p class="hint" data-copy-status aria-live="polite"></p>
        </div>

        <div class="privacy-note">
            <x-icon name="info" :size="18" />
            <p>Yang tampil hanya nama, jabatan, dan keterangan hari ini (hadir, terlambat beserta menitnya, belum datang, izin, sakit,
                cuti, dinas luar), serta jam datang & pulang bila dipilih. <strong>Alasan izin, lampiran, dan lokasi GPS tidak pernah ditampilkan.</strong>
                Halaman ini tidak ikut dicari mesin pencari.</p>
        </div>
    </section>

    <div class="form-actions">
        <button type="submit" class="btn btn--primary btn--lg"><x-icon name="check" :size="18" /> Simpan profil</button>
    </div>
</form>
@endsection
