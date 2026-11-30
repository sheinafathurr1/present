<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\SchoolSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SchoolProfileTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->admin = User::factory()->admin()->create();
    }

    private function settings(): SchoolSettings
    {
        return app(SchoolSettings::class);
    }

    /** @return array<string, mixed> */
    private function payload(array $overrides = []): array
    {
        return [
            'school_name' => 'SD Negeri Contoh 01',
            'school_tagline' => 'Ramah anak dan berprestasi',
            'school_npsn' => '20100001',
            'principal_name' => 'Drs. Bambang Supriyadi, M.Pd.',
            'school_address' => 'Jl. Pendidikan No. 1, Jakarta',
            'school_phone' => '(021) 555-0101',
            'school_email' => 'sdncontoh01@example.com',
            'school_website' => 'sdncontoh01.sch.id',
            'public_board' => '1',
            'public_board_times' => '1',
            ...$overrides,
        ];
    }

    public function test_admin_updates_profile(): void
    {
        $this->actingAs($this->admin)->get('/profil-sekolah')
            ->assertOk()
            ->assertSee('Profil sekolah')
            ->assertSee('Tampilkan halaman publik')
            ->assertSee(route('board'));

        $this->put('/profil-sekolah', $this->payload(['public_board_times' => '0']))
            ->assertRedirect('/profil-sekolah')
            ->assertSessionHas('success');

        $settings = $this->settings();
        $this->assertSame('SD Negeri Contoh 01', $settings->schoolName());
        $this->assertSame('Drs. Bambang Supriyadi, M.Pd.', $settings->profile('principal_name'));
        $this->assertSame('https://sdncontoh01.sch.id', $settings->profile('school_website'), 'https:// ditambahkan otomatis');
        $this->assertTrue($settings->publicBoardEnabled());
        $this->assertFalse($settings->publicBoardShowsTimes());

        $this->get('/kehadiran')->assertOk()
            ->assertSee('href="https://sdncontoh01.sch.id"', false)
            ->assertSee('>sdncontoh01.sch.id</a>', false)
            ->assertSee('mailto:sdncontoh01@example.com', false);

        // Isian yang dikosongkan dihapus; mematikan halaman publik.
        $this->put('/profil-sekolah', $this->payload(['school_tagline' => '', 'school_website' => '', 'public_board' => '0']))->assertRedirect();
        $settings = $this->settings();
        $this->assertNull($settings->profile('school_tagline'));
        $this->assertNull($settings->profile('school_website'));
        $this->assertFalse($settings->publicBoardEnabled());
        $this->get('/kehadiran')->assertNotFound();
    }

    public function test_validation(): void
    {
        $this->actingAs($this->admin);

        $this->put('/profil-sekolah', $this->payload(['school_name' => '']))->assertSessionHasErrors('school_name');
        $this->put('/profil-sekolah', $this->payload(['school_npsn' => '12345']))->assertSessionHasErrors(['school_npsn' => 'NPSN terdiri dari 8 angka.']);
        $this->put('/profil-sekolah', $this->payload(['school_email' => 'bukan-email']))->assertSessionHasErrors('school_email');
        $this->put('/profil-sekolah', $this->payload(['school_phone' => 'telepon kantor']))->assertSessionHasErrors('school_phone');
        $this->put('/profil-sekolah', $this->payload(['school_website' => 'javascript:alert(1)']))->assertSessionHasErrors('school_website');
    }

    public function test_logo_is_resized_served_replaced_and_removed(): void
    {
        $this->actingAs($this->admin);

        $this->put('/profil-sekolah', $this->payload(['logo' => UploadedFile::fake()->image('logo.jpg', 1200, 800)]))
            ->assertRedirect('/profil-sekolah')
            ->assertSessionHasNoErrors();

        $first = $this->settings()->profile('school_logo');
        $this->assertStringEndsWith('.png', $first);
        Storage::disk('local')->assertExists($first);
        [$width, $height] = getimagesizefromstring(Storage::disk('local')->get($first));
        $this->assertSame([512, 341], [$width, $height], 'Diperkecil, perbandingan tetap');

        $url = $this->settings()->logoUrl();
        $response = $this->get($url)->assertOk();
        $this->assertSame('image/png', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('immutable', (string) $response->headers->get('Cache-Control'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));

        // Dipakai di aplikasi, halaman login, dan halaman publik.
        $this->get('/dashboard')->assertSee('class="brand-mark brand-mark--logo"', false)->assertSee($url, false);
        $this->get('/kehadiran')->assertSee('alt="Logo SD Negeri Contoh 01"', false);
        auth()->logout();
        $this->get('/login')->assertSee($url, false);
        $this->get('/logo-sekolah')->assertOk(); // tanpa login
        $this->actingAs($this->admin);

        // Ganti logo: file lama dihapus.
        $this->put('/profil-sekolah', $this->payload(['logo' => UploadedFile::fake()->image('baru.png', 300, 300)]))->assertRedirect();
        $second = $this->settings()->profile('school_logo');
        $this->assertNotSame($first, $second);
        Storage::disk('local')->assertMissing($first);
        Storage::disk('local')->assertExists($second);

        // Simpan profil tanpa memilih logo: logo tetap.
        $this->put('/profil-sekolah', $this->payload())->assertRedirect();
        $this->assertSame($second, $this->settings()->profile('school_logo'));

        $this->delete('/profil-sekolah/logo')->assertRedirect('/profil-sekolah')->assertSessionHas('success');
        Storage::disk('local')->assertMissing($second);
        $this->assertNull($this->settings()->logoUrl());
        $this->get('/logo-sekolah')->assertNotFound();
        $this->get('/dashboard')->assertDontSee('brand-mark--logo');
    }

    public function test_only_real_images_are_accepted_as_logo(): void
    {
        $this->actingAs($this->admin);

        $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"></svg>');
        $this->put('/profil-sekolah', $this->payload(['logo' => $svg]))->assertSessionHasErrors('logo');

        $fakePng = UploadedFile::fake()->createWithContent('logo.png', '<?php echo "bukan gambar";');
        $this->put('/profil-sekolah', $this->payload(['logo' => $fakePng]))->assertSessionHasErrors('logo');

        $pdf = UploadedFile::fake()->create('logo.pdf', 100, 'application/pdf');
        $this->put('/profil-sekolah', $this->payload(['logo' => $pdf]))->assertSessionHasErrors('logo');

        $this->put('/profil-sekolah', $this->payload(['logo' => UploadedFile::fake()->image('besar.png', 800, 800)->size(3000)]))
            ->assertSessionHasErrors(['logo' => 'Logo paling besar 2 MB.']);

        $this->put('/profil-sekolah', $this->payload(['logo' => UploadedFile::fake()->image('raksasa.png', 4000, 4000)]))
            ->assertSessionHasErrors(['logo' => 'Ukuran gambar logo antara 32×32 dan 3000×3000 piksel.']);

        $this->assertNull($this->settings()->profile('school_logo'));
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_only_admin_can_change_the_profile(): void
    {
        foreach ([User::factory()->pimpinan()->create(), User::factory()->create()] as $user) {
            $this->actingAs($user)->get('/profil-sekolah')->assertForbidden();
            $this->put('/profil-sekolah', $this->payload())->assertForbidden();
            $this->delete('/profil-sekolah/logo')->assertForbidden();
        }

        auth()->logout();
        $this->get('/profil-sekolah')->assertRedirect('/login');
    }

    public function test_settings_page_points_to_profile(): void
    {
        $this->actingAs($this->admin)->get('/pengaturan')
            ->assertOk()
            ->assertDontSee('name="school_name"', false)
            ->assertSee(route('school.edit'));
    }
}
