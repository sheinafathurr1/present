{{--
    Status penjadwal otomatis (cron) untuk admin. $compact = true: hanya tampil bila ada masalah.
--}}
@php
    $lastRun = \App\Support\SchedulerHeartbeat::lastRun();
    $healthy = \App\Support\SchedulerHeartbeat::healthy();
    $markAt = str_replace(':', '.', substr((string) config('presensi.absent_marking_time', '16:00'), 0, 5));
@endphp
@if (! $healthy)
    <div class="alert alert--warning" role="status" id="penjadwal">
        <x-icon name="alert" />
        <div>
            <strong>Penjadwal otomatis (cron) {{ $lastRun ? 'berhenti berjalan' : 'belum pernah berjalan' }}.</strong>
            @if ($lastRun)
                Terakhir berjalan {{ $lastRun->diffForHumans() }} ({{ $lastRun->translatedFormat('l, j F Y H.i') }}).
            @endif
            Tanpa penjadwal, guru & staf yang tidak datang tidak otomatis tercatat <em>Tidak hadir</em> setelah pukul {{ $markAt }},
            dan libur nasional tidak diperbarui. Periksa <em>Cron Jobs</em> di panel hosting: perintahnya harus memakai PHP 8.3
            (lihat PANDUAN-HOSTINGER.md, langkah 5).
        </div>
    </div>
@elseif (empty($compact))
    <p class="scheduler-ok"><x-icon name="check" :size="16" /> Penjadwal otomatis berjalan · terakhir {{ $lastRun->diffForHumans() }}</p>
@endif
