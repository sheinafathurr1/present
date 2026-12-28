<?php

namespace App\Http\Controllers;

use App\Support\SchoolSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Aplikasi web yang bisa dipasang di HP (PWA): manifest, service worker, halaman
 * tanpa koneksi, dan ikon dari logo sekolah.
 *
 * Service worker hanya menyimpan file tampilan (CSS, JS, huruf, ikon) dan halaman
 * "tanpa koneksi". Halaman berisi data (presensi, riwayat, izin) tidak pernah disimpan
 * di HP, supaya status presensi selalu terbaru dan aman di HP yang dipakai bersama.
 */
class PwaController extends Controller
{
    /** Ukuran ikon per jenis: any (umum), maskable (Android memotong sendiri), apple (iPhone). */
    public const ICONS = ['any' => [192, 512], 'maskable' => [512], 'apple' => [180]];

    /**
     * Bagian ikon yang diisi logo, untuk logo bulat dan logo kotak. Android (maskable) memotong
     * ikon menjadi bentuk sendiri dan hanya lingkaran 80% di tengah yang pasti terlihat: logo bulat
     * boleh hampir sebesar itu, logo kotak harus lebih kecil agar sudutnya tidak terpotong.
     */
    private const LOGO_SCALE = [
        'any' => ['round' => 0.96, 'square' => 0.9],
        'maskable' => ['round' => 0.78, 'square' => 0.56],
        'apple' => ['round' => 0.86, 'square' => 0.8],
    ];

    /** Naikkan bila cara menggambar ikon berubah: ikon lama di server & HP otomatis diganti. */
    private const RENDER_VERSION = 2;

    /** Alamat awal aplikasi: yang sudah login ke berandanya, yang belum ke halaman masuk. */
    public function start(): RedirectResponse
    {
        $user = auth()->user();

        return $user ? redirect($user->homeRoute()) : redirect()->route('login');
    }

    public function manifest(SchoolSettings $settings): JsonResponse
    {
        $name = $settings->schoolName();
        $icon = fn (string $purpose, int $size) => [
            'src' => self::iconUrl($settings, $purpose, $size),
            'sizes' => "{$size}x{$size}",
            'type' => 'image/png',
            'purpose' => $purpose,
        ];

        $manifest = [
            'id' => '/aplikasi',
            'name' => 'Presensi · '.$name,
            'short_name' => 'Presensi',
            'description' => "Presensi guru & staf {$name} dari HP dengan lokasi GPS.",
            'lang' => 'id',
            'dir' => 'ltr',
            'start_url' => route('pwa.start', ['sumber' => 'pwa'], false),
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => '#f5f6f8',
            'theme_color' => '#ffffff',
            'categories' => ['education', 'productivity'],
            'icons' => [$icon('any', 192), $icon('any', 512), $icon('maskable', 512)],
            'shortcuts' => array_map(fn (array $item) => [
                'name' => $item[0],
                'short_name' => $item[1],
                'url' => route($item[2], [], false),
                'icons' => [['src' => self::iconUrl($settings, 'any', 192), 'sizes' => '192x192', 'type' => 'image/png']],
            ], [
                ['Presensi masuk & pulang', 'Presensi', 'presence.show'],
                ['Ajukan izin, sakit, atau cuti', 'Ajukan izin', 'leaves.create'],
                ['Riwayat presensi saya', 'Riwayat', 'history.index'],
                ['Daftar hadir hari ini', 'Daftar hadir', 'board'],
            ]),
        ];

        return response()->json($manifest, 200, [
            'Content-Type' => 'application/manifest+json',
            'Cache-Control' => 'no-cache',
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function serviceWorker(SchoolSettings $settings): Response
    {
        $assets = array_values(array_filter([
            self::asset('css/app.css'),
            self::asset('css/board.css'),
            self::asset('js/app.js'),
            self::asset('js/board.js'),
            self::asset('fonts/plus-jakarta-sans-latin-wght-normal.woff2', withVersion: false),
            self::asset('fonts/newsreader-latin-wght-normal.woff2', withVersion: false),
            self::iconUrl($settings, 'any', 192),
            $settings->logoUrl() ? parse_url($settings->logoUrl(), PHP_URL_PATH).'?'.parse_url($settings->logoUrl(), PHP_URL_QUERY) : null,
        ]));
        $offline = route('pwa.offline', [], false);
        // Nama cache berganti setiap kali file tampilan berubah: versi lama dibersihkan otomatis.
        $version = substr(sha1(implode('|', $assets).'|'.$settings->schoolName()), 0, 12);

        $script = view('pwa.service-worker', [
            'cacheName' => 'presensi-'.$version,
            'precache' => [$offline, ...$assets],
            'offline' => $offline,
        ])->render();

        return response($script, 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Cache-Control' => 'no-cache',
            'Service-Worker-Allowed' => '/',
        ]);
    }

    public function offline(): View
    {
        return view('pwa.offline');
    }

    /** Ikon aplikasi dari logo sekolah (latar putih), atau ikon bawaan bila belum ada logo. */
    public function icon(SchoolSettings $settings, string $purpose, int $size): BinaryFileResponse
    {
        abort_unless(in_array($size, self::ICONS[$purpose] ?? [], true), 404);

        $headers = ['Cache-Control' => 'public, max-age=31536000, immutable', 'X-Content-Type-Options' => 'nosniff'];
        $logo = $settings->logoPath();

        if ($logo !== null && extension_loaded('gd')) {
            $cached = 'pwa/'.pathinfo($logo, PATHINFO_FILENAME).'-r'.self::RENDER_VERSION."-{$purpose}-{$size}.png";
            $disk = Storage::disk('local');
            if (! $disk->exists($cached) && ($png = self::renderLogoIcon($disk->path($logo), $size, $purpose))) {
                $disk->put($cached, $png);
            }
            if ($disk->exists($cached)) {
                return response()->file($disk->path($cached), $headers + ['Content-Type' => 'image/png']);
            }
        }

        return response()->file(public_path("icons/icon-{$purpose}-{$size}.png"), $headers + ['Content-Type' => 'image/png']);
    }

    /** Alamat ikon; ikut berganti bila logo diganti (aman di-cache lama oleh HP). */
    public static function iconUrl(SchoolSettings $settings, string $purpose, int $size): string
    {
        $logo = $settings->logoPath();

        return route('pwa.icon', [
            'purpose' => $purpose,
            'size' => $size,
            'v' => $logo !== null ? substr(sha1(pathinfo($logo, PATHINFO_FILENAME).'|r'.self::RENDER_VERSION), 0, 10) : 'bawaan',
        ], false);
    }

    private static function asset(string $path, bool $withVersion = true): ?string
    {
        $file = public_path($path);
        if (! is_file($file)) {
            return null;
        }

        return '/'.$path.($withVersion ? '?v='.filemtime($file) : '');
    }

    /**
     * Ikon dari logo: pinggiran kosong dipotong, lalu logo diletakkan di tengah. Ikon umum (any)
     * berlatar transparan agar logo bulat tetap bulat; maskable & iPhone berlatar putih (wajib penuh).
     */
    private static function renderLogoIcon(string $path, int $size, string $purpose): ?string
    {
        $source = self::loadImage($path);
        if (! $source) {
            return null;
        }

        [$x, $y, $width, $height, $round] = self::contentBox($source);
        $box = (int) round($size * self::LOGO_SCALE[$purpose][$round ? 'round' : 'square']);
        $ratio = min($box / $width, $box / $height);
        $newWidth = max(1, (int) round($width * $ratio));
        $newHeight = max(1, (int) round($height * $ratio));

        $canvas = imagecreatetruecolor($size, $size);
        imagealphablending($canvas, false);
        imagefill($canvas, 0, 0, $purpose === 'any'
            ? imagecolorallocatealpha($canvas, 255, 255, 255, 127)
            : imagecolorallocate($canvas, 255, 255, 255));
        imagesavealpha($canvas, true);
        imagealphablending($canvas, true);
        imagecopyresampled($canvas, $source, intdiv($size - $newWidth, 2), intdiv($size - $newHeight, 2), $x, $y, $newWidth, $newHeight, $width, $height);

        ob_start();
        $ok = imagepng($canvas, null, 9);
        $png = (string) ob_get_clean();

        return $ok && $png !== '' ? $png : null;
    }

    private static function loadImage(string $path): ?\GdImage
    {
        $info = @getimagesize($path);
        $image = match ($info[2] ?? null) {
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            default => false,
        };

        return $image ?: null;
    }

    /**
     * Kotak isi logo tanpa pinggiran transparan/putih, dan apakah logonya bulat (sudut-sudut
     * kotak isinya kosong). Dihitung pada salinan kecil agar cepat untuk logo berukuran besar.
     *
     * @return array{0: int, 1: int, 2: int, 3: int, 4: bool}
     */
    private static function contentBox(\GdImage $image): array
    {
        [$width, $height] = [imagesx($image), imagesy($image)];
        $scale = min(1, 256 / max($width, $height));
        [$thumbWidth, $thumbHeight] = [max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale))];

        $thumb = imagecreatetruecolor($thumbWidth, $thumbHeight);
        imagealphablending($thumb, false);
        imagefill($thumb, 0, 0, imagecolorallocatealpha($thumb, 255, 255, 255, 127));
        imagecopyresampled($thumb, $image, 0, 0, 0, 0, $thumbWidth, $thumbHeight, $width, $height);

        $filled = function (int $px, int $py) use ($thumb): bool {
            $rgb = imagecolorat($thumb, $px, $py);
            $transparent = (($rgb >> 24) & 0x7F) > 100;
            $white = (($rgb >> 16) & 0xFF) > 240 && (($rgb >> 8) & 0xFF) > 240 && ($rgb & 0xFF) > 240;

            return ! $transparent && ! $white;
        };

        [$minX, $minY, $maxX, $maxY] = [$thumbWidth, $thumbHeight, -1, -1];
        for ($py = 0; $py < $thumbHeight; $py++) {
            for ($px = 0; $px < $thumbWidth; $px++) {
                if ($filled($px, $py)) {
                    [$minX, $maxX] = [min($minX, $px), max($maxX, $px)];
                    [$minY, $maxY] = [min($minY, $py), max($maxY, $py)];
                }
            }
        }

        if ($maxX < 0) {
            return [0, 0, $width, $height, false]; // logo putih/kosong: pakai apa adanya
        }

        $insetX = max(1, (int) round(($maxX - $minX) * 0.04));
        $insetY = max(1, (int) round(($maxY - $minY) * 0.04));
        $round = ! $filled($minX + $insetX, $minY + $insetY) && ! $filled($maxX - $insetX, $minY + $insetY)
            && ! $filled($minX + $insetX, $maxY - $insetY) && ! $filled($maxX - $insetX, $maxY - $insetY);

        $x = max(0, (int) floor($minX / $scale));
        $y = max(0, (int) floor($minY / $scale));

        return [
            $x,
            $y,
            min($width, (int) ceil(($maxX + 1) / $scale)) - $x,
            min($height, (int) ceil(($maxY + 1) / $scale)) - $y,
            $round,
        ];
    }
}
