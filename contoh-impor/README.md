# File contoh untuk mencoba impor guru & staf

Semua nama, NIP, nomor HP, dan email di sini **fiktif**, dibuat untuk uji coba. Jangan
mengimpornya di server sekolah yang sudah dipakai. Cobalah di komputer sendiri, misalnya
setelah `php artisan migrate:fresh --seed`.

Cara memakai: login sebagai admin → **Guru & Staf → Impor Excel** → pilih file → periksa
pratinjaunya → **Simpan**. Belum ada yang tersimpan sebelum Anda menekan Simpan, jadi aman
untuk melihat-lihat pratinjau.

| File | Isi | Hasil yang diharapkan |
|---|---|---|
| `contoh-1-guru-staf.xlsx` | Template Excel dari aplikasi yang sudah diisi 19 guru & staf. | 19 akun baru. |
| `contoh-2-guru-staf.csv` | Isi yang sama dengan file 1, dalam bentuk template CSV. | 19 akun baru. |
| `contoh-3-dapodik.xlsx` | Meniru file daftar GTK dari Dapodik: ada judul di atas, banyak kolom yang tidak dipakai, nama tanpa gelar, jabatan dari kolom *Jenis PTK*. | 18 akun baru. |
| `contoh-4-perubahan-data.csv` | Perubahan untuk akun dari file 1: pindah kelas, diangkat PPPK (NIP diisi), ganti nomor HP, jam kerja khusus, mulai wajib presensi, dan 1 guru baru. | 5 diperbarui, 1 akun baru. |
| `contoh-5-ada-kesalahan.csv` | 12 baris; 10 di antaranya sengaja salah. Kolom *catatan* menjelaskan kesalahan tiap baris. | Ditolak: muncul daftar kesalahan per baris, tidak ada yang disimpan. |

Urutan yang disarankan:

1. Impor **file 1** (atau file 2, isinya sama). Setelah disimpan, coba **Cetak kartu akun**:
   username & kata sandi yang dibuat otomatis hanya ditampilkan sekali.
2. Impor **file 4** untuk melihat cara memperbarui data: akun dicocokkan lewat username, NIP,
   atau nama, dan sel yang kosong tidak menghapus data lama.
3. Impor **file 5** untuk melihat pemeriksaan kesalahan.
4. **File 3** dipakai sebagai *pengganti* file 1 (database masih kosong), bukan setelahnya.
   Nama di Dapodik ditulis tanpa gelar, jadi guru honorer yang tidak punya NIP tidak akan
   cocok dengan akun dari file 1 dan akan dibuat akun baru.

Yang bisa dilihat di file 1/2:

- Hanya `nama` yang wajib. Username & kata sandi kosong dibuat otomatis; ada juga contoh
  username yang diisi sendiri (`bu.endang`, `operator.fajar`) dan kata sandi yang diisi sendiri
  (`Perpus2026` untuk Kartika Dewi).
- `jenis` yang kosong ditebak dari jabatan ("Guru ..." = guru, lainnya = tendik).
- `peran`: Koordinator Kurikulum = pimpinan (bisa melihat rekap), Operator Sekolah = admin.
- Jam kerja khusus untuk satpam & petugas kebersihan; pelatih pramuka tidak wajib presensi.
- NIP 18 digit tetap utuh karena kolomnya berformat Teks. Nomor HP dengan tanda minus
  (`0812-7788-0505`) dirapikan otomatis.

Kalau ingin mengulang dari awal: `php artisan migrate:fresh --seed`.
