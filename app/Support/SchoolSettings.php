<?php

namespace App\Support;

use App\Enums\EmployeeType;
use App\Models\Holiday;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Storage;

/**
 * Pengaturan sekolah yang bisa diubah admin lewat dashboard.
 *
 * Nilai disimpan di tabel `settings` (JSON) dan digabung dengan nilai bawaan
 * dari config/presensi.php. Didaftarkan sebagai singleton sehingga database
 * hanya dibaca sekali per request.
 */
class SchoolSettings
{
    /** @var array<string, mixed>|null */
    private ?array $values = null;

    /** Nilai yang tersimpan di database saja (tanpa bawaan). @var array<string, mixed> */
    private array $stored = [];

    /** @var array<string, bool> */
    private array $holidayCache = [];

    /** Lokasi logo yang sudah diperiksa (false = belum diperiksa). */
    private string|false|null $logo = false;

    /** @return array<string, mixed> */
    public function all(): array
    {
        if ($this->values === null) {
            $stored = Setting::query()->pluck('value', 'key')
                ->map(fn (?string $value) => json_decode((string) $value, true))
                ->all();

            $this->stored = $stored;
            $this->values = array_merge(config('presensi.defaults', []), $stored);
        }

        return $this->values;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->all()[$key] ?? $default;
    }

    /** @param  array<string, mixed>  $values */
    public function update(array $values): void
    {
        foreach ($values as $key => $value) {
            Setting::updateOrCreate(['key' => $key], ['value' => json_encode($value)]);
        }

        $this->values = null;
        $this->holidayCache = [];
        $this->logo = false;
    }

    public function schoolName(): string
    {
        return (string) $this->get('school_name', config('app.name'));
    }

    /* ---------- Profil sekolah & halaman publik ---------- */

    /** Isian profil yang boleh kosong (diubah di menu Profil Sekolah). */
    public const PROFILE_FIELDS = ['school_tagline', 'school_npsn', 'principal_name', 'school_address', 'school_phone', 'school_email', 'school_website'];

    /** Satu isian profil, atau null bila kosong. */
    public function profile(string $key): ?string
    {
        $value = $this->get($key);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /** Lokasi file logo di disk privat, bila ada dan filenya masih tersedia. */
    public function logoPath(): ?string
    {
        if ($this->logo === false) {
            $path = $this->profile('school_logo');
            $this->logo = $path !== null && Storage::disk('local')->exists($path) ? $path : null;
        }

        return $this->logo;
    }

    public function hasLogo(): bool
    {
        return $this->logoPath() !== null;
    }

    /** Alamat logo. Nama filenya acak, jadi ikut berganti saat logo diganti (aman di-cache browser). */
    public function logoUrl(): ?string
    {
        $path = $this->logoPath();

        return $path === null ? null : route('school.logo', ['v' => pathinfo($path, PATHINFO_FILENAME)]);
    }

    public function publicBoardEnabled(): bool
    {
        return (bool) $this->get('public_board', true);
    }

    public function publicBoardShowsTimes(): bool
    {
        return (bool) $this->get('public_board_times', true);
    }

    /* ---------- Lokasi ---------- */

    public function hasLocation(): bool
    {
        return is_numeric($this->get('school_lat')) && is_numeric($this->get('school_lng'));
    }

    public function schoolLat(): ?float
    {
        return $this->hasLocation() ? (float) $this->get('school_lat') : null;
    }

    public function schoolLng(): ?float
    {
        return $this->hasLocation() ? (float) $this->get('school_lng') : null;
    }

    /** Radius area presensi dari titik sekolah (meter). */
    public function radius(): int
    {
        return max(10, (int) $this->get('radius_m', 100));
    }

    /** Akurasi GPS terburuk yang masih diterima (meter). */
    public function maxAccuracy(): int
    {
        return max(10, (int) $this->get('max_accuracy_m', 100));
    }

    /* ---------- Jam kerja ---------- */

    /** Jam masuk (HH:MM) untuk orang ini: jadwal pribadinya, atau jadwal guru/tendik. */
    public function workStartFor(User $user): string
    {
        return $user->work_start ?: (string) $this->get($this->typeKey($user).'_start', '07:00');
    }

    /** Jam pulang (HH:MM) untuk orang ini. */
    public function workEndFor(User $user): string
    {
        return $user->work_end ?: (string) $this->get($this->typeKey($user).'_end', '13:00');
    }

    public function lateTolerance(): int
    {
        return max(0, (int) $this->get('late_tolerance_minutes', 15));
    }

    public function checkInOpens(): string
    {
        return (string) $this->get('check_in_opens', '05:00');
    }

    private function typeKey(User $user): string
    {
        return ($user->employee_type ?? EmployeeType::Guru)->value;
    }

    /* ---------- Hari sekolah ---------- */

    /**
     * Hari kerja (format ISO: 1 = Senin ... 7 = Minggu). Guru dan staf tendik bisa berbeda,
     * mis. tendik masuk hari Sabtu sedangkan guru tidak. Tanpa jenis: hari yang dipakai
     * salah satu (sekolah buka).
     *
     * @return list<int>
     */
    public function schoolDays(?EmployeeType $type = null): array
    {
        if ($type === null) {
            $days = array_unique([...$this->schoolDays(EmployeeType::Guru), ...$this->schoolDays(EmployeeType::Tendik)]);
            sort($days);

            return array_values($days);
        }

        $this->all();
        // Pengaturan lama (satu daftar untuk semua) tetap dipakai sampai diubah di menu Pengaturan.
        $days = $this->stored['school_days_'.$type->value]
            ?? $this->stored['school_days']
            ?? config('presensi.defaults.school_days_'.$type->value, [1, 2, 3, 4, 5, 6]);

        $days = array_values(array_unique(array_map('intval', (array) $days)));
        sort($days);

        return $days;
    }

    /** @return list<EmployeeType> jenis pegawai yang bekerja pada tanggal ini (kosong bila libur). */
    public function typesWorkingOn(CarbonInterface $date): array
    {
        return array_values(array_filter(EmployeeType::cases(), fn (EmployeeType $type) => $this->isSchoolDay($date, $type)));
    }

    /** Apakah cuti bersama dihitung sebagai hari libur sekolah. */
    public function jointHolidaysAreOff(): bool
    {
        return (bool) $this->get('joint_holidays_off', true);
    }

    /** Lupakan hasil pengecekan hari libur (dipanggil saat data libur berubah). */
    public function flushHolidayCache(): void
    {
        $this->holidayCache = [];
    }

    /**
     * Hari sekolah = termasuk hari kerja dan bukan hari libur. Tanpa jenis: hari kerja
     * salah satu jenis (guru atau tendik).
     */
    public function isSchoolDay(CarbonInterface $date, ?EmployeeType $type = null): bool
    {
        if ($type === null) {
            // Sekolah buka bila salah satu jenis bekerja (libur bisa khusus guru atau tendik).
            return $this->isSchoolDay($date, EmployeeType::Guru) || $this->isSchoolDay($date, EmployeeType::Tendik);
        }

        if (! in_array($date->dayOfWeekIso, $this->schoolDays($type), true)) {
            return false;
        }

        $date = $date->toDateString();

        return ! ($this->holidayCache[$date.'|'.$type->value] ??= Holiday::isHoliday($date, $type));
    }
}
