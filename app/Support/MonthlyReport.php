<?php

namespace App\Support;

use App\Enums\AttendanceStatus;
use App\Enums\EmployeeType;
use App\Models\Attendance;
use App\Models\Holiday;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Rekap kehadiran bulanan guru & staf: matriks orang × tanggal beserta jumlahnya.
 */
class MonthlyReport
{
    /**
     * @param  Collection<int, User>|null  $users  bawaan: semua yang wajib presensi
     * @return array{
     *     month: CarbonImmutable,
     *     days: list<array{date: string, day: int, weekday: string, school: bool, school_for: array<string, bool>, holiday: ?string, today: bool, future: bool}>,
     *     rows: list<array{user: User, cells: array<string, ?Attendance>, school: array<string, bool>, totals: array<string, int>, missing: int, late_minutes: int, early_count: int, school_days: int, percentage: int}>,
     *     school_day_count: int,
     *     totals: array<string, int>,
     * }
     */
    public static function build(CarbonImmutable $month, SchoolSettings $settings, ?EmployeeType $type = null, ?Collection $users = null): array
    {
        $users ??= User::attending()
            ->when($type, fn ($query) => $query->where('employee_type', $type))
            ->orderBy('name')
            ->get();

        return ['month' => $month->startOfMonth()] + self::period($month->startOfMonth(), $month->endOfMonth()->startOfDay(), $settings, $users);
    }

    /**
     * Rekap untuk rentang tanggal bebas (dipakai juga untuk ekspor).
     *
     * @param  Collection<int, User>  $users
     */
    public static function period(CarbonImmutable $start, CarbonImmutable $end, SchoolSettings $settings, Collection $users): array
    {
        $start = $start->startOfDay();
        $end = $end->startOfDay();
        $today = CarbonImmutable::today();

        $holidays = Holiday::off()->whereBetween('date', [$start->toDateString(), $end->toDateString()])->get()->keyBy('date');
        // Hari kerja per jenis (mis. tendik juga Sabtu): "school" = sekolah buka untuk salah satu.
        $workDays = [];
        foreach (EmployeeType::cases() as $employeeType) {
            $workDays[$employeeType->value] = $settings->schoolDays($employeeType);
        }

        $days = [];
        for ($date = $start; $date->lte($end); $date = $date->addDay()) {
            $key = $date->toDateString();
            $days[] = [
                'date' => $key,
                'day' => $date->day,
                'weekday' => $date->translatedFormat('D'),
                'label' => $date->translatedFormat('l, d F Y'),
                // Libur bisa khusus satu jenis (mis. libur semester guru): nama libur per jenis.
                'holiday_for' => $holidayFor = array_map(
                    fn (string $type) => isset($holidays[$key]) && in_array($holidays[$key]->applies_to?->value, [null, $type], true) ? $holidays[$key]->name : null,
                    array_combine(array_keys($workDays), array_keys($workDays)),
                ),
                'school_for' => array_combine(array_keys($workDays), array_map(
                    fn (array $weekdays, string $type) => in_array($date->dayOfWeekIso, $weekdays, true) && $holidayFor[$type] === null,
                    $workDays,
                    array_keys($workDays),
                )),
                'holiday' => $holidays[$key]->name ?? null,
                'today' => $date->isSameDay($today),
                'future' => $date->gt($today),
            ];
            $days[array_key_last($days)]['school'] = in_array(true, $days[array_key_last($days)]['school_for'], true);
        }

        $attendances = Attendance::whereIn('user_id', $users->pluck('id'))
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->with('leaveRequest')
            ->get()
            ->groupBy('user_id');

        $statusKeys = array_map(fn (AttendanceStatus $status) => $status->value, AttendanceStatus::cases());
        $grand = array_fill_keys($statusKeys, 0);

        $rows = [];
        foreach ($users as $user) {
            $byDate = ($attendances[$user->id] ?? collect())->keyBy('date');
            $totals = array_fill_keys($statusKeys, 0);
            $cells = [];
            $school = [];
            $holiday = [];
            $missing = 0;
            $schoolDaysSoFar = 0;

            foreach ($days as $day) {
                $attendance = $byDate[$day['date']] ?? null;
                $cells[$day['date']] = $attendance;
                // Hari sekolah menurut jenis orang ini (mis. Sabtu bukan hari kerja guru).
                $school[$day['date']] = $isSchool = $day['school_for'][$user->employee_type->value] ?? $day['school'];
                $holiday[$day['date']] = $day['holiday_for'][$user->employee_type->value];

                if ($isSchool && ! $day['future']) {
                    $schoolDaysSoFar++;
                }

                if ($attendance) {
                    $totals[$attendance->status->value]++;
                    $grand[$attendance->status->value]++;
                } elseif ($isSchool && ! $day['future'] && ! $day['today']) {
                    $missing++;
                }
            }

            $present = $totals['hadir'] + $totals['terlambat'];

            $rows[] = [
                'user' => $user,
                'cells' => $cells,
                'school' => $school,
                'holiday' => $holiday,
                'totals' => $totals,
                'missing' => $missing,
                'late_minutes' => (int) $byDate->sum('late_minutes'),
                'early_count' => $byDate->where('early_minutes', '>', 0)->count(),
                'early_minutes' => (int) $byDate->sum('early_minutes'),
                'school_days' => $schoolDaysSoFar,
                'percentage' => $schoolDaysSoFar > 0 ? (int) round($present / $schoolDaysSoFar * 100) : 0,
            ];
        }

        return [
            'days' => $days,
            'rows' => $rows,
            'school_day_count' => count(array_filter($days, fn (array $day) => $day['school'])),
            'school_day_count_by_type' => array_map(
                fn (string $type) => count(array_filter($days, fn (array $day) => $day['school_for'][$type])),
                array_combine(array_keys($workDays), array_keys($workDays)),
            ),
            'totals' => $grand,
        ];
    }
}
