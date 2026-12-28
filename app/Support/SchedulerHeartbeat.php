<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Detak penjadwal: dicatat tiap menit oleh `php artisan schedule:run` (cron di hosting).
 * Dipakai untuk memberi tahu admin bila cron tidak berjalan, karena tanpa cron yang
 * tidak datang tidak otomatis tercatat "Tidak hadir tanpa keterangan".
 */
class SchedulerHeartbeat
{
    public const KEY = 'presensi:penjadwal-terakhir';

    /** Dianggap berjalan bila detak terakhir tidak lebih lama dari ini (menit). */
    public const HEALTHY_MINUTES = 10;

    public static function beat(): void
    {
        Cache::forever(self::KEY, now()->getTimestamp());
    }

    public static function lastRun(): ?CarbonImmutable
    {
        try {
            $timestamp = Cache::get(self::KEY);
        } catch (Throwable) {
            return null;
        }

        return is_numeric($timestamp)
            ? CarbonImmutable::createFromTimestamp((int) $timestamp)->setTimezone(config('app.timezone'))
            : null;
    }

    public static function healthy(): bool
    {
        $last = self::lastRun();

        return $last !== null && $last->gte(now()->subMinutes(self::HEALTHY_MINUTES));
    }
}
