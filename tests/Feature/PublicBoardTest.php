<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\LeaveType;
use App\Models\Attendance;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Services\AttendanceService;
use App\Support\SchoolSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicBoardTest extends TestCase
{
    use RefreshDatabase;

    private SchoolSettings $settings;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->setDate(2026, 11, 11)->setTime(9, 0)); // Rabu
        $this->settings = $this->setUpSchool([
            'school_name' => 'SD Negeri Contoh 01',
            'school_tagline' => 'Ramah anak dan berprestasi',
            'principal_name' => 'Drs. Bambang Supriyadi',
            'school_npsn' => '20100001',
            'school_address' => 'Jl. Pendidikan No. 1',
            'school_phone' => '(021) 555-0101',
        ]);
    }

    private function staff(): void
    {
        $hadir = User::factory()->create(['name' => 'Ani Hadir', 'position' => 'Guru Kelas 1']);
        $telat = User::factory()->create(['name' => 'Budi Telat']);
        $pulang = User::factory()->create(['name' => 'Fajar Pulang']);
        $sakit = User::factory()->tendik()->create(['name' => 'Citra Sakit', 'position' => 'Staf Tata Usaha']);
        $dinas = User::factory()->create(['name' => 'Gita Dinas']);
        User::factory()->tendik()->create(['name' => 'Dodi Belum', 'position' => 'Penjaga Sekolah']);
        User::factory()->inactive()->create(['name' => 'Eko Nonaktif']);
        User::factory()->admin()->create(['name' => 'Opik Operator']); // tidak wajib presensi

        Attendance::factory()->for($hadir)->create(['check_in_at' => '2026-11-11 06:45:00', 'check_in_distance' => 23]);
        Attendance::factory()->for($telat)->create(['status' => AttendanceStatus::Terlambat, 'check_in_at' => '2026-11-11 07:35:00', 'late_minutes' => 35]);
        Attendance::factory()->for($pulang)->create(['check_in_at' => '2026-11-11 06:40:00', 'check_out_at' => '2026-11-11 08:55:00']);

        $service = app(AttendanceService::class);
        $service->recordLeave(LeaveRequest::factory()->for($sakit)->create(['type' => LeaveType::Sakit, 'reason' => 'Demam tinggi']));
        $service->recordLeave(LeaveRequest::factory()->for($dinas)->create([
            'type' => LeaveType::DinasLuar, 'reason' => 'Rapat KKG', 'start_date' => '2026-11-11', 'end_date' => '2026-11-13',
        ]));
    }

    public function test_guest_sees_school_profile_and_who_is_present(): void
    {
        $this->staff();

        $response = $this->get('/kehadiran')->assertOk();
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        $response
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertSee('SD Negeri Contoh 01')
            ->assertSee('Ramah anak dan berprestasi')
            ->assertSee('NPSN 20100001')
            ->assertSee('Kepala sekolah: Drs. Bambang Supriyadi')
            ->assertSee('Rabu, 11 November 2026')
            ->assertSee('Jl. Pendidikan No. 1')
            ->assertSee('href="tel:0215550101"', false)
            ->assertSee('<strong>3</strong> dari 6 orang sudah hadir', false)
            ->assertSeeInOrder([
                'Sudah hadir', 'Ani Hadir', 'Guru Kelas 1', 'Datang 06:45',
                'Budi Telat', 'Hadir', 'Datang 07:35',
                'Fajar Pulang', 'Sudah pulang', '06:40–08:55',
                'Belum hadir', 'Dodi Belum', 'Penjaga Sekolah',
                'Izin / tidak masuk', 'Citra Sakit', 'Sakit', 'Gita Dinas', 'Dinas luar', 's.d. 13 Nov',
            ])
            ->assertSee('Masuk guru & staf', false);

        // Yang bersifat pribadi tidak pernah tampil di halaman publik.
        $response
            ->assertDontSee('Terlambat')
            ->assertDontSee('35 menit')
            ->assertDontSee('Demam tinggi')
            ->assertDontSee('Rapat KKG')
            ->assertDontSee('23 m')
            ->assertDontSee('Eko Nonaktif')
            ->assertDontSee('Opik Operator')
            ->assertDontSee('Tanpa keterangan');
    }

    public function test_absent_without_notice_after_marking(): void
    {
        $alpa = User::factory()->create(['name' => 'Hana Alpa']);
        Attendance::factory()->for($alpa)->create(['status' => AttendanceStatus::Alpa, 'check_in_at' => null, 'source' => Attendance::SOURCE_SYSTEM]);
        User::factory()->create(['name' => 'Iwan Belum']);

        $this->get('/kehadiran')->assertOk()
            ->assertSeeInOrder(['Belum hadir', 'Iwan Belum', 'Tidak hadir tanpa keterangan', 'Hana Alpa', 'Tanpa keterangan'])
            ->assertSee('Belum ada yang hadir.')
            ->assertDontSee('Alpa</span>', false);
    }

    public function test_times_can_be_hidden_and_page_turned_off(): void
    {
        $this->staff();
        $this->settings->update(['public_board_times' => false]);

        $this->get('/kehadiran')->assertOk()
            ->assertSee('Ani Hadir')
            ->assertSee('Sudah pulang')
            ->assertDontSee('06:45')
            ->assertDontSee('Datang');

        $this->get('/login')->assertSee('Lihat daftar hadir guru & staf hari ini', false);

        $this->settings->update(['public_board' => false]);

        $this->get('/kehadiran')->assertNotFound();
        $this->get('/login')->assertDontSee('Lihat daftar hadir');
        $this->actingAs(User::factory()->pimpinan()->create())->get('/dashboard')->assertDontSee('Halaman publik');
    }

    public function test_day_off_shows_a_notice_instead_of_the_list(): void
    {
        $this->staff();

        $this->travelTo(now()->setDate(2026, 11, 15)->setTime(9, 0)); // Minggu
        $this->get('/kehadiran')->assertOk()
            ->assertSee('Minggu, 15 November 2026')
            ->assertSee('Tidak ada jadwal presensi hari ini')
            ->assertSee('Minggu bukan hari sekolah.')
            ->assertDontSee('Ani Hadir');

        $this->travelTo(now()->setDate(2026, 11, 16)->setTime(9, 0));
        Holiday::create(['date' => '2026-11-16', 'name' => 'Libur Semester', 'type' => Holiday::TYPE_SCHOOL, 'is_school_day' => false]);
        $this->get('/kehadiran')->assertOk()->assertSee('Hari ini libur: Libur Semester.');
    }

    public function test_empty_school_and_signed_in_user(): void
    {
        $this->get('/kehadiran')->assertOk()->assertSee('Belum ada data guru & staf', false);

        $guru = User::factory()->create(['name' => 'Ani Hadir']);
        $this->actingAs($guru)->get('/kehadiran')->assertOk()
            ->assertSee('Buka aplikasi')
            ->assertDontSee('Masuk guru & staf', false);
    }

    public function test_dashboard_links_to_public_page(): void
    {
        $this->actingAs(User::factory()->pimpinan()->create())->get('/dashboard')
            ->assertSee('Halaman publik')
            ->assertSee(route('board'));
    }
}
