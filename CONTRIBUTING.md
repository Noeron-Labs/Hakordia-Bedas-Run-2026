# Panduan kontribusi

Gunakan bahasa Indonesia pada produk, dokumentasi, dan penjelasan perubahan. Baca [AGENTS.md](AGENTS.md), [brief](docs/PROJECT_BRIEF.md), dan [catatan implementasi](docs/IMPLEMENTATION_PLAN.md) sebelum mengubah aplikasi.

## Alur Git

- `main` memuat perubahan yang telah diperiksa.
- Buat branch pendek: `feat/nama-fitur`, `fix/nama-masalah`, atau `chore/nama-perawatan`.
- Commit sesuai tujuan, misalnya `fix: pertahankan header BIB saat tabel digulir`.
- Buka pull request ke `main`, sertakan hasil pemeriksaan dan dampak migration. Gabungkan setelah pemeriksaan lulus.
- Jangan melakukan force push ke `main` atau mengubah tag rilis yang sudah dipublikasikan.

## Menjalankan pemeriksaan

Ikuti [README](README.md#pengujian) untuk database `hakordia_test` dan Redis DB 15 yang terpisah dari data aplikasi. Tes menghapus dan membuat ulang tabel database uji.

```sh
npm ci
npm run check
npm test
npm run build
php artisan test --compact
```

Build diselesaikan sebelum tes HTTP; manifest Inertia tidak boleh berubah saat suite HTTP berjalan. Jangan jalankan tes database secara paralel pada database yang sama. GitHub Actions menjalankan pemeriksaan pada PHP 8.4, Node 22, PostgreSQL 17 dan Redis 7 dengan kunci sementara; workflow tidak melakukan deployment.

## Aset dan data privat

Repository menyimpan turunan web yang dipakai pada `public/assets`, font beserta lisensinya, dan dokumen publik. Master desain tidak masuk Git: `Asset/`, `Logo/`, `Maskot/`, `Mendali & Race Kit/`, serta PDF key visual. Master tetap disimpan lokal/arsip panitia. Mintalah arsip master kepada pengelola sebelum mengubah desain; aplikasi dan tes pada clone baru tidak memerlukan master.

Periksa referensi literal maupun dinamis sebelum menghapus aset, termasuk pemilihan jersey, logo penyelenggara, CSS, generator PNG tiket dan display. Catat sumber serta ukuran pada [inventaris aset](docs/ASSETS_AND_VERSIONS.md).

Jangan commit `.env`, kredensial, dump database, upload privat, data peserta asli, `vendor`, `node_modules`, atau bundle `public/build`. Simpan `composer.lock` dan `package-lock.json`. Jangan menambahkan lisensi penggunaan aset resmi tanpa izin pemiliknya.

## Versi dan rilis

Gunakan tag `vMAJOR.MINOR.PATCH`: PATCH untuk perbaikan kompatibel, MINOR untuk fitur kompatibel, MAJOR untuk perubahan yang memutus kompatibilitas. Selama seri `0.x`, jelaskan setiap perubahan aturan/skema dan dampak upgrade secara eksplisit. `v0.1.0` menjadi rilis awal kode yang dicatat; bukan pernyataan kesiapan production.

Perbarui [CHANGELOG.md](CHANGELOG.md), selesaikan pemeriksaan, lalu buat annotated tag pada commit `main` yang disetujui dan push tag spesifik tersebut. Gunakan isi changelog sebagai catatan GitHub Release. Deploy Docker/Coolify dari commit/tag yang sama untuk app, web, worker dan scheduler; ikuti [deployment dan rollback](docs/DEPLOYMENT.md). Jangan memakai `database:reset` untuk upgrade atau rollback.
