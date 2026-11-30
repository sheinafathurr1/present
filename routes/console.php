<?php

use Illuminate\Support\Facades\Schedule;

/*
| Jadwal otomatis. Agar berjalan, server perlu memanggil
| `php artisan schedule:run` setiap menit (lihat README).
*/

// Tandai Alpa guru/staf yang tidak presensi dan tidak mengajukan izin. Mulai jam penandaan
// (bawaan 16.00) lalu diulang tiap 15 menit sampai tengah malam: bila cron/server sempat tidak
// berjalan tepat pukul 16.00, penandaan hari itu tetap menyusul. Aman diulang, karena yang sudah
// punya catatan (hadir, izin, atau sudah Alpa) dilewati.
$markingTime = substr((string) config('presensi.absent_marking_time', '16:00'), 0, 5);
Schedule::command('presensi:tandai-alpa')
    ->everyFifteenMinutes()
    ->when(fn () => now()->format('H:i') >= $markingTime)
    ->withoutOverlapping();

// Perbarui libur nasional & cuti bersama (tahun ini dan tahun depan) tiap Senin pagi.
Schedule::command('presensi:sinkron-libur')->weeklyOn(1, '05:30');
