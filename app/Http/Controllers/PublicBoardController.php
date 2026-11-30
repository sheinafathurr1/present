<?php

namespace App\Http\Controllers;

use App\Services\AttendanceService;
use App\Support\DailySummary;
use App\Support\SchoolSettings;
use Carbon\CarbonImmutable;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Halaman publik (tanpa login): profil sekolah dan daftar hadir guru & staf hari ini.
 *
 * Sengaja hanya menampilkan nama, jabatan, dan status hari ini. Alasan izin,
 * lampiran, lokasi GPS, dan menit keterlambatan tidak pernah ditampilkan di sini.
 */
class PublicBoardController extends Controller
{
    /** Kelompok di halaman publik, urut tampil. */
    public const GROUPS = [
        'hadir' => 'Sudah hadir',
        'belum' => 'Belum hadir',
        'izin' => 'Izin / tidak masuk',
        'alpa' => 'Tidak hadir tanpa keterangan',
    ];

    public function show(SchoolSettings $settings, AttendanceService $service): Response
    {
        abort_unless($settings->publicBoardEnabled(), 404);

        $today = CarbonImmutable::today();
        $dayOff = $service->dayOffReason($today);

        return response()->view('board.show', [
            'today' => $today,
            'dayOff' => $dayOff,
            'board' => $dayOff ? null : self::board($today),
            'showTimes' => $settings->publicBoardShowsTimes(),
        ])->header('Cache-Control', 'no-store');
    }

    /** Logo sekolah (dipakai juga di halaman login & aplikasi). */
    public function logo(SchoolSettings $settings): StreamedResponse
    {
        $path = $settings->logoPath();
        abort_unless($path !== null, 404);

        return Storage::disk('local')->response($path, 'logo-sekolah.'.pathinfo($path, PATHINFO_EXTENSION), [
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
        ], 'inline');
    }

    /**
     * @return array{groups: array<string, list<array<string, mixed>>>, total: int, counts: array<string, int>}
     */
    public static function board(CarbonImmutable $today): array
    {
        $summary = DailySummary::for($today);
        $groups = array_fill_keys(array_keys(self::GROUPS), []);

        foreach ($summary['rows'] as $row) {
            $user = $row['user'];
            $attendance = $row['attendance'];
            $status = $attendance?->status;

            $group = match (true) {
                $status === null => 'belum',
                $status->isPresent() => 'hadir',
                $status->isExcused() => 'izin',
                default => 'alpa',
            };

            $until = null;
            if ($group === 'izin' && $attendance->leaveRequest && $attendance->leaveRequest->end_date > $today->toDateString()) {
                $until = $attendance->leaveRequest->end();
            }

            $groups[$group][] = [
                'name' => $user->name,
                'position' => $user->position ?: $user->employee_type->label(),
                'initials' => $user->initials(),
                // Terlambat tetap ditampilkan sebagai "Hadir" di halaman publik.
                'tone' => match ($group) {
                    'hadir' => $attendance->check_out_at ? 'checkout' : 'hadir',
                    'izin' => $status->tone(),
                    'alpa' => 'alpa',
                    default => 'muted',
                },
                'label' => match ($group) {
                    'hadir' => $attendance->check_out_at ? 'Sudah pulang' : 'Hadir',
                    'izin' => $status->label(),
                    'alpa' => 'Tanpa keterangan',
                    default => 'Belum hadir',
                },
                'in' => $attendance?->check_in_at?->format('H:i'),
                'out' => $attendance?->check_out_at?->format('H:i'),
                'until' => $until,
            ];
        }

        foreach ($groups as &$people) {
            usort($people, fn (array $a, array $b) => strnatcasecmp($a['name'], $b['name']));
        }
        unset($people);

        return [
            'groups' => $groups,
            'total' => $summary['total'],
            'counts' => array_map('count', $groups),
        ];
    }
}
