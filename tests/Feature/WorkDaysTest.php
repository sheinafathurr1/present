<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\EmployeeType;
use App\Enums\LeaveType;
use App\Models\Attendance;
use App\Models\Setting;
use App\Models\User;
use App\Support\DailySummary;
use App\Support\MonthlyReport;
use App\Support\SchoolSettings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Hari kerja berbeda per jenis: bawaannya guru Senin–Jumat, tenaga kependidikan Senin–Sabtu.
 */
class WorkDaysTest extends TestCase
{
    use RefreshDatabase;

    private SchoolSettings $settings;

    private User $guru;

    private User $tendik;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->setDate(2026, 11, 14)->setTime(6, 50)); // Sabtu
        $this->settings = $this->setUpSchool(['school_name' => 'SD Negeri Contoh 01']);
        $this->guru = User::factory()->create(['name' => 'Ani Guru', 'position' => 'Guru Kelas 1']);
        $this->tendik = User::factory()->tendik()->create(['name' => 'Joko Tendik', 'position' => 'Staf Tata Usaha']);
    }

    public function test_default_work_days_differ_per_type(): void
    {
        $this->assertSame([1, 2, 3, 4, 5], $this->settings->schoolDays(EmployeeType::Guru));
        $this->assertSame([1, 2, 3, 4, 5, 6], $this->settings->schoolDays(EmployeeType::Tendik));
        $this->assertSame([EmployeeType::Tendik], $this->settings->typesWorkingOn(CarbonImmutable::today()));
        $this->assertSame([], $this->settings->typesWorkingOn(CarbonImmutable::parse('2026-11-15'))); // Minggu
    }

    public function test_on_saturday_only_tendik_does_presence(): void
    {
        $this->actingAs($this->guru)->post('/presensi/masuk', $this->gps())
            ->assertSessionHas('error', 'Sabtu bukan hari kerja guru. Presensi tidak diperlukan.');
        $this->get('/presensi')->assertOk()->assertSee('Sabtu bukan hari kerja guru.');

        $this->actingAs($this->tendik)->post('/presensi/masuk', $this->gps())->assertSessionHas('success');

        $this->assertSame(0, $this->guru->attendances()->count());
        $this->assertSame(AttendanceStatus::Hadir, $this->tendik->attendances()->sole()->status);
    }

    public function test_saturday_absent_marking_only_concerns_tendik(): void
    {
        $this->travelTo(now()->setTime(16, 0));

        $this->artisan('presensi:tandai-alpa')->expectsOutputToContain('1 guru/staf ditandai Alpa')->assertSuccessful();

        $this->assertSame(0, $this->guru->attendances()->count());
        $this->assertSame(AttendanceStatus::Alpa, $this->tendik->attendances()->sole()->status);
    }

    public function test_leave_counts_saturday_only_for_tendik(): void
    {
        foreach ([[$this->guru, 2], [$this->tendik, 3]] as [$user, $days]) {
            $this->actingAs($user)->post('/izin', [
                'type' => LeaveType::Izin->value,
                'start_date' => '2026-11-13', // Jumat
                'end_date' => '2026-11-16',   // Senin
                'reason' => 'Urusan keluarga di luar kota.',
            ])->assertSessionHas('success', "Izin 13–16 Nov 2026 tercatat untuk {$days} hari sekolah.");
        }

        $this->assertSame(['2026-11-13', '2026-11-16'], $this->guru->attendances()->orderBy('date')->pluck('date')->all());
        $this->assertContains('2026-11-14', $this->tendik->attendances()->pluck('date')->all());
    }

    public function test_public_board_and_dashboard_on_saturday_show_tendik_only(): void
    {
        Attendance::factory()->for($this->tendik)->create(['check_in_at' => '2026-11-14 06:45:00']);

        $this->get('/')->assertOk()
            ->assertSee('Joko Tendik')
            ->assertDontSee('Ani Guru')
            ->assertSee('A. Tenaga Kependidikan', false)
            ->assertDontSee('. Guru<', false)
            ->assertSee('Semua tenaga kependidikan sudah hadir', false)
            ->assertSee('Hari ini guru libur; hanya tenaga kependidikan yang masuk.');

        $this->actingAs(User::factory()->pimpinan()->create())->get('/dashboard')->assertOk()
            ->assertSee('Joko Tendik')
            ->assertDontSee('Ani Guru')
            ->assertSee('yang bekerja;', false);

        $this->get('/dashboard?jenis=guru')->assertSee('Sabtu bukan hari kerja guru.');

        // Tren: hari Sabtu dihitung dari tendik saja (1 dari 1 = 100%).
        $trend = collect(DailySummary::trend(CarbonImmutable::today(), $this->settings))->keyBy('date');
        $this->assertSame(100, $trend['2026-11-14']['percentage']);
    }

    public function test_monthly_report_counts_work_days_per_person(): void
    {
        $report = MonthlyReport::build(CarbonImmutable::parse('2026-11-01'), $this->settings);
        $rows = collect($report['rows'])->keyBy(fn ($row) => $row['user']->name);

        // 1–14 November: 10 hari Senin–Jumat, ditambah Sabtu 7 & 14 untuk tendik.
        $this->assertSame(10, $rows['Ani Guru']['school_days']);
        $this->assertSame(12, $rows['Joko Tendik']['school_days']);
        $this->assertFalse($rows['Ani Guru']['school']['2026-11-07']);
        $this->assertTrue($rows['Joko Tendik']['school']['2026-11-07']);
        $this->assertSame(['guru' => 21, 'tendik' => 25], $report['school_day_count_by_type']);

        $this->actingAs(User::factory()->pimpinan()->create())->get('/rekap?bulan=2026-11')->assertOk()
            ->assertSee('21 hari kerja guru · 25 hari kerja staf tendik');
    }

    public function test_settings_save_both_lists_and_replace_the_old_single_list(): void
    {
        // Pengaturan lama (satu daftar untuk semua) tetap berlaku sampai diubah.
        Setting::create(['key' => 'school_days', 'value' => json_encode([1, 2, 3, 4, 5, 6])]);
        $settings = app(SchoolSettings::class);
        $settings->update([]);
        $this->assertSame([1, 2, 3, 4, 5, 6], $settings->schoolDays(EmployeeType::Guru));

        $this->actingAs(User::factory()->admin()->create())->get('/pengaturan')->assertOk()
            ->assertSee('name="school_days_guru[]"', false)
            ->assertSee('name="school_days_tendik[]"', false);

        $this->put('/pengaturan', [
            ...SettingsTest::validPayload(),
            'school_days_guru' => ['1', '2', '3', '4', '5'],
            'school_days_tendik' => ['1', '2', '3', '4', '5', '6'],
        ])->assertSessionHasNoErrors();

        $settings = app(SchoolSettings::class);
        $this->assertSame([1, 2, 3, 4, 5], $settings->schoolDays(EmployeeType::Guru));
        $this->assertSame([1, 2, 3, 4, 5, 6], $settings->schoolDays(EmployeeType::Tendik));
        $this->assertFalse(Setting::where('key', 'school_days')->exists());
    }
}
