<?php

namespace App\Http\Controllers;

use App\Enums\AttendanceStatus;
use App\Enums\EmployeeType;
use App\Services\AttendanceService;
use App\Support\DailySummary;
use App\Support\SchoolSettings;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Halaman publik (tanpa login): profil sekolah dan daftar hadir guru & staf hari ini.
 *
 * Sengaja hanya menampilkan nama, jabatan, status hari ini (termasuk terlambat berapa
 * menit), dan jam datang/pulang. Alasan izin, lampiran, dan lokasi GPS tidak pernah
 * ditampilkan di sini.
 */
class PublicBoardController extends Controller
{
    /** Bagian daftar hadir, urut tampil (seperti lembar daftar hadir sekolah). */
    public const SECTIONS = [
        'guru' => 'Guru',
        'tendik' => 'Tenaga Kependidikan',
    ];

    /**
     * Halaman utama (/): pengunjung langsung melihat daftar hadir hari ini. Guru & staf
     * yang sudah masuk diarahkan ke aplikasinya; bila halaman publik dimatikan, ke login.
     */
    public function home(SchoolSettings $settings, AttendanceService $service): Response|RedirectResponse
    {
        if ($user = auth()->user()) {
            return redirect($user->homeRoute());
        }

        return $settings->publicBoardEnabled()
            ? $this->show($settings, $service)
            : redirect()->route('login');
    }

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
     * Daftar hadir hari ini: semua guru & staf yang wajib presensi, per bagian, urut nama.
     *
     * @return array{sections: array<string, list<array<string, mixed>>>, total: int, counts: array<string, int>}
     */
    public static function board(CarbonImmutable $today): array
    {
        $summary = DailySummary::for($today);
        $sections = array_fill_keys(array_keys(self::SECTIONS), []);
        $counts = ['hadir' => 0, 'terlambat' => 0, 'izin' => 0, 'belum' => 0, 'alpa' => 0];
        // Lewat jam penandaan (bawaan 16.00) yang belum punya catatan sudah pasti tidak hadir:
        // tampilkan langsung, tanpa menunggu penjadwal menyimpannya (paling lama 15 menit kemudian).
        $closed = $today->isToday()
            && now()->format('H:i') >= substr((string) config('presensi.absent_marking_time', '16:00'), 0, 5);

        foreach ($summary['rows'] as $row) {
            $user = $row['user'];
            $attendance = $row['attendance'];
            $status = $attendance?->status;
            $key = $status?->value ?? ($closed ? 'alpa' : 'belum');

            match (true) {
                $status === null => $counts[$key]++,
                $status->isPresent() => $counts['hadir']++,
                $status->isExcused() => $counts['izin']++,
                default => $counts['alpa']++,
            };
            if ($status === AttendanceStatus::Terlambat) {
                $counts['terlambat']++;
            }

            $until = null;
            if ($status?->isExcused() && $attendance->leaveRequest && $attendance->leaveRequest->end_date > $today->toDateString()) {
                $until = $attendance->leaveRequest->end();
            }

            $sections[$user->employee_type->value][] = [
                // Penanda baris untuk animasi saat status berubah (bukan id akun).
                'key' => substr(hash('sha256', 'papan-hadir|'.$user->id), 0, 10),
                'name' => $user->name,
                'position' => $user->position ?: $user->employee_type->label(),
                'status' => $key,
                'label' => match ($key) {
                    'belum' => 'Belum datang',
                    'alpa' => 'Tanpa keterangan',
                    default => $status->label(),
                },
                'late' => $status === AttendanceStatus::Terlambat ? (int) $attendance->late_minutes : null,
                'in' => $attendance?->check_in_at?->format('H.i'),
                'out' => $attendance?->check_out_at?->format('H.i'),
                'until' => $until,
                'sort' => self::sortName($user->name),
            ];
        }

        foreach ($sections as &$people) {
            usort($people, fn (array $a, array $b) => strnatcasecmp($a['sort'], $b['sort']));
        }
        unset($people);

        return [
            'sections' => array_filter($sections),
            'total' => $summary['total'],
            'counts' => $counts,
            // Jenis yang bekerja hari ini (mis. Sabtu atau libur semester guru: tendik saja).
            'types' => $types = app(SchoolSettings::class)->typesWorkingOn($today),
            'off_name' => self::offName($today, $types),
        ];
    }

    /** Nama libur bagi jenis yang tidak bekerja hari ini (mis. "Libur semester ganjil"), bila ada. */
    public static function offName(CarbonImmutable $today, array $types): ?string
    {
        if (count($types) !== 1) {
            return null;
        }
        $off = $types[0] === EmployeeType::Guru ? EmployeeType::Tendik : EmployeeType::Guru;

        return AttendanceService::holidayOn($today, $off)?->name;
    }

    /** Urutkan menurut nama, bukan gelar di depannya ("Drs. Bambang" masuk huruf B). */
    private static function sortName(string $name): string
    {
        return (string) preg_replace('/^((drs?|dra|dr|h|hj|ir|prof)\.?\s+)+/i', '', trim($name));
    }

    /** Sapaan sesuai jam. */
    public static function greeting(?CarbonImmutable $now = null): string
    {
        $hour = ($now ?? CarbonImmutable::now())->hour;

        return match (true) {
            $hour < 4 => 'Selamat malam',
            $hour < 11 => 'Selamat pagi',
            $hour < 15 => 'Selamat siang',
            $hour < 18 => 'Selamat sore',
            default => 'Selamat malam',
        };
    }
}
