<?php

namespace Tests\Feature;

use App\Enums\EmployeeType;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * File contoh di folder contoh-impor/ harus tetap bisa dipakai untuk mencoba impor.
 */
class ImportSampleFilesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->actingAs(User::factory()->admin()->create(['username' => 'admin']));
    }

    private function upload(string $name): TestResponse
    {
        $copy = tempnam(sys_get_temp_dir(), 'contoh');
        copy(base_path('contoh-impor/'.$name), $copy);

        return $this->post('/pegawai/impor', ['file' => new UploadedFile($copy, $name, null, null, true)]);
    }

    private function confirm(): TestResponse
    {
        return $this->post('/pegawai/impor/simpan', ['token' => session('employee_import.token')]);
    }

    private function user(string $username): User
    {
        return User::where('username', $username)->sole();
    }

    /** @return array<string, array{string}> */
    public static function filledTemplates(): array
    {
        return ['Excel' => ['contoh-1-guru-staf.xlsx'], 'CSV' => ['contoh-2-guru-staf.csv']];
    }

    #[DataProvider('filledTemplates')]
    public function test_filled_template_creates_19_accounts(string $file): void
    {
        $this->upload($file)->assertOk()
            ->assertSeeInOrder(['Akun baru', '19', 'Diperbarui', '0', 'Perlu diperbaiki', '0'])
            ->assertSee('Simpan 19 akun');
        $this->confirm()->assertOk()->assertSee('bu.endang')->assertSee('Perpus2026');

        $this->assertSame(20, User::count());

        $endang = $this->user('bu.endang');
        $this->assertSame(UserRole::Pimpinan, $endang->role);
        $this->assertSame('196904121994032005', $endang->nip);
        $this->assertSame(UserRole::Admin, $this->user('operator.fajar')->role);

        // Jenis kosong ditebak dari jabatan.
        $this->assertSame(EmployeeType::Guru, $this->user('fitri.handayani')->employee_type);
        $darsono = $this->user('darsono');
        $this->assertSame(EmployeeType::Tendik, $darsono->employee_type);
        $this->assertSame(['06:30', '14:30'], [$darsono->work_start, $darsono->work_end]);

        $this->assertSame('081277880505', $this->user('dedi.kurniawan')->phone, 'Tanda minus dibuang');
        $this->assertFalse($this->user('bayu.saputra')->must_attend);
        $this->assertTrue(Hash::check('Perpus2026', $this->user('kartika.dewi')->password));
    }

    public function test_dapodik_sample_creates_18_accounts(): void
    {
        $this->upload('contoh-3-dapodik.xlsx')->assertOk()
            ->assertSeeInOrder(['Akun baru', '18'])
            ->assertSee('Simpan 18 akun');
        $this->confirm()->assertOk();

        $this->assertSame(19, User::count());

        $endang = $this->user('endang.sulistyowati');
        $this->assertSame('Guru Kelas', $endang->position, 'Jabatan diambil dari Jenis PTK');
        $this->assertSame(EmployeeType::Guru, $endang->employee_type);
        $this->assertSame('196904121994032005', $endang->nip);
        $this->assertSame('081322114455', $endang->phone, 'Kolom HP diutamakan daripada Telepon');
        $this->assertSame('0271712345', $this->user('putri.ayu')->phone, 'HP kosong: pakai Telepon');

        $this->assertSame(EmployeeType::Tendik, $this->user('siti.rohmah')->employee_type);
        $this->assertSame('Petugas Keamanan', $this->user('ujang.suryana')->position);
        $this->assertNull($this->user('rahmat.hidayat')->nip);
    }

    public function test_change_sample_updates_accounts_from_the_template(): void
    {
        $this->upload('contoh-1-guru-staf.xlsx');
        $this->confirm()->assertOk();

        $this->upload('contoh-4-perubahan-data.csv')->assertOk()
            ->assertSeeInOrder(['Akun baru', '1', 'Diperbarui', '5', 'Perlu diperbaiki', '0'])
            ->assertSee('Simpan 6 akun');
        $this->confirm()->assertOk()->assertSee('hana.safitri');

        $this->assertSame(21, User::count());

        $fitri = $this->user('fitri.handayani');
        $this->assertSame('Guru Kelas 2A', $fitri->position);
        $this->assertSame('085712340202', $fitri->phone, 'Sel kosong tidak menghapus data');
        $this->assertSame('199203112025211003', $this->user('rahmat.hidayat')->nip);
        $this->assertSame('081290001234', $this->user('dedi.kurniawan')->phone);
        $novita = $this->user('novita.rahayu');
        $this->assertSame(['07:00', '12:00'], [$novita->work_start, $novita->work_end]);
        $this->assertTrue($this->user('bayu.saputra')->must_attend);
        $this->assertSame('Guru Kelas 1A', $this->user('hana.safitri')->position);
    }

    public function test_error_sample_is_rejected_with_explanations(): void
    {
        $this->upload('contoh-5-ada-kesalahan.csv')->assertOk()
            ->assertSee('Ada 10 baris yang perlu diperbaiki')
            ->assertDontSee('Simpan 12 akun')
            ->assertSee('Nama kosong.')
            ->assertSee('NIP terbaca sebagai angka')
            ->assertSee('Username hanya boleh huruf kecil')
            ->assertSee('Kata sandi minimal 8 karakter.')
            ->assertSee('Peran &quot;kepsek&quot; tidak dikenal', false)
            ->assertSee('Wajib presensi &quot;kadang&quot; tidak dikenal', false)
            ->assertSee('Jam masuk harus berformat jam')
            ->assertSee('Jam pulang harus setelah jam masuk.')
            ->assertSee('Nomor HP hanya berisi angka.')
            ->assertSee('Username rina.w sudah dipakai di baris 12.');

        $this->confirm()->assertRedirect('/pegawai/impor');
        $this->assertSame(1, User::count());
    }
}
