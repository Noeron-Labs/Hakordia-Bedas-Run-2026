<div align="center">
  <img src="public/assets/logo.webp" alt="Logo HAKORDIA BEDAS RUN 2026" width="380">
  <h1>HAKORDIA BEDAS RUN 2026</h1>
  <p><strong>Satu Langkah, Satu Integritas</strong></p>
  <p>Website resmi acara dan sistem pendaftaran tiket gratis Inspektorat Daerah Kabupaten Bandung.</p>
  <p>
    <a href="https://hakordiabedasrun.bandungkab.go.id">Website resmi</a> ·
    <a href="docs/START_HERE.md">Dokumentasi</a> ·
    <a href="https://github.com/Noeron-Labs/Hakordia-Bedas-Run-2026/releases">Rilis</a> ·
    <a href="https://github.com/Noeron-Labs/Hakordia-Bedas-Run-2026/actions/workflows/ci.yml">GitHub Actions</a>
  </p>
</div>

## Ringkasan

| Area | Yang tersedia |
| --- | --- |
| **Publik** | Informasi acara, rute kegiatan, race kit, FAQ, persuratan, dan Cek Tiket. |
| **Pendaftaran** | Jalur Umum 5K dengan antrean dan reservasi; jalur Undangan dengan tautan panitia, pilihan kategori, dan pendamping sesuai ketentuan. |
| **Administrasi** | Pengaturan batch, kuota, instansi dan BIB; validasi pengajuan, tiket QR, audit aktivitas, serta ekspor peserta ke Excel. |
| **Operasional acara** | Pengambilan Race Pack dengan pemindaian langsung atau pairing HP–laptop, rekap jersey, dan display Photo Booth. |

**Rilis kode terbaru:** [v0.3.0](https://github.com/Noeron-Labs/Hakordia-Bedas-Run-2026/releases/tag/v0.3.0). Lihat [catatan rilis](CHANGELOG.md#v030--15-desember-2026) dan [status deployment](docs/DEPLOYMENT.md#sinkronisasi-v030--15-desember-2026).

## Mulai cepat

**Prasyarat:** PHP 8.4, Composer 2, Node.js 22.12 atau lebih baru pada seri 22, npm, dan Docker Compose v2. Lihat [daftar ekstensi PHP](docs/DEVELOPMENT.md#prasyarat-lengkap).

```sh
git clone https://github.com/Noeron-Labs/Hakordia-Bedas-Run-2026.git
cd Hakordia-Bedas-Run-2026
cp .env.example .env
```

Pada `.env` lokal, isi `DB_PASSWORD` dan `NIK_HMAC_KEY` dengan nilai acak yang berbeda. Gunakan `openssl rand -hex 32` untuk membuat masing-masing nilai.

```sh
composer install
npm ci
docker compose -f compose.dev.yaml up -d --wait
php artisan key:generate
php artisan migrate
npm run build
php artisan create:admin
php artisan serve --host=127.0.0.1 --port=8000
```

Buka [aplikasi lokal](http://localhost:8000) atau [Masuk Petugas](http://localhost:8000/masuk). `create:admin` meminta kata sandi secara interaktif. Untuk menyalakan ulang layanan atau mengembangkan frontend dengan Vite, ikuti [panduan pengembangan](docs/DEVELOPMENT.md).

## Arsitektur

Satu aplikasi **Laravel 13 / PHP 8.4** dengan antarmuka **React 19, TypeScript, Inertia.js 3, dan Tailwind CSS 4**. Stack produksi memakai Docker Compose melalui Coolify di VPS Hostinger.

```mermaid
flowchart LR
    Browser["Browser · React / Inertia.js"] --> Web["Nginx"]
    Web --> App["Laravel · PHP-FPM"]
    App --> DB["PostgreSQL 17 · data dan transaksi"]
    App --> Redis["Redis 7 · antrean, cache, pembatasan percobaan"]
    Jobs["Worker dan scheduler · rilis Laravel yang sama"] --> DB
    Jobs --> Redis
```

PostgreSQL menjadi sumber kebenaran untuk kuota, nomor BIB, penerbitan tiket, dan penyerahan Race Pack. Redis mendukung antrean dan cache; keputusan kuota tetap diperiksa dalam transaksi PostgreSQL.

<details>
  <summary><strong>Struktur repositori</strong></summary>

| Direktori | Isi |
| --- | --- |
| `app/`, `routes/` | Controller, layanan bisnis, model, route web, dan tugas terjadwal |
| `resources/js/`, `resources/css/` | Halaman React/Inertia dan stylesheet |
| `database/migrations/` | Skema dan migrasi data |
| `docker/`, `compose*.yaml` | Konfigurasi container untuk produksi dan pengembangan |
| `public/assets/`, `public/documents/` | Aset web resmi dan formulir publik |
| `tests/`, `docs/` | Suite pengujian dan dokumentasi proyek |

</details>

## Dokumentasi

| Panduan | Gunakan untuk |
| --- | --- |
| [Pengembangan dan pengujian](docs/DEVELOPMENT.md) | Instalasi lokal, layanan pendukung, database uji, dan pemecahan masalah. |
| [Operasional panitia](docs/OPERATIONS.md) | Batch dan kuota, Undangan, validasi, ekspor, Race Pack, dan Photo Booth. |
| [Deployment dan pemulihan](docs/DEPLOYMENT.md) | Coolify, environment produksi, backup, migrasi, dan rollback. |
| [Indeks dokumentasi](docs/START_HERE.md) | Spesifikasi, aset resmi, riwayat implementasi, dan laporan pengujian beban. |

## Pengujian

GitHub Actions menjalankan TypeScript, tes JavaScript, build Vite, integrasi Nginx, dan tes backend pada PostgreSQL/Redis terisolasi. Untuk menyiapkan database `hakordia_test` dan menjalankan pemeriksaan yang sama, lihat [pengujian lokal](docs/DEVELOPMENT.md#pengujian). Tes memakai data sintetis dan membuat ulang tabel pada database uji.

## Kontribusi dan keamanan

- Ikuti [panduan kontribusi](CONTRIBUTING.md) untuk branch, pull request, dan rilis.
- Laporkan kerentanan melalui [kanal privat](SECURITY.md). Kredensial, data peserta, lampiran privat, serta backup dikelola di luar Git.
- Clone sudah membawa turunan aset yang dibutuhkan aplikasi. Master visual tetap berada di arsip panitia; lihat [inventaris aset](docs/ASSETS_AND_VERSIONS.md).
