<?php

namespace App\Models;

use App\Enums\EmployeeType;
use App\Support\SchoolSettings;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Hari libur: libur nasional & cuti bersama (diambil otomatis), atau libur
 * sekolah yang ditambahkan admin.
 *
 * Kolom `date` disimpan sebagai string "Y-m-d" (lihat catatan di Attendance).
 * Baris dengan `is_school_day = true` tetap tercatat (mis. libur nasional yang
 * diputuskan tetap masuk), tetapi TIDAK dianggap hari libur.
 * `applies_to` kosong = berlaku untuk semua; berisi guru/tendik = hanya jenis itu yang libur
 * (mis. libur semester: guru libur, tenaga kependidikan tetap masuk).
 */
#[Fillable(['date', 'name', 'type', 'applies_to', 'is_auto', 'is_tentative', 'is_school_day'])]
class Holiday extends Model
{
    public const TYPE_NATIONAL = 'nasional';

    public const TYPE_JOINT = 'cuti_bersama';

    public const TYPE_SCHOOL = 'sekolah';

    protected $attributes = [
        'type' => self::TYPE_SCHOOL,
        'is_auto' => false,
        'is_tentative' => false,
        'is_school_day' => false,
    ];

    protected function casts(): array
    {
        return [
            'is_auto' => 'boolean',
            'is_tentative' => 'boolean',
            'is_school_day' => 'boolean',
            'applies_to' => EmployeeType::class,
        ];
    }

    protected static function booted(): void
    {
        $flush = fn () => app(SchoolSettings::class)->flushHolidayCache();
        static::saved($flush);
        static::deleted($flush);
    }

    /** Libur pada tanggal itu; dengan jenis: libur yang berlaku untuk jenis tersebut. */
    public static function isHoliday(string $date, ?EmployeeType $type = null): bool
    {
        return static::off()->where('date', $date)
            ->when($type, fn (Builder $query) => $query->appliesTo($type))
            ->exists();
    }

    /**
     * Libur yang berlaku untuk jenis ini (libur untuk semua, atau khusus jenis ini).
     *
     * @param  Builder<Holiday>  $query
     */
    public function scopeAppliesTo(Builder $query, EmployeeType $type): void
    {
        $query->where(fn (Builder $query) => $query->whereNull('applies_to')->orWhere('applies_to', $type->value));
    }

    public function appliesToLabel(): ?string
    {
        return match ($this->applies_to) {
            EmployeeType::Guru => 'Khusus guru',
            EmployeeType::Tendik => 'Khusus tenaga kependidikan',
            default => null,
        };
    }

    /**
     * Hanya hari yang benar-benar libur (bukan yang ditandai tetap masuk).
     *
     * @param  Builder<Holiday>  $query
     */
    public function scopeOff(Builder $query): void
    {
        $query->where('is_school_day', false);
    }

    /** @param  Builder<Holiday>  $query */
    public function scopeInYear(Builder $query, int $year): void
    {
        $query->whereBetween('date', ["{$year}-01-01", "{$year}-12-31"]);
    }

    public function typeLabel(): string
    {
        return match ($this->type) {
            self::TYPE_NATIONAL => 'Libur nasional',
            self::TYPE_JOINT => 'Cuti bersama',
            default => 'Libur sekolah',
        };
    }
}
