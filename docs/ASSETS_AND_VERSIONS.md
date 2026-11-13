# Identitas visual dan versi implementasi

## Inspeksi aset

### Penggantian surat pemberitahuan perlindungan data pribadi — 13 November 2026

Ganti `public/documents/surat-pemberitahuan-perlindungan-data-pribadi.pdf` dengan `Surat Pemberitahuan Pelindungan Data Pribadi — HAKORDIA BEDAS RUN 2026.pdf` dari Downloads pengguna. PDF satu halaman/63.161 byte diperiksa lewat ekstraksi teks dan render visual; naskah pemberitahuan panitia bertanggal 12 November 2026. Salinan publik identik byte demi byte dengan sumber tanpa perubahan redaksi; sumber dipertahankan dan salinan publik lama dicadangkan pada tmp lokal yang diabaikan Git. URL pada halaman Unduh Dokumen tetap sama. Inventaris 6 November di bawah merupakan riwayat sebelum penggantian.

### Penggantian surat kuasa race pack — 13 November 2026

Ganti `public/documents/surat-kuasa-pengambilan-race-pack.pdf` dengan `Surat Kuasa Pengambilan Racepack.pdf` dari Downloads pengguna. PDF formulir kosong satu halaman/69.034 byte diperiksa lewat ekstraksi teks dan render visual; menyebut Fun Run 5K dan Inclusive Walk 2K. Salinan publik identik byte demi byte dengan sumber tanpa perubahan isi, sumber dipertahankan dan salinan lama dicadangkan pada tmp lokal yang diabaikan Git. URL halaman Unduh Dokumen tetap sama. Inventaris 6 November di bawah adalah riwayat sebelum penggantian.

### Penggantian surat persetujuan orang tua/wali — 13 November 2026

Gunakan PDF panitia `Surat Persetujuan Orang Tua-Wali  5K Fun Run HAKORDIA BEDAS RUN 2026.pdf` dari direktori Downloads pengguna sebagai pengganti `public/documents/surat-persetujuan-orang-tua.pdf`. Dokumen satu halaman/68.800 byte diperiksa melalui ekstraksi teks dan render visual; berupa formulir kosong dengan judul peserta di bawah 17 tahun · 5K Fun Run. Salinan publik identik byte demi byte dengan sumber, tanpa perubahan redaksi. Sumber tetap utuh dan salinan publik sebelumnya dicadangkan pada tmp lokal yang diabaikan Git. URL tetap sama agar halaman Unduh Dokumen serta formulir Umum/Undangan/pendamping memakai pengganti ini. Inventaris 6 November di bawah merupakan riwayat sebelum penggantian.

### Koreksi kategori jersey — 12 November 2026

Sesuai koreksi panitia, galeri landing memakai `jersey-2k.webp` untuk pilihan 5K (502 × 497) dan `jersey-5k.webp` untuk pilihan 2K (508 × 491). Nama berkas historis tidak mencerminkan kategori yang benar; file asli/turunan tidak diubah. Label pilihan dan alt tetap mengikuti kategori peserta. Dimensi HTML mengikuti ukuran berkas aktual.

Pada paket push yang sama, pertahankan penggantian `bib-benefit-5k.webp` oleh pengguna: 5950 × 4200 / 270.178 byte, contoh BIB M5 1801 dengan kolom nama/kontak kosong. Gambar ditinjau visual dan tidak dikodekan ulang. Tes membatasi khusus berkas ini di bawah 300.000 byte; batas aset lain tetap. Ukuran ini menggantikan inventaris pratinjau 5K historis 38.264 byte di bawah.

### Surat publik — 6 November 2026

Ketiga PDF satu halaman diperiksa melalui ekstraksi teks dan render visual; dokumen berupa formulir kosong/pemberitahuan panitia. Salinan publik identik secara SHA-256 dengan master lokal. Tidak mengubah redaksi, kolom, atau tanda tangan dokumen asli.

| Master di `Asset/` | Salinan di `public/documents/` | Byte |
| --- | --- | ---: |
| `Surat Kuasa.pdf` | `surat-kuasa-pengambilan-race-pack.pdf` | 69.032 |
| `Surat Persetujuan Orang Tua.pdf` | `surat-persetujuan-orang-tua.pdf` | 69.124 |
| `Surat Perlindungan Data Pribadi.pdf` | `surat-pemberitahuan-perlindungan-data-pribadi.pdf` | 68.804 |

Halaman `/persuratan` menautkan salinan lokal untuk dibuka/diunduh. Formulir anak memakai PDF persetujuan yang sama; contoh HTML lama tetap tersedia untuk kompatibilitas URL tetapi tidak lagi ditautkan dari formulir. Pengecualian `.dockerignore` hanya mengizinkan PDF pada `public/documents/`, tanpa memasukkan master atau upload privat ke image.

### Pratinjau rute responsif — 6 November 2026

Dua gambar asli 6188 × 3375 dipertahankan. Turunan dibuat dengan GD/WebP kualitas 88, rasio utuh tanpa crop, lalu kedua versi 1280 px diperiksa visual. Browser memilih satu ukuran sesuai lebar dan kepadatan layar; tidak mengunduh seluruh varian. Pada desktop QA, Network memperlihatkan pilihan 5K-2560. Perbesar peta tetap membuka gambar asli agar tulisan kecil dapat dizoom.

| Lebar × tinggi | 5K (byte) | 2K/Parade (byte) |
| --- | ---: | ---: |
| 800 × 436 | 69.366 | 62.120 |
| 1280 × 698 | 137.772 | 123.960 |
| 1920 × 1047 | 222.640 | 198.856 |
| 2560 × 1396 | 309.540 | 272.128 |
| Asli 6188 × 3375 | 559.740 | 486.730 |

SHA-256 asli 5K: `e9c14769e99409935eaff4c2c0a9c4fb7ffc0225427663fdcfe122d36a19899c`; 2K: `d4a8bd01ccb606b07ed5eae32e643d92542519429f311334e7010832f898542c`. Keduanya diperiksa ulang dan tidak berubah. Video hero dan poster juga tidak dikodekan ulang pada revisi ini; perubahan hanya waktu pemuatan/pemutaran. Tidak menambah dependensi runtime atau membawa master ke bundle.

### Inventaris aktif setelah repository cleaning — 6 November 2026

Setelah cleaning terdapat 28 aset publik / 8.452.601 byte. Revisi performa menambah delapan pratinjau rute (1.396.382 byte), sehingga inventaris `public/assets` kini **36 file / 9.848.983 byte**; ini ukuran berkas tersimpan, bukan transfer satu kunjungan. Delapan turunan lama (678.702 byte) serta favicon scaffold kosong dihapus setelah pemeriksaan source/CSS/backend/test dan salinan pemulihan di luar repository. Favicon aktif tetap logo-stacked.webp melalui app.blade.php. Bagian inventaris bertanggal di bawah merupakan riwayat; penyebutan turunan lama tidak berarti file tersebut masih dibawa rilis terbaru.

| Pemakaian | File aktif di public/assets |
| --- | --- |
| Logo antarmuka/PNG tiket | logo.webp, logo-stacked.webp |
| HAKORDIA dan penyelenggara | hakordia-2026.webp, logo-kabupaten-bandung.webp, logo-kpk.webp, logo-inspektorat.webp, logo-bedas.webp |
| Hero video dan fallback | hero-event.mp4, hero-poster.webp |
| Kegiatan dan poster kosong | mascot-run.webp, mascot-sprint.webp, mascot-wave.webp, mascot-cheer.webp, clouds.webp, city.webp, ribbon.webp |
| Latar kegiatan | scene-green.webp, scene-blue.webp, scene-yellow.webp |
| Galeri dan ukuran jersey | jersey-5k.webp, jersey-2k.webp, goodie-bag.webp, medal-full.webp, jersey-size-chart-short-sleeve.webp |
| Gambar rute | rute-layout-5k.webp, rute-layout-2k.webp, masing-masing turunan -800/-1280/-1920/-2560.webp |
| Monitor photo booth | photobooth-monitor-5k.webp, photobooth-monitor-2k.webp |

Yang dihapus: bib-preview.webp, jersey-size-chart.webp, jersey.webp, mascot-inclusive.webp, medal.webp, pattern.webp, photobooth-2k.webp dan photobooth-5k.webp. Jersey 5K/2K tetap dipakai melalui URL dinamis; empat logo penyelenggara juga dipilih melalui data komponen. Font Barlow dan OFL tetap disertakan; contoh persetujuan wali pada public/documents tetap publik.

Master asli pada Asset, Logo, Maskot, Mendali & Race Kit serta PDF key visual tidak dihapus. Semuanya dikecualikan dari Git dan telah disalin ke arsip di luar repository; 60 file master non-DS_Store dibandingkan SHA-256 terhadap arsip. Clone baru dapat menjalankan aplikasi/tes tanpa master. Pemulihan/pengerjaan desain master mengikuti pengelola arsip; Git tidak menggantikan backup aset atau data operasional.

Key visual PDF berisi 11 halaman. Halaman utama ditinjau dalam bentuk raster; logo, maskot 2K/5K, background, ornamen, ilustrasi bangunan, jersey, medali, goodie bag, dan BIB diinventarisasi melalui contact sheet lokal sebelum desain. Semua master asli dipertahankan di root.

`Logo/LOGO HAKORDIA BEDAS RUN 2027.png` ternyata secara visual bertuliskan **2026**. Turunan logo horizontal di `public/assets/logo.webp` berasal dari file tersebut. Identitas produk tetap HAKORDIA BEDAS RUN 2026. Logo bertumpuk berasal dari file 2026.

Palet mengikuti aset resmi: hijau hutan `#196b35`, krem `#fffbed`, kuning `#ffd000`, hijau muda, serta aksen toska pada aktivitas inklusif. Maskot dan pita warna asli dipakai, tanpa stok/gambar generatif. Turunan WebP terpilih total sekitar 0,6 MB, bukan seluruh aset master. Font Barlow Condensed Bold disimpan lokal dengan lisensi OFL; body memakai font sistem.

Komponen mencakup header/footer, tombol, field berlabel, pesan dekat isian, dialog fokus keyboard, tabel scroll horizontal, menu mobile, dan reduced motion. Catatan QA native Chrome terbaru per fitur tersedia di `IMPLEMENTATION_PLAN.md`; ini tidak membuktikan seluruh aksesibilitas interaktif aplikasi.

### Template display photo booth (1 November 2026)

- 5K: master `Mendali & Race Kit/BIB/A5 - 113.png` → `public/assets/photobooth-5k.webp` (201.112 byte).
- 2K: master `Mendali & Race Kit/BIB/A5 - 122.png` → `public/assets/photobooth-2k.webp` (200.820 byte).
- Kedua master 5950 × 4200 ditinjau langsung, dipertahankan tanpa perubahan, dan diturunkan menjadi WebP 3000 × 2118. Tambahan transfer dua template sekitar 402 KB; master tidak masuk bundle frontend.
- Seluruh template terlihat tanpa crop/stretch. BIB ditempatkan di bidang tengah; overlay pita merah mengganti placeholder Nama Peserta, dengan ukuran teks menyesuaikan nama panjang. Kontak darurat dan golongan darah pada template tetap kosong, tanpa pengambilan data pribadi tambahan. Poster utama/Integrity Parade memakai visual sebelumnya.

### Revisi template monitor photo booth (6 November 2026)

- 5K: master `Mendali & Race Kit/BIB/BIB MONITOR 5K NEW.png` → `public/assets/photobooth-monitor-5k.webp` (201.164 byte).
- 2K dan Integrity Parade: master `Mendali & Race Kit/BIB/BIB MONITOR 2K NEW.png` → `public/assets/photobooth-monitor-2k.webp` (203.992 byte).
- Kedua master 2975 × 2100 ditinjau langsung dan tidak diubah. Turunan WebP kualitas 92 berukuran 2380 × 1680, tanpa crop; URL baru menghindari cache template lama. Turunan A5 sebelumnya tetap disimpan sebagai riwayat.
- Master berisi contoh BIB/nama di bidang tengah. Lapisan HTML menutup bidang tersebut pada y=495–1440 dari tinggi 2100 menggunakan hijau `#176c2c` atau toska `#01b8d1`, lalu menampilkan BIB/nama aktual. Logo atas dan ilustrasi bawah tetap terlihat. Nama menyesuaikan ruang melalui pengukuran teks; proporsi seluruh poster dipertahankan pada layar desktop/mobile/fullscreen.

### Visual kegiatan beranda (4 November 2026)

Key visual utama dan contact sheet 32 gambar ditinjau kembali sebelum revisi. Logo, pita, skyline, pola, awan, dan maskot berlari yang sudah tersedia digunakan ulang. Sepuluh turunan tambahan berjumlah **440.240 byte** (sekitar 440 KB); gambar di luar hero menggunakan lazy loading. Master tetap utuh, tanpa stok atau gambar generatif.

| Turunan di `public/assets/` | Sumber resmi | Dimensi | Byte |
| --- | --- | --- | ---: |
| `mascot-sprint.webp` | `Maskot/MASKOT 5K/7.png` | 800 × 1229 | 98.580 |
| `mascot-wave.webp` | `Maskot/MASKOT 2K/3.png` | 800 × 1229 | 98.306 |
| `mascot-cheer.webp` | `Maskot/MASKOT 5K/9.png` | 700 × 1076 | 76.988 |
| `medal.webp` | `Mendali & Race Kit/MENDALI/MENDALI FRONT.png` | 760 × 805 | 34.372 |
| `jersey-5k.webp` | Master jersey, crop pasangan 5K (655,210,620,600) | 620 × 600 | 36.522 |
| `jersey-2k.webp` | Master jersey, crop pasangan 2K (50,210,605,600) | 605 × 600 | 37.150 |
| `scene-green.webp` | `Asset/BACKGROUND HIJAU.png` | 1400 × 766 | 5.210 |
| `scene-blue.webp` | `Asset/BACKGROUND BIRU.png` | 1400 × 790 | 12.002 |
| `scene-yellow.webp` | `Asset/BACKGROUND ORANGE.png` | 1400 × 788 | 13.986 |
| `bib-preview.webp` | Turunan `photobooth-5k.webp` dari template A5 - 113 | 760 × 537 | 27.124 |

Master jersey: `Mendali & Race Kit/JERSEY/JERSEY HAKORDIA BEDAS RUN 2026.png`. Crop hanya memisahkan desain depan/belakang kategori terkait. Desain medali abu-abu mengikuti master, tanpa mengarang hasil akhir material/warna.

Referensi pengguna [IF SAE](https://ifsae.vercel.app/) dibuka melalui Chrome; acuan komposisi visual, bukan penyalinan identitas. Animasi memakai API native, tanpa paket baru: [Intersection Observer](https://developer.mozilla.org/en-US/docs/Web/API/Intersection_Observer_API) dan [prefers-reduced-motion](https://developer.mozilla.org/en-US/docs/Web/CSS/Reference/At-rules/@media/prefers-reduced-motion). Koreksi terbaru pengguna memakai smooth scrolling tanpa snap/navigasi slide. Scroll tidak dicegat; update parallax dibatasi satu requestAnimationFrame untuk bagian yang terlihat. Reveal elemen berhenti diamati setelah masuk pertama kali.

### Goodie bag pada galeri race kit (4 November 2026)

Master `Mendali & Race Kit/GOODIE BAG/GOODIE BAG FINAL.png` (4000 × 3000, RGBA) ditinjau langsung dan dipertahankan. Turunan `public/assets/goodie-bag.webp` berukuran **760 × 676 / 92.850 byte**, kualitas WebP 84 dengan transparansi. Crop (1010,640,1980,1760) merapikan ruang transparan di sekitar produk; desain tas dan tali tetap terlihat. Turunan menggantikan gambar BIB pada galeri beranda dan memakai object-fit contain serta lazy loading. `bib-preview.webp` pada inventaris di atas adalah turunan historis yang tidak lagi digunakan oleh galeri.

### Panduan ukuran jersey pada formulir (4 November 2026)

Versi awal memakai `Asset/size chart.jpeg` saat berisi diagram lengan panjang (1599 × 1600 / 258.145 byte). Turunan WebP kualitas 90, tanpa crop/resize, disimpan sebagai `public/assets/jersey-size-chart.webp` (**1599 × 1600 / 105.600 byte**). Resolusi penuh mempertahankan keterbacaan tabel; gambar lazy-loaded dan tersedia melalui tautan tab baru. Panduan menampilkan ukuran XS–5XL dan toleransi ±2 cm sesuai aset; sembilan baris beserta empat pengukuran juga tersedia sebagai tabel semantik tersembunyi visual untuk pembaca layar. Pilihan ukuran yang bisa dipilih tetap mengikuti pengaturan panitia.

Revisi terbaru pengguna: master pada path yang sama kini diagram **lengan pendek S–5XL**, 1600 × 1600 / 240.443 byte. Master baru ditinjau dan dipertahankan; turunan `public/assets/jersey-size-chart-short-sleeve.webp` **1600 × 1600 / 99.430 byte**, WebP kualitas 90 tanpa crop/resize. Nama URL baru menghindari cache gambar lama. Gambar langsung tampil sebagai section statis; tabel alternatif diperbarui menjadi delapan baris dengan angka sesuai gambar baru. Turunan lama tetap sebagai riwayat dan tidak digunakan formulir. Pilihan ukuran admin tidak diubah otomatis.

### Logo section Mengenal HAKORDIA (4 November 2026)

Master pilihan pengguna `Logo/Logo_Hakordia_2026-04 1.png` ditinjau melalui turunan proporsional dan dipertahankan (5857 × 2166, RGBA). Visual bertuliskan Hari Antikorupsi Sedunia 2026 — Berantas Korupsi Untuk Negeri. Turunan transparan `public/assets/hakordia-2026.webp` **960 × 355 / 31.614 byte**, kualitas WebP 88, tanpa crop. Dipakai dengan lazy loading dan alt pada section setelah hero; logo utama acara tidak diganti.

### Logo Powered by setelah Tanya Jawab (4 November 2026)

Empat master PNG pilihan pengguna ditinjau dan dipertahankan. Ruang transparan di luar gambar dirapikan pada turunan, lalu dioptimalkan sebagai WebP kualitas 90 dengan transparansi; warna dan proporsi logo tetap. Empat turunan berjumlah **72.390 byte** (sekitar 72 KB), memakai lazy loading dan object-fit contain. Logo atas menggunakan ulang `hakordia-2026.webp` yang sudah tersedia. Baris bawah berurutan dari kiri: Kabupaten Bandung, KPK, Inspektorat, BEDAS, termasuk pada mobile. Latarnya krem mengikuti section Tanya Jawab. Nama master BEDAS memuat 2025, tetapi visualnya tidak menampilkan tahun; identitas halaman tetap 2026.

| Turunan di `public/assets/` | Sumber resmi | Dimensi | Byte |
| --- | --- | --- | ---: |
| `logo-kabupaten-bandung.webp` | `Logo/logo kabupaten bandung transparan 1.png` | 351 × 320 | 14.932 |
| `logo-kpk.webp` | `Logo/LOGO KPK.png` | 640 × 187 | 11.504 |
| `logo-inspektorat.webp` | `Logo/LOGO INSPEKTORAT.png` | 300 × 320 | 34.452 |
| `logo-bedas.webp` | `Logo/Bedas 2025 1.png` | 640 × 261 | 11.502 |

## Versi terkunci dan kompatibilitas

Versi resolved awal yang digunakan: PHP lokal 8.4.27, Composer 2.10.3, Node lokal 26.0.0, npm 11.12.1, Laravel 13.39.0, Inertia Laravel 3.6.0, React 19, Vite 8.3.5, Tailwind 4, Endroid QR Code 6.1.3, Predis 3.7.0. Rincian tepat seluruh paket ada pada `composer.lock` dan `package-lock.json`. Image build frontend memakai Node 22; `.node-version` menetapkan 22 (minimal 22.12 sesuai persyaratan Vite). Image runtime memakai PHP 8.4; Composer platform 8.4.0 dan requirement `~8.4.0` mencegah ketergantungan ke PHP yang lebih baru.

Dokumentasi resmi diperiksa sebelum penyelesaian instalasi:

- [Laravel 13 Starter Kits](https://laravel.com/docs/13.x/starter-kits) dan [manifest resmi React starter kit](https://raw.githubusercontent.com/laravel/react-starter-kit/main/composer.json): Laravel 13 mendukung Inertia 3/React 19.
- [Inertia server setup](https://inertiajs.com/docs/v3/installation/server-side-setup): middleware, root view, dan adapter Laravel.
- [Vite](https://vite.dev/guide/): Node 20.19+ / 22.12+; [Tailwind Vite](https://tailwindcss.com/docs/installation/using-vite).
- [Endroid QR Code](https://github.com/endroid/qr-code): PHP 8.4, QR lokal, writer GD.
- [Predis manifest resmi](https://raw.githubusercontent.com/predis/predis/main/composer.json) dan [ZXing browser](https://github.com/zxing-js/browser): client Redis dan scanner browser lokal.
- [Cloudflare Siteverify](https://developers.cloudflare.com/turnstile/get-started/server-side-validation/): verifikasi server, hostname, action, dan token Turnstile.

Dua advisori pada Symfony 8.0.15 yang ter-resolve awal diperbaiki dengan constraint kompatibel `symfony/http-foundation ^7.4.19` dan `symfony/mime ^7.4.22` (resolved 7.4.22). `composer audit` dan `npm audit` harus diulang ketika lockfile berubah. Tidak ada advisori yang sengaja diabaikan.

## Pilihan implementasi

Ekspor Excel memakai **PhpSpreadsheet 5.10.0** (constraint `^5.10`, terkunci di `composer.lock`), kompatibel dengan PHP 8.4 menurut [manifest resmi rilis](https://github.com/PHPOffice/PhpSpreadsheet/blob/5.10.0/composer.json). Format cell eksplisit, styling, freeze pane, autofilter, dan pengaturan cetak mengikuti [dokumentasi resmi](https://phpspreadsheet.readthedocs.io/en/latest/topics/recipes/). ZIP ditambahkan pada Dockerfile. Format ekspor mengikuti warna acara dan font Arial; tidak menambah aset gambar atau mengubah master.

Waktu internal/database menggunakan UTC, input jadwal admin ditafsirkan WIB lalu dikonversi ke UTC, dan tampilan selalu memformat `Asia/Jakarta`. Test terarah membuktikan input 08.00 WIB tetap ditampilkan sebagai 08.00 WIB.

Penguncian satu baris acara menserialisasi mutasi kapasitas secara singkat. Prefix/counter BIB juga diperbarui dalam transaksi penerbitan tiket yang sama. Tidak ada transaksi terbuka selama 10 menit pengisian formulir. Satu identitas memiliki HMAC NIK unik, satu hold berstatus held lewat partial unique index, dan satu tiket lewat unique constraint; pembersihan status expiry bukan sumber kebenaran waktu.

Alokasi/instansi dikunci pada formulir setelah reservasi sehingga perubahan input browser tidak dapat memindahkan kapasitas atau memperpanjang expiry. Pengguna dapat membatalkan hold secara eksplisit sebelum memulai lagi. Tautan tiket terakhir juga dapat dibuka kembali dari sesi browser yang sama bila respons sukses sebelumnya hilang; ini bukan pemulihan publik berdasarkan NIK/WhatsApp.


### Data wilayah EMSIFA (4 November 2026)

Integrasi memakai [EMSIFA API v2](https://www.emsifa.com/api-wilayah-indonesia/) dan [dokumentasi repositori resminya](https://github.com/emsifa/api-wilayah-indonesia). Endpoint daftar provinces, regencies/{province}, districts/{regency}, villages/{district} dipakai untuk pilihan; detail villages/{village} menyediakan hierarki untuk validasi dan snapshot nama. Kode disimpan sebagai string bertitik sesuai v2, bukan ID numerik v1. Respons detail Sukarasa yang diperiksa langsung memakai meta updated_at 2026-11-01; pemutakhiran berikutnya mengikuti penyedia. Tidak mengklaim verifikasi identitas Dukcapil.

Laravel mengirim hanya id/name pada daftar dan menyimpan cache sumber 24 jam. Base URL default resmi; tidak memerlukan API key atau paket baru. EMSIFA_URL/EMSIFA_CACHE_STORE tersedia sebagai override konfigurasi untuk pengujian, tanpa perlu mengubah environment deployment normal. Browser mengakses /wilayah/... pada origin aplikasi. Tidak mengunduh seluruh dataset, menambah aset visual, atau memuat data penduduk/peta yang tidak diperlukan.


## Peta rute interaktif — 5 November 2026

- Menggunakan iframe embed resmi [On The Go Map](https://onthegomap.com/), sesuai petunjuk Share or export a route pada situs penyedia. Tidak menyalin tile, logo peta atau menjalankan proxy peta; atribusi OpenMapTiles/OpenStreetMap dan peringatan rute tetap berada di dalam embed. Tidak ada dependensi/API key baru.
- Tautan pengguna dengan d=5651, f=e277c55054 dan geometri r2 disimpan pada runningRouteUrl di resources/js/lib/eventRoutes.ts. URL iframe hanya mengganti context=share menjadi context=embed. Jarak yang teramati pada penyedia 5.65 km; label lokal ±5,65 km, tanpa menomori ulang kategori 5K. Hash SHA-256 geometri untuk regresi: d32efc37eadb2513389d547fa45135619a300986e8a675c0c052295f7fd0cb3f.
- Frame memiliki judul, loading lazy, referrer no-referrer, tinggi responsif, dan tautan sumber terpisah. Tidak mengirim props peserta, tidak meminta izin geolokasi. Provider mengelola UI/layanan di dalam iframe; konten peta tetap bergantung koneksi dan ketersediaannya. Tidak mengubah aset asli.


### Tambahan rute 2K dan Integrity Parade

Tautan kedua dari pengguna memiliki d=2461, f=d4ebd71099 dan hash SHA-256 geometri r2 `62c048ad3e1b1096bd7ddc790a8111e29282092f95f8170c84f236a6cf09f6ba`. Label jarak sumber ±2,46 km. `walkingRouteUrl` di eventRoutes.ts dipakai bersama oleh pilihan 2K dan Parade; rute 5K tetap memakai tautan pertama. Payload asli tetap utuh, hanya context diubah menjadi embed saat dipasang pada iframe. Satu iframe aktif, beserta judul/tautan sumber/jarak mengikuti pilihan; tanpa dependensi/aset baru.


## Medali lengkap dan judul race kit — 5 November 2026

Master pilihan pengguna `Mendali & Race Kit/MENDALI/MENDALI FULL.png` ditinjau langsung: **3581 × 7111**, desain tali hijau/krem beserta medali abu-abu. Master dipertahankan dengan SHA-256 `289ca8036d7b9809a4637fda8ada09a526f627f775814b648efe12497b27e149`. Turunan baru `public/assets/medal-full.webp`: **806 × 1600 / 102.316 byte**, cwebp kualitas 88/alpha 100, resize proporsional tanpa crop atau penggantian warna. Turunan dilihat ulang; seluruh tali dan medali tetap tersedia. `medal.webp` dari MENDALI FRONT.png tetap menjadi aset historis dan tidak lagi dipakai galeri.

Judul setiap produk dipindahkan ke figcaption sebelum gambar, menjadi heading besar/kapital/miring yang rata tengah, satu baris bila ruang cukup dan membungkus alami bila sempit, berwarna hijau tua dan hijau dengan ikon di bidang kuning. Gambar berada di latar lembut dengan garis lingkaran. Gerakan medali diperkecil untuk desain panjang; reduced motion tetap mengikuti aturan yang ada. Desktop mempertahankan tiga kolom dan mobile berubah menjadi satu kolom. Tidak ada aset asli yang diubah atau dependensi baru.


## Video hero — 5 November 2026

- Sumber pilihan pengguna: https://drive.google.com/file/d/15EY9mdRitgZePBWG94HQwgxLXbnxAJ86/view?usp=sharing. Berhasil diunduh melalui endpoint download publik Drive. Video dokumentasi kegiatan sebelumnya; tulisan 2025 pada footage dipertahankan, identitas halaman tetap 2026. Inspeksi contact sheet mencakup peserta/start, aerial stadion dan jalur peserta. Tidak mengubah file sumber.
- Master: `Asset/Video/hakordia-hero-original.mp4`, 64.341.078 byte, H.264 1920 × 1080, 25 fps, durasi 50,88 detik. SHA-256 `c6319839636e7a695e97d68ab65236014078a5bc64b6e2dd216d94cb053951d1`, diverifikasi setelah pembuatan turunan. Direktori Asset sudah dikecualikan oleh .dockerignore.
- Turunan publik: `public/assets/hero-event.mp4`, **5.794.201 byte**, H.264/yuv420p 1280 × 720 / 25 fps, durasi utuh 50,88 detik, tanpa stream audio atau metadata sumber. Kompresi libx264 preset medium / CRF 29 / maxrate 900k / bufsize 1800k / movflags +faststart. Dekode seluruh video berhasil dan atom moov berada sebelum mdat untuk mulai putar progresif.
- Poster: `public/assets/hero-poster.webp`, **171.244 byte**, 1600 × 900, frame detik 15, WebP kualitas 75. Poster ditinjau visual, tanpa gambar generatif atau stok.
- Alat optimasi sementara: imageio-ffmpeg 0.8.1 (binary FFmpeg 9.0) pada virtualenv di /tmp; cwebp yang sudah tersedia. Tidak menambah dependensi npm/Composer atau kebutuhan FFmpeg di container production. Docker menyalin public/assets yang sama ke web Nginx.
- Implementasi: HeroVideo memuat src hanya setelah memeriksa reduced motion, memakai muted/loop/playsInline dan preload none, dengan kontrol Jeda/Putar. Poster dan background hijau tetap tersedia pada autoplay ditolak/gagal. Overlay hijau gelap, teks krem/kuning dan countdown transparan menggantikan komposisi maskot/awan/skyline hero; pita resmi dipertahankan.


### BIB pada Participant Benefits — 8 November 2026

Revisi pengguna: master BIB 5K NEW.png dan BIB 2K NEW.png di Mendali & Race Kit/BIB ditinjau dan digunakan sebagai desain BIB fisik 5K/2K, menggantikan pratinjau A5 sebelumnya. Contoh tulisan pada master dipertahankan persis (5K: M2 1801; 2K: F2 1501); pratinjau ini bukan logika penerbitan nomor peserta atau template display monitor. Master 5950 × 4200 dipertahankan; turunan WebP kualitas 84, 900 × 636 tanpa crop ditambahkan untuk landing, lazy/async dan object-fit contain.

| Turunan publik | Master | Byte |
| --- | --- | ---: |
| bib-benefit-5k.webp | BIB 5K NEW.png | 38.264 |
| bib-benefit-2k.webp | BIB 2K NEW.png | 37.704 |

Total kedua pratinjau 75.968 byte. Tidak mengubah aset atau logika penomoran BIB/tiket/photobooth.
