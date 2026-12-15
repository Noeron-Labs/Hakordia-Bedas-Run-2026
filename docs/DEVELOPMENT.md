# Pengembangan dan pengujian

[Indeks dokumentasi](START_HERE.md) · [Langkah instalasi pertama](../README.md#mulai-cepat)

## Prasyarat lengkap

| Alat | Kebutuhan |
| --- | --- |
| PHP | 8.4 dengan `pdo_pgsql`, GD (FreeType dan WebP), `intl`, `mbstring`, `fileinfo`, `zip`, DOM, SimpleXML, XMLReader, dan XMLWriter. |
| Composer | 2.x. Gunakan `composer install` agar versi mengikuti lockfile; periksa ekstensi dengan `composer check-platform-reqs`. |
| Node.js | Seri 22, minimal 22.12.0, sesuai `.node-version` dan toolchain Vite. Pasang dependensi dengan `npm ci`. |
| Docker | Engine aktif dan Compose v2. PostgreSQL 17 dan Redis 7 dijalankan melalui `compose.dev.yaml`. |

Clone sudah berisi aset aplikasi dan dokumen publik. Untuk mengubah identitas visual, minta arsip master kepada pengelola sesuai [inventaris aset](ASSETS_AND_VERSIONS.md).

## Menjalankan ulang aplikasi

Jalankan dari root repositori:

```sh
docker compose -f compose.dev.yaml up -d --wait
php artisan serve --host=127.0.0.1 --port=8000
```

Database PostgreSQL lokal mendengarkan di `127.0.0.1:55432`, Redis di `127.0.0.1:56379`. `compose.dev.yaml` hanya menyiapkan kedua layanan tersebut; Laravel berjalan pada PHP host. Restart memakai `.env`, kunci, akun, dan volume yang sudah ada. Setelah menarik perubahan kode, pasang dependensi yang berubah, jalankan migrasi yang diperlukan, dan buat ulang bundle bila frontend berubah.

| Kebutuhan | Perintah atau pengaturan |
| --- | --- |
| Edit tampilan dengan Vite | Jalankan `npm run dev` pada terminal tersendiri sambil `artisan serve` aktif. |
| Jalankan pekerjaan latar | `php artisan queue:work redis --tries=3` |
| Jalankan tugas terjadwal | `php artisan schedule:work` |
| Uji pengisian tanpa widget Turnstile | Atur `TURNSTILE_LOCAL_BYPASS=true` di `.env` lokal. Mode bypass berlaku pada `local` atau `testing`. |
| Uji gerbang antrean Nginx | Jalankan `python3 tests/Support/nginx-protection.py` dengan Docker aktif. `artisan serve` tidak memuat aturan Nginx atau pool FPM antrean. |
| Uji unggahan surat wali | Pastikan `upload_max_filesize=5M` dan `post_max_size=12M`; formulir paket dapat mengirim dua lampiran. |

## Pengujian

### 1. Siapkan database dan konfigurasi uji

Siapkan PostgreSQL dan Redis lokal seperti di atas. Pada instalasi pertama, salin konfigurasi uji dan buat database:

```sh
cp .env.testing.example .env.testing
docker compose -f compose.dev.yaml exec -T postgres createdb -U hakordia hakordia_test
```

Isi `DB_PASSWORD` mengikuti PostgreSQL development dan buat `NIK_HMAC_KEY` acak khusus pengujian. Buat `APP_KEY` hanya untuk konfigurasi uji baru:

```sh
php artisan key:generate --env=testing
```

> [!IMPORTANT]
> Pastikan `.env.testing` mengarah ke **`hakordia_test`** dan Redis cache **DB 15**. Pengujian membuat ulang tabel dan membersihkan cache uji. Gunakan data sintetis dan hindari menjalankan dua suite backend pada database uji yang sama.

### 2. Jalankan pemeriksaan

```sh
npm run check
npm test
npm run build
python3 tests/Support/nginx-protection.py
php artisan test --compact
```

Build sebelum tes HTTP dan jangan jalankan Vite dev server atau build ulang saat suite HTTP berlangsung: manifest menentukan versi halaman Inertia. Tes concurrency memakai proses PHP dan koneksi PostgreSQL terpisah. `RealHttpTest` memakai port loopback `18080` untuk memeriksa CSRF dan unduhan PNG tiket. Untuk memeriksa advisori dependensi PHP, jalankan `composer audit`.

Workflow [GitHub Actions](https://github.com/Noeron-Labs/Hakordia-Bedas-Run-2026/actions/workflows/ci.yml) memakai database, Redis, dan kunci sementara. Workflow ini menjalankan pemeriksaan dan tidak melakukan deployment.

## Pemecahan masalah

| Gejala | Pemeriksaan pertama |
| --- | --- |
| PostgreSQL menolak koneksi pada `55432` | Jalankan `docker compose -f compose.dev.yaml ps`, lalu cek `DB_HOST`, `DB_PORT`, dan `DB_PASSWORD`. |
| Redis tidak bisa dihubungi | Periksa layanan `redis` dan `REDIS_PORT=56379` di `.env` lokal. |
| Vite manifest belum ditemukan | Jalankan `npm ci` lalu `npm run build`, atau nyalakan `npm run dev` untuk pengembangan. |
| PHP atau ekstensi tidak cocok | Periksa `php -v`, `php -m`, dan `composer check-platform-reqs` pada shell yang menjalankan aplikasi. |
| Respons HTTP 500 | Periksa log aplikasi di `storage/logs/` dan log layanan yang terkait. |

### Mengosongkan instalasi lokal

`php artisan database:reset` menghapus seluruh tabel, termasuk akun, batch, kuota, dan peserta, lalu menjalankan ulang migrasi. Gunakan hanya bila database lokal memang boleh dikosongkan; periksa nama database pada dialog konfirmasi dan buat backup bila datanya masih dibutuhkan. Setelah itu, buat kembali akun dengan `php artisan create:admin`. Untuk upgrade atau rollback produksi, ikuti [panduan deployment](DEPLOYMENT.md#rollout-dan-rollback).
