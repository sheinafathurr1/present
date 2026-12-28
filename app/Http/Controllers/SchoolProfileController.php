<?php

namespace App\Http\Controllers;

use App\Support\SchoolSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Profil & logo sekolah serta pengaturan halaman publik daftar hadir (admin).
 */
class SchoolProfileController extends Controller
{
    private const LOGO_FOLDER = 'profil-sekolah';

    /** Sisi terpanjang logo setelah diperkecil (piksel). */
    private const LOGO_MAX_SIZE = 512;

    public function edit(SchoolSettings $settings): View
    {
        return view('school.edit', ['settings' => $settings]);
    }

    public function update(Request $request, SchoolSettings $settings): RedirectResponse
    {
        // Situs web boleh diketik tanpa https://.
        $website = trim((string) $request->input('school_website'));
        if ($website !== '' && ! preg_match('#^https?://#i', $website)) {
            $request->merge(['school_website' => 'https://'.$website]);
        }

        $data = $request->validate([
            'school_name' => ['required', 'string', 'max:150'],
            'school_tagline' => ['nullable', 'string', 'max:200'],
            'school_npsn' => ['nullable', 'digits:8'],
            'principal_name' => ['nullable', 'string', 'max:150'],
            'school_address' => ['nullable', 'string', 'max:300'],
            'school_phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+()\s.-]+$/'],
            'school_email' => ['nullable', 'email', 'max:150'],
            'school_website' => ['nullable', 'url:http,https', 'max:200'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048', 'dimensions:min_width=32,min_height=32,max_width=3000,max_height=3000'],
            'public_board' => ['nullable', 'boolean'],
            'public_board_times' => ['nullable', 'boolean'],
        ], [
            'school_npsn.digits' => 'NPSN terdiri dari 8 angka.',
            'school_phone.regex' => 'Nomor telepon hanya berisi angka, spasi, +, -, atau tanda kurung.',
            'school_website.url' => 'Alamat situs web tidak valid, mis. sdncontoh01.sch.id.',
            'logo.image' => 'Logo harus berupa gambar PNG, JPG, atau WebP.',
            'logo.mimes' => 'Logo harus berupa gambar PNG, JPG, atau WebP.',
            'logo.max' => 'Logo paling besar 2 MB.',
            // Batas atas menjaga memori server saat gambar diperkecil (3000×3000 ≈ 36 MB di memori).
            'logo.dimensions' => 'Ukuran gambar logo antara 32×32 dan 3000×3000 piksel.',
            'logo.uploaded' => 'Logo gagal diunggah. Coba gambar yang lebih kecil.',
        ], [
            'school_name' => 'nama sekolah',
            'school_tagline' => 'slogan',
            'principal_name' => 'nama kepala sekolah',
            'school_address' => 'alamat',
            'school_email' => 'email',
        ]);

        $values = ['school_name' => trim($data['school_name'])];
        foreach (SchoolSettings::PROFILE_FIELDS as $key) {
            $value = isset($data[$key]) ? preg_replace('/[ \t]+/', ' ', trim($data[$key])) : null;
            $values[$key] = $value === '' ? null : $value;
        }
        $values['public_board'] = $request->boolean('public_board');
        $values['public_board_times'] = $request->boolean('public_board_times');

        $oldLogo = $settings->profile('school_logo');
        if ($request->hasFile('logo')) {
            $values['school_logo'] = $this->storeLogo($request->file('logo'));
        }

        $settings->update($values);

        if (isset($values['school_logo'])) {
            if ($oldLogo) {
                Storage::disk('local')->delete($oldLogo);
            }
            Storage::disk('local')->deleteDirectory('pwa'); // ikon aplikasi dari logo lama
        }

        return redirect()->route('school.edit')->with('success', 'Profil sekolah disimpan.');
    }

    public function destroyLogo(SchoolSettings $settings): RedirectResponse
    {
        if ($path = $settings->profile('school_logo')) {
            Storage::disk('local')->delete($path);
        }
        $settings->update(['school_logo' => null]);
        Storage::disk('local')->deleteDirectory('pwa'); // ikon aplikasi dari logo lama

        return redirect()->route('school.edit')->with('success', 'Logo dihapus. Aplikasi kembali memakai lambang bawaan.');
    }

    /**
     * Simpan logo. Bila GD tersedia, gambar diperkecil & disimpan ulang sebagai PNG
     * (lebih ringan dibuka di HP dan membuang data lain yang ikut di dalam file).
     */
    private function storeLogo(UploadedFile $file): string
    {
        $name = self::LOGO_FOLDER.'/logo-'.Str::lower(Str::random(16));

        if ($png = self::resizeToPng((string) $file->getRealPath())) {
            Storage::disk('local')->put($name.'.png', $png);

            return $name.'.png';
        }

        return (string) $file->storeAs(self::LOGO_FOLDER, basename($name).'.'.$file->extension(), 'local');
    }

    private static function resizeToPng(string $path): ?string
    {
        if (! extension_loaded('gd') || ! ($info = @getimagesize($path))) {
            return null;
        }

        $source = match ($info[2]) {
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            default => false,
        };
        if (! $source) {
            return null;
        }

        [$width, $height] = [imagesx($source), imagesy($source)];
        $scale = min(1, self::LOGO_MAX_SIZE / max($width, $height));
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));

        $target = imagecreatetruecolor($newWidth, $newHeight);
        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagefill($target, 0, 0, imagecolorallocatealpha($target, 0, 0, 0, 127));
        imagecopyresampled($target, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        ob_start();
        $ok = imagepng($target, null, 9);
        $png = (string) ob_get_clean();

        return $ok && $png !== '' ? $png : null;
    }
}
