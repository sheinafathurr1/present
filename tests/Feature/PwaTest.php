<?php

namespace Tests\Feature;

use App\Http\Controllers\PwaController;
use App\Models\User;
use App\Support\SchoolSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PwaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->setUpSchool(['school_name' => 'SD Indriyasana']);
    }

    public function test_manifest_describes_an_installable_app(): void
    {
        $response = $this->get('/manifest.webmanifest')->assertOk();
        $this->assertStringStartsWith('application/manifest+json', (string) $response->headers->get('Content-Type'));

        $manifest = $response->json();
        $this->assertSame('Presensi · SD Indriyasana', $manifest['name']);
        $this->assertSame('Presensi', $manifest['short_name']);
        $this->assertSame('/aplikasi?sumber=pwa', $manifest['start_url']);
        $this->assertSame('/', $manifest['scope']);
        $this->assertSame('standalone', $manifest['display']);
        $this->assertSame(['192x192', '512x512', '512x512'], array_column($manifest['icons'], 'sizes'));
        $this->assertSame(['any', 'any', 'maskable'], array_column($manifest['icons'], 'purpose'));
        $this->assertSame(['/presensi', '/izin/ajukan', '/riwayat', '/kehadiran'], array_column($manifest['shortcuts'], 'url'));
    }

    public function test_pages_link_the_manifest_and_ios_icon(): void
    {
        foreach (['/login', '/kehadiran'] as $page) {
            $this->get($page)->assertOk()
                ->assertSee('<link rel="manifest" href="'.route('pwa.manifest').'">', false)
                ->assertSee('rel="apple-touch-icon"', false)
                ->assertSee('<meta name="presensi-sw" content="/sw.js">', false);
        }
    }

    public function test_app_start_goes_to_the_right_page(): void
    {
        $this->get('/aplikasi?sumber=pwa')->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->get('/aplikasi')->assertRedirect('/presensi');
        $this->actingAs(User::factory()->pimpinan()->create())->get('/aplikasi')->assertRedirect('/dashboard');
    }

    public function test_service_worker_precaches_assets_but_never_pages(): void
    {
        $response = $this->get('/sw.js')->assertOk();
        $this->assertStringStartsWith('application/javascript', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('no-cache', (string) $response->headers->get('Cache-Control'));

        $script = $response->getContent();
        $this->assertMatchesRegularExpression('/const CACHE = "presensi-[0-9a-f]{12}";/', $script);
        $this->assertStringContainsString('\/offline', $script);
        $this->assertStringContainsString('\/css\/app.css?v=', $script);
        $this->assertStringContainsString("request.mode === 'navigate'", $script);
        $this->assertStringNotContainsString('presensi\/masuk', $script);

        $this->get('/offline')->assertOk()->assertSee('Tidak ada koneksi internet')->assertSee('SD Indriyasana');
    }

    public function test_icons_use_the_school_logo_when_uploaded(): void
    {
        foreach ([['any', 192], ['any', 512], ['maskable', 512], ['apple', 180]] as [$purpose, $size]) {
            $response = $this->get("/pwa/ikon-{$purpose}-{$size}.png")->assertOk();
            $this->assertSame('image/png', $response->headers->get('Content-Type'));
            [$width, $height] = getimagesize($response->getFile()->getPathname());
            $this->assertSame([$size, $size], [$width, $height]);
        }
        $this->get('/pwa/ikon-any-64.png')->assertNotFound();
        $this->get('/pwa/ikon-lain-192.png')->assertNotFound();
        $default = file_get_contents(public_path('icons/icon-any-192.png'));

        // Logo diunggah: ikon dibuat dari logo (latar putih), alamatnya ikut berganti.
        $this->actingAs(User::factory()->admin()->create())->put('/profil-sekolah', [
            'school_name' => 'SD Indriyasana',
            'public_board' => '1',
            'public_board_times' => '1',
            'logo' => UploadedFile::fake()->image('logo.png', 400, 400),
        ])->assertSessionHasNoErrors();

        $manifest = $this->get('/manifest.webmanifest')->json();
        $this->assertStringNotContainsString('v=bawaan', $manifest['icons'][0]['src']);

        $response = $this->get($manifest['icons'][0]['src'])->assertOk();
        $png = file_get_contents($response->getFile()->getPathname());
        $this->assertNotSame($default, $png);
        $this->assertSame([192, 192], array_slice(getimagesizefromstring($png), 0, 2));
        $this->assertNotEmpty(Storage::disk('local')->files('pwa'));

        // Logo dihapus: ikon tersimpan dibuang dan kembali ke ikon bawaan.
        $this->delete('/profil-sekolah/logo')->assertRedirect();
        $this->assertSame([], Storage::disk('local')->files('pwa'));
        $this->assertStringContainsString('v=bawaan', $this->get('/manifest.webmanifest')->json('icons.0.src'));
        $this->assertNull(app(SchoolSettings::class)->logoUrl());
    }

    public function test_round_logo_is_trimmed_and_enlarged(): void
    {
        // Logo bulat biru berdiameter 240 di kanvas transparan 300×300 (pinggiran kosong 30).
        $logo = imagecreatetruecolor(300, 300);
        imagealphablending($logo, false);
        imagesavealpha($logo, true);
        imagefill($logo, 0, 0, imagecolorallocatealpha($logo, 0, 0, 0, 127));
        imagefilledellipse($logo, 150, 150, 240, 240, imagecolorallocate($logo, 12, 20, 140));
        $file = tempnam(sys_get_temp_dir(), 'logo').'.png';
        imagepng($logo, $file);

        $this->actingAs(User::factory()->admin()->create())->put('/profil-sekolah', [
            'school_name' => 'SD Indriyasana',
            'public_board' => '1',
            'public_board_times' => '1',
            'logo' => new UploadedFile($file, 'logo.png', 'image/png', null, true),
        ])->assertSessionHasNoErrors();

        $pixel = function (string $purpose, int $size, int $x, int $y): array {
            $response = $this->get(PwaController::iconUrl(app(SchoolSettings::class), $purpose, $size))->assertOk();
            $image = imagecreatefrompng($response->getFile()->getPathname());
            $rgb = imagecolorat($image, $x, $y);

            return ['blue' => $rgb & 0xFF, 'white' => ($rgb & 0xFFFFFF) === 0xFFFFFF, 'transparent' => (($rgb >> 24) & 0x7F) === 127];
        };

        // Android (maskable): logo bulat mengisi ±78% ikon, tepinya tetap dalam zona aman, latar putih.
        $this->assertSame(140, $pixel('maskable', 512, 256, 256)['blue']);
        $this->assertSame(140, $pixel('maskable', 512, 445, 256)['blue'], 'Logo bulat diperbesar setelah pinggiran kosong dipotong');
        $this->assertTrue($pixel('maskable', 512, 470, 256)['white']);
        $this->assertTrue($pixel('maskable', 512, 4, 4)['white']);

        // Ikon umum: sudut transparan agar tetap bulat. iPhone: latar putih penuh.
        $this->assertTrue($pixel('any', 192, 2, 2)['transparent']);
        $this->assertSame(140, $pixel('any', 192, 96, 6)['blue']);
        $this->assertTrue($pixel('apple', 180, 2, 2)['white']);

        @unlink($file);
    }

    public function test_install_invitation_on_presence_and_account_pages(): void
    {
        $this->actingAs(User::factory()->create())->get('/presensi')->assertOk()
            ->assertSee('data-install-dismissible hidden', false)
            ->assertSee('Pasang aplikasi Presensi di HP');

        $this->get('/akun')->assertOk()
            ->assertSee('Pasang aplikasi Presensi di HP')
            ->assertSee('Tambah ke Layar Utama')
            ->assertDontSee('data-install-dismissible', false);
    }
}
