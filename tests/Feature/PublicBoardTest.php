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

    public function test_guest_sees_school_profile_and_the_attendance_list(): void
    {
        $this->staff();

        $response = $this->get('/kehadiran')->assertOk();
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        $response
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertSee('SD Negeri Contoh 01')
            ->assertSee('Ramah anak dan berprestasi')
            ->assertSee('NPSN 20100001')
            ->assertSee('Kepala Sekolah: <strong>Drs. Bambang Supriyadi</strong>', false)
            ->assertSee('Rabu, 11 November 2026')
            ->assertSee('Jl. Pendidikan No. 1')
            ->assertSee('href="tel:0215550101"', false)
            ->assertSee('Daftar Hadir Guru dan Tenaga Kependidikan')
            ->assertSee('<strong>Selamat pagi!</strong> Hari ini <span class="hitung hitung--hadir">3 dari 6</span> guru &amp; staf sudah hadir, '
                .'<span class="hitung hitung--terlambat">1</span> di antaranya terlambat. 2 izin dan 1 belum datang.', false)
            // Satu daftar lengkap: guru lalu tenaga kependidikan, masing-masing urut nama.
            ->assertSeeInOrder([
                'A. Guru', '4 orang',
                '1.', 'Ani Hadir', 'Guru Kelas 1', '06.45', '–', 'Hadir',
                '2.', 'Budi Telat', '07.35', 'Terlambat', '35 menit',
                '3.', 'Fajar Pulang', '06.40', '08.55', 'Hadir',
                '4.', 'Gita Dinas', 'Dinas luar', 's.d. 13 Nov',
                'B. Tenaga Kependidikan', '2 orang',
                '1.', 'Citra Sakit', 'Staf Tata Usaha', 'Sakit',
                '2.', 'Dodi Belum', 'Penjaga Sekolah', 'belum datang',
            ])
            ->assertDontSee('(lanjutan)')
            ->assertSee('Masuk guru & staf', false);

        // Yang bersifat pribadi tidak pernah tampil di halaman publik.
        $response
            ->assertDontSee('Demam tinggi')
            ->assertDontSee('Rapat KKG')
            ->assertDontSee('23 m')
            ->assertDontSee('Eko Nonaktif')
            ->assertDontSee('Opik Operator')
            ->assertDontSee('Tidak hadir');
    }

    public function test_after_marking_time_missing_people_show_as_absent_without_waiting_for_cron(): void
    {
        $this->staff(); // Dodi Belum belum punya catatan

        $this->travelTo(now()->setTime(15, 59));
        $this->get('/kehadiran')->assertSeeInOrder(['Dodi Belum', 'belum datang']);

        $this->travelTo(now()->setTime(16, 0));
        $this->get('/kehadiran')->assertOk()
            ->assertSeeInOrder(['Dodi Belum', 'Tidak hadir', 'tanpa keterangan'])
            ->assertSee('1 tidak hadir tanpa keterangan.', false)
            ->assertDontSee('belum datang');

        // Belum ada yang tersimpan: penjadwal yang menyimpannya.
        $this->assertSame(0, User::where('name', 'Dodi Belum')->sole()->attendances()->count());
    }

    public function test_absent_without_notice_after_marking(): void
    {
        $alpa = User::factory()->create(['name' => 'Hana Alpa']);
        Attendance::factory()->for($alpa)->create(['status' => AttendanceStatus::Alpa, 'check_in_at' => null, 'source' => Attendance::SOURCE_SYSTEM]);
        User::factory()->create(['name' => 'Iwan Belum']);

        $this->travelTo(now()->setTime(16, 30));
        $this->get('/kehadiran')->assertOk()
            ->assertSee('<strong>Selamat sore!</strong> Hari ini <span class="hitung hitung--hadir">0 dari 2</span> guru &amp; staf sudah hadir. '
                .'2 tidak hadir tanpa keterangan.', false)
            ->assertSeeInOrder(['Hana Alpa', 'Tidak hadir', 'tanpa keterangan', 'Iwan Belum', 'Tidak hadir', 'tanpa keterangan']);
    }

    public function test_names_sorted_without_titles_and_long_lists_split_in_two(): void
    {
        foreach (['Drs. Ahmad Zaini', 'Bayu Saputra', 'Hj. Citra Lestari'] as $name) {
            User::factory()->create(['name' => $name]);
        }
        foreach (range(1, 9) as $n) {
            User::factory()->create(['name' => 'Guru Tambahan '.$n]);
        }

        // 12 guru + judul bagian = 13 baris: dua halaman, halaman kedua diberi judul lanjutan.
        $this->get('/kehadiran')->assertOk()
            ->assertSee('buku--dua', false)
            ->assertSeeInOrder(['A. Guru', '12 orang', '1.', 'Drs. Ahmad Zaini', '2.', 'Bayu Saputra', '3.', 'Hj. Citra Lestari',
                'A. Guru (lanjutan)', '7.', 'Guru Tambahan 4']);
    }

    public function test_home_page_shows_the_board_to_visitors(): void
    {
        $this->staff();

        $this->get('/')->assertOk()
            ->assertSee('Daftar Hadir Guru dan Tenaga Kependidikan')
            ->assertSee('Ani Hadir')
            ->assertSee('data-src="'.route('board').'"', false);

        // Yang sudah login langsung ke aplikasinya.
        $guru = User::factory()->create();
        $this->actingAs($guru)->get('/')->assertRedirect('/presensi');
        $this->actingAs(User::factory()->pimpinan()->create())->get('/')->assertRedirect('/dashboard');
        $this->get('/kehadiran')->assertOk()->assertSee('Buka aplikasi');

        // Halaman publik dimatikan: halaman utama kembali ke login.
        auth()->logout();
        $this->settings->update(['public_board' => false]);
        $this->get('/')->assertRedirect('/login');
    }

    public function test_new_day_starts_empty_and_shows_when_presence_opens(): void
    {
        $this->staff(); // presensi & izin tanggal 11 November

        // Lewat tengah malam: tanggal baru, catatan kemarin tidak terbawa.
        $this->travelTo(now()->setDate(2026, 11, 12)->setTime(0, 5));
        $this->get('/kehadiran')->assertOk()
            ->assertSee('data-date="2026-11-12"', false)
            ->assertSee('Kamis, 12 November 2026')
            ->assertSee('<strong>Selamat malam!</strong> Presensi hari ini dibuka pukul 05.00.', false)
            ->assertSeeInOrder(['Ani Hadir', 'belum datang', 'Budi Telat', 'belum datang'])
            ->assertSee('Gita Dinas') // dinas luar masih berlangsung sampai 13 November
            ->assertSee('Dinas luar')
            ->assertDontSee('06.45')
            ->assertDontSee('Terlambat');

        // Setelah presensi dibuka, kalimat kembali menghitung yang hadir.
        $this->travelTo(now()->setTime(6, 0));
        $this->get('/kehadiran')->assertOk()
            ->assertSee('<span class="hitung hitung--hadir">0 dari 6</span>', false);
    }

    public function test_https_and_visitor_ip_are_read_from_the_hosting_proxy(): void
    {
        $headers = ['X-Forwarded-Proto' => 'https', 'X-Forwarded-Port' => '443', 'X-Forwarded-For' => '203.0.113.9'];

        $this->get('/kehadiran', $headers)->assertOk()
            ->assertSee('href="https://localhost/css/board.css', false);

        // Batas permintaan dihitung per pengunjung, bukan per proxy.
        $this->assertSame('203.0.113.9', request()->ip());
    }

    public function test_long_lists_get_compact_rows_and_auto_scroll_controls(): void
    {
        User::factory()->count(20)->create();
        $this->get('/kehadiran')->assertOk()->assertDontSee('buku--padat', false);

        User::factory()->count(5)->create();
        $this->get('/kehadiran')->assertOk()
            ->assertSee('buku--padat', false)
            ->assertSee('data-scroll-track', false)
            ->assertSee('data-scroll-note', false);
    }

    public function test_times_can_be_hidden_and_page_turned_off(): void
    {
        $this->staff();
        $this->settings->update(['public_board_times' => false]);

        $this->get('/kehadiran')->assertOk()
            ->assertSee('Ani Hadir')
            ->assertSee('Terlambat')
            ->assertDontSee('06.45')
            ->assertDontSee('08.55')
            ->assertDontSee('Datang')
            ->assertDontSee('>Pulang</th>', false);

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
            ->assertSee('cap--libur', false)
            ->assertDontSee('Ani Hadir');

        $this->travelTo(now()->setDate(2026, 11, 16)->setTime(9, 0));
        Holiday::create(['date' => '2026-11-16', 'name' => 'Libur Semester', 'type' => Holiday::TYPE_SCHOOL, 'is_school_day' => false]);
        $this->get('/kehadiran')->assertOk()->assertSee('Hari ini libur: Libur Semester.');
    }

    public function test_empty_school_and_signed_in_user(): void
    {
        $this->get('/kehadiran')->assertOk()->assertSee('Daftar hadir tampil setelah admin sekolah menambahkan akun guru & staf.', false);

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
