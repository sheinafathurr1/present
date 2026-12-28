<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\EmployeeType;
use App\Models\Attendance;
use App\Models\Holiday;
use App\Models\User;
use App\Services\AttendanceService;
use App\Support\DailySummary;
use App\Support\MonthlyReport;
use App\Support\SchoolSettings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * Libur khusus satu jenis: mis. libur semester untuk guru, tenaga kependidikan tetap masuk.
 */
class HolidayForTypeTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $guru;

    private User $tendik;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->setDate(2026, 12, 28)->setTime(9, 0)); // Senin
        $this->setUpSchool(['school_name' => 'SD Indriyasana']);
        $this->admin = User::factory()->admin()->create();
        $this->guru = User::factory()->create(['name' => 'Ani Guru']);
        $this->tendik = User::factory()->tendik()->create(['name' => 'Joko Tendik']);
    }

    private function addSemesterBreakForTeachers(): void
    {
        $this->actingAs($this->admin)->post('/hari-libur', [
            'name' => 'Libur semester ganjil',
            'date' => '2026-12-28',
            'end_date' => '2027-01-02',
            'applies_to' => 'guru',
        ])->assertSessionHas('success', fn ($message) => str_contains($message, 'untuk guru'));
    }

    public function test_teacher_only_break_keeps_staff_working(): void
    {
        $this->addSemesterBreakForTeachers();
        $this->assertSame(EmployeeType::Guru, Holiday::where('date', '2026-12-28')->first()->applies_to);

        $settings = app(SchoolSettings::class);
        $today = CarbonImmutable::parse('2026-12-28');
        $this->assertFalse($settings->isSchoolDay($today, EmployeeType::Guru));
        $this->assertTrue($settings->isSchoolDay($today, EmployeeType::Tendik));
        $this->assertTrue($settings->isSchoolDay($today), 'Sekolah tetap buka karena tendik masuk');
        $this->assertSame([EmployeeType::Tendik], $settings->typesWorkingOn($today));

        $service = app(AttendanceService::class);
        $this->assertSame('Hari ini libur: Libur semester ganjil.', $service->dayOffReason($today, EmployeeType::Guru));
        $this->assertNull($service->dayOffReason($today, EmployeeType::Tendik));
        $this->assertNull($service->dayOffReason($today));

        // Guru melihat keterangan libur; tendik tetap bisa presensi.
        $this->actingAs($this->guru)->get('/presensi')->assertOk()->assertSee('Libur semester ganjil');
        $this->actingAs($this->tendik)->get('/presensi')->assertOk()->assertDontSee('Libur semester ganjil');

        // Daftar hadir & dashboard: hanya tendik, dengan nama liburnya.
        $this->get('/kehadiran')->assertOk()
            ->assertSee('Hari ini guru libur (Libur semester ganjil); hanya tenaga kependidikan yang masuk.')
            ->assertSee('Joko Tendik')->assertDontSee('Ani Guru');
        $this->assertSame(1, DailySummary::for($today)['total']);
        $this->actingAs($this->admin)->get('/dashboard')->assertOk()->assertSee('(Libur semester ganjil)');

        $this->actingAs($this->admin)->get('/hari-libur?tahun=2026')->assertOk()->assertSee('Khusus guru');
    }

    public function test_marking_absent_skips_teachers_on_their_break(): void
    {
        $this->addSemesterBreakForTeachers();
        $this->travelTo(now()->setTime(16, 5));

        Artisan::call('presensi:tandai-alpa');

        $this->assertDatabaseMissing('attendances', ['user_id' => $this->guru->id, 'date' => '2026-12-28']);
        $this->assertSame(AttendanceStatus::Alpa, Attendance::where('user_id', $this->tendik->id)->first()->status);
    }

    public function test_adding_the_break_late_removes_automatic_absences_only(): void
    {
        // Libur belum dicatat: sore hari semua yang belum presensi ditandai Alpa otomatis.
        $this->travelTo(now()->setTime(16, 5));
        Artisan::call('presensi:tandai-alpa');
        $other = User::factory()->create(['name' => 'Budi Guru']);
        Attendance::create(['user_id' => $other->id, 'date' => '2026-12-28', 'status' => AttendanceStatus::Hadir, 'check_in_at' => now()->setTime(7, 0)]);
        $this->assertSame(2, Attendance::where('status', AttendanceStatus::Alpa)->count());

        $this->addSemesterBreakForTeachers();

        // Alpa otomatis guru dihapus; Alpa tendik & presensi sungguhan tetap.
        $this->assertDatabaseMissing('attendances', ['user_id' => $this->guru->id, 'date' => '2026-12-28']);
        $this->assertSame(AttendanceStatus::Alpa, Attendance::where('user_id', $this->tendik->id)->first()->status);
        $this->assertSame(AttendanceStatus::Hadir, Attendance::where('user_id', $other->id)->first()->status);
    }

    public function test_monthly_report_counts_school_days_per_type(): void
    {
        $this->addSemesterBreakForTeachers();

        $report = MonthlyReport::build(CarbonImmutable::parse('2026-12-01'), app(SchoolSettings::class));
        $rows = collect($report['rows'])->keyBy(fn ($row) => $row['user']->id);

        // Sampai hari ini (Senin 28 Des): guru Senin–Jumat = 20 hari, minus 28 Des (libur semester) = 19.
        // Tendik Senin–Sabtu = 24 hari; libur semester tidak berlaku.
        $this->assertSame(19, $rows[$this->guru->id]['school_days']);
        $this->assertSame(24, $rows[$this->tendik->id]['school_days']);
        $this->assertSame('Libur semester ganjil', $rows[$this->guru->id]['holiday']['2026-12-28']);
        $this->assertNull($rows[$this->tendik->id]['holiday']['2026-12-28']);
    }

    public function test_teacher_break_does_not_override_national_holidays(): void
    {
        Holiday::create(['date' => '2026-12-31', 'name' => 'Malam tahun baru', 'type' => Holiday::TYPE_JOINT, 'is_auto' => true]);
        Holiday::create(['date' => '2027-01-01', 'name' => 'Tahun Baru 2027 Masehi', 'type' => Holiday::TYPE_NATIONAL, 'is_auto' => true]);

        $this->actingAs($this->admin)->post('/hari-libur', [
            'name' => 'Libur semester ganjil', 'date' => '2026-12-28', 'end_date' => '2027-01-02', 'applies_to' => 'guru',
        ])->assertSessionHas('success', fn ($message) => str_contains($message, '2 hari yang sudah libur untuk semua'));

        $newYear = Holiday::where('date', '2027-01-01')->first();
        $this->assertSame('Tahun Baru 2027 Masehi', $newYear->name);
        $this->assertNull($newYear->applies_to);
        $this->assertTrue($newYear->is_auto);
        $this->assertSame([], app(SchoolSettings::class)->typesWorkingOn(CarbonImmutable::parse('2027-01-01')), 'Tahun baru tetap libur untuk tendik');
        $this->assertSame(EmployeeType::Guru, Holiday::where('date', '2027-01-02')->first()->applies_to);
    }

    public function test_holiday_for_everyone_is_the_default(): void
    {
        $this->actingAs($this->admin)->post('/hari-libur', ['name' => 'Rapat dinas', 'date' => '2026-12-29'])->assertRedirect();

        $holiday = Holiday::where('date', '2026-12-29')->first();
        $this->assertNull($holiday->applies_to);
        $this->assertSame([], app(SchoolSettings::class)->typesWorkingOn(CarbonImmutable::parse('2026-12-29')));

        $this->actingAs($this->admin)->post('/hari-libur', ['name' => 'X', 'date' => '2026-12-30', 'applies_to' => 'murid'])
            ->assertSessionHasErrors('applies_to');
    }
}
