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

    /** Bagian ikon yang diisi logo (sisanya latar putih); maskable butuh zona aman lebih besar. */
    private const LOGO_SCALE = ['any' => 0.86, 'maskable' => 0.58, 'apple' => 0.8];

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
            $cached = 'pwa/'.pathinfo($logo, PATHINFO_FILENAME)."-{$purpose}-{$size}.png";
            $disk = Storage::disk('local');
            if (! $disk->exists($cached) && ($png = self::renderLogoIcon($disk->path($logo), $size, self::LOGO_SCALE[$purpose]))) {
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
            'v' => $logo !== null ? substr(sha1(pathinfo($logo, PATHINFO_FILENAME)), 0, 10) : 'bawaan',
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

    private static function renderLogoIcon(string $path, int $size, float $scale): ?string
    {
        $info = @getimagesize($path);
        $source = match ($info[2] ?? null) {
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            default => false,
        };
        if (! $source) {
            return null;
        }

        [$width, $height] = [imagesx($source), imagesy($source)];
        $box = (int) round($size * $scale);
        $ratio = min($box / $width, $box / $height);
        $newWidth = max(1, (int) round($width * $ratio));
        $newHeight = max(1, (int) round($height * $ratio));

        $canvas = imagecreatetruecolor($size, $size);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagealphablending($canvas, true);
        imagecopyresampled($canvas, $source, intdiv($size - $newWidth, 2), intdiv($size - $newHeight, 2), 0, 0, $newWidth, $newHeight, $width, $height);

        ob_start();
        $ok = imagepng($canvas, null, 9);
        $png = (string) ob_get_clean();

        return $ok && $png !== '' ? $png : null;
    }
}
