# Catatan rilis

## v0.3.0 — 15 Desember 2026

### Sinkronisasi operasional VPS

- Bawa hotfix Race Pack ke Git: HP memindai dengan bunyi berhasil, laptop meninjau dan mengonfirmasi pada akun petugas yang sama. NIK tampil pada pemeriksaan Race Pack untuk petugas yang berwenang. Admin dapat memilih **Ambil Race Pack** dari daftar peserta, dengan filter dan halaman tetap terbawa saat kembali.
- Tampilkan distribusi jersey per jalur dan pengurutan alokasi kuota. Ekspor tetap satu Sheet1 dengan 30 kolom, termasuk Golongan Darah.
- Sertakan pemulihan antrean, kapasitas antrean berdasarkan sisa kuota, pengisian hingga 40 formulir aktif, serta pengaturan akses publik sementara. Pertahankan respons Nginx 204 untuk video hero agar landing memakai poster.
- Migrasi `2026_11_19_000024_add_manual_slots_to_allocations` menambah cadangan slot manual dengan default nol pada database yang belum memilikinya; lihat [catatan deployment](docs/DEPLOYMENT.md#sinkronisasi-v030--15-desember-2026). Auto Deploy di Coolify nonaktif; publikasi versi tidak mengganti container aktif.

### Antrean pendaftaran Umum — 15 November 2026

- Tambahkan FIFO berposisi sebelum formulir, cookie bertanda tangan, dan masuk otomatis dari ruang tunggu. Pool FPM khusus memakai Redis persisten tanpa boot Laravel/database untuk pengunjung yang menunggu. Batas awal 1 pengguna baru/detik kemudian diganti dengan pengisian otomatis hingga 40 formulir aktif.
- Lindungi akses GET/POST awal, pertahankan hold lama/refresh/konfirmasi/Undangan, dan ikat pelepasan izin ke ID reservasi agar tab lama tidak melepas izin pengisian baru. State yang hilang harus disiapkan melalui admission:prepare, tanpa reset data.
- Tambahkan tes gerbang serta laporan pengujian VPS terisolasi 4.000 sesi. Aktifkan runtime production tanpa migration, pergantian kunci/volume, atau recreate container; data peserta dipertahankan. Batas pengujian dan langkah rilis ada pada dokumentasi deployment.

### Mitigasi lonjakan trafik — 14 November 2026

- Cache beranda publik HTML/JSON dan polling status Home/Umum, terpisah dari sesi, data isian, Undangan, admin dan tiket. Pemeriksaan transaksi kuota/NIK/BIB tetap memakai PostgreSQL.
- Batasi akses baru formulir Umum melalui Nginx dengan halaman tunggu statis, retry acak dan prioritas cookie bagi reservasi aktif. Pengiriman formulir, upload serta konfirmasi tidak masuk pembatasan GET ini.
- Sebar polling dengan jitter/backoff, hentikan polling selama formulir reservasi diisi, dan sediakan HERO_VIDEO_ENABLED (default Compose false) untuk memakai poster saat lonjakan.
- Kanonisasi parameter promosi pada beranda/formulir sebelum PHP; tambahkan tes cache/limiter Nginx terisolasi pada CI. Tidak membawa migration/reset, perubahan volume atau kunci enkripsi.

### Pembaruan 13 November 2026

- Ganti PDF pemberitahuan perlindungan data pribadi dengan surat terbaru panitia bertanggal 12 November 2026 pada URL unduhan yang sama.
- Tambahkan skeleton hijau-krem untuk gambar landing/navbar yang belum termuat. Loader awal menunggu logo hero/navbar, poster dan font; gambar lain tetap lazy dan video menyusul. Pertahankan fallback, penanganan error, reduced motion dan layout gambar yang stabil.
- Ganti PDF surat persetujuan orang tua/wali dan surat kuasa pengambilan race pack dengan dokumen terbaru panitia pada URL unduhan yang sama.
- Sertakan laporan simulasi war tiket 13 November beserta batas hasil dan catatan perbaikan trusted proxy production yang sudah disetujui serta diterapkan. Kapasitas ribuan pengunjung setelah perbaikan belum diuji ulang.
- Paket ini tidak mengubah migration, database, environment, Docker/Compose atau volume; redeploy pada resource yang sama tanpa reset data.

- Perbaiki URL pagination production di belakang proxy HTTPS agar tautan halaman peserta, validasi dan paginator lain mengikuti skema APP_URL, dengan filter tetap dipertahankan.
- Koreksi gambar jersey pada pilihan 5K/2K. Sertakan perubahan workspace pada informasi Instagram resmi dan gambar contoh BIB 5K; sesuaikan pemeriksaan landing dengan tampilan terbaru.

- Perbaiki isian Maksimal Peserta Undangan agar dapat dikosongkan saat mengetik; pertahankan validasi wajib dan rentang 1–100.000.
- Rapikan hero mobile: pusatkan logo resmi dan pindahkan teks identitas ke bagian bawah di atas pita, dengan jarak aman dari countdown dan ornamen. Sertakan penyesuaian ukuran teks/jarak landing yang ada di workspace.

- Batasi pendamping pendaftaran Undangan hanya bagi penyandang disabilitas. Pilihan tetap opsional, data pendamping dibersihkan saat disabilitas dilepas dan server menolak paket yang tidak memenuhi syarat.

### Pembaruan 10 November 2026

- Tambahkan Pengaturan Akun untuk admin/petugas, konfirmasi password saat ini, validasi email/password, audit dan tombol mata pada seluruh form password.
- Ringkas sidebar admin dengan lima grup accordion dan pembukaan grup halaman aktif.
- Kelola beberapa kontak panitia dalam accordion Informasi Acara, dengan tombol WhatsApp per kontak di landing. Migration 000022 dan 000023 mempertahankan data kontak lama.
- Ubah form FAQ admin menjadi accordion dan rapikan bullet Pernyataan Peserta.
- Tambahkan preloader awal landing dengan batas waktu, penanganan kegagalan aset dan reduced motion.
- Perbarui kartu tiket sporty minimalis dengan batch dan ringkasan jadwal pengambilan sesuai jalur. Unduhan PNG memakai piksel gambar yang sudah tampil, dengan penanganan kegagalan dan pemeriksaan QR.
- Sertakan perubahan tampilan peserta/ekspor, scan race pack, booth dan draf undangan yang sudah ada di workspace.


- Perluas pembatalan tiket valid ke peserta Umum melalui Detail Peserta admin. Aturan alasan, konfirmasi, larangan setelah pengambilan race pack, pengembalian kuota, audit dan perlindungan BIB tetap sama dengan Undangan.

- Jadikan Informasi Acara dan 10 FAQ panitia saat ini sebagai default instalasi/reset baru, termasuk durasi Umum 3 menit dan ukuran XS–5XL. Pengaturan khusus database yang sudah berjalan tetap dipertahankan.

- Ubah nama kategori menjadi Fun Run 5K dan Inclusive Walk 2K di aplikasi, master kategori, serta teks informasi publik, tanpa mengubah ID/BIB/QR.

- Masa berlaku undangan kelompok/pribadi otomatis mengikuti penutupan batch, termasuk saat jadwal diubah. Hapus input tanggal tersendiri dan siapkan migrasi penyesuaian tautan lama.

- Tambahkan dashboard petugas race pack dengan rekap jersey per ukuran, progres pengambilan, daftar/detail penerima, filter otomatis serta pencatatan akses detail. Login petugas menuju dashboard; scanner tetap terpisah.
- Sembunyikan pilihan Tiket lama dari filter validasi Peserta & Ekspor tanpa menghapus data.

- Tambahkan badge Dibatalkan pada daftar peserta dan filter Status pembatalan yang langsung memperbarui tabel serta hasil ekspor Excel.
- Ubah penanda jalur peserta pada kategori 5K/2K/Integrity Parade menjadi tipografi sporty dengan aksen lintasan. Sertakan laporan uji beban production 7 November 2026 beserta batas hasilnya.

- Admin dapat membatalkan pendaftaran Undangan melalui Detail Peserta, beserta pendamping dalam satu paket. Wajib alasan/konfirmasi, dilarang setelah pengambilan race pack tercatat, kuota kembali tersedia, tiket/QR dinonaktifkan, BIB dan audit dipertahankan.

- Tambahkan pratinjau BIB resmi 5K/2K pada Participant Benefits dengan galeri responsif empat/dua/satu kolom. Ubah label navbar landing menjadi Unduh Dokumen, tetap menuju /persuratan.

## v0.2.0 — 7 November 2026

- Navbar landing menjadi sticky dengan transisi panel saat scroll, aksen lintasan dan CTA mengikuti status pendaftaran. Area luar panel transparan saat scroll, tanpa tanggal, dengan teks menu desktop/dropdown 16 px. Perbaiki menu mobile, fokus keyboard dan offset anchor dengan tinggi header yang tetap.

- Stabilkan scroll landing mobile: hero memakai tinggi viewport kecil yang stabil, animasi masuk section tidak berulang saat scroll balik, dan parallax per-scroll dinonaktifkan pada perangkat sentuh sambil mempertahankan reveal.

- Samakan tinggi kartu detail peserta pada setiap baris desktop agar tepi bawahnya sejajar.

- Hilangkan No pada daftar dari detail peserta; sembunyikan Hubungan Peserta bila tidak memiliki pasangan peserta/pendamping.

- Kamera race pack juga tetap aktif setelah scan/konfirmasi, memakai pencegahan QR berulang dan penguncian selama request yang sama dengan photobooth.

- Scan operator photo booth langsung mengganti poster secara atomik, kamera tetap aktif, dan scan berulang/retry dicegah. Scanner fisik mode keyboard mendukung Enter/Tab, fokus otomatis dan input berulang tanpa klik tambahan.

- Ringankan landing dengan pratinjau rute responsif, video hero yang ditunda dan berhenti saat tidak terlihat, serta pekerjaan parallax hanya pada section yang bergerak. Aktifkan gzip CSS/JS dan cache aset build ber-hash pada Nginx; gambar rute resolusi penuh tetap tersedia lewat Perbesar peta.
- Sejajarkan judul, garis/ikon dan awal gambar pada tiga kolom Participant Benefits, termasuk saat judul medali membungkus. Mobile tetap satu kolom.
- Ubah Ringkasan menjadi dashboard dengan indikator peserta/validasi/kuota, jumlah jersey per ukuran dari tiket valid, progres race pack, dan tabel kapasitas batch. Pindahkan audit ke menu Log Sistem khusus admin dengan pagination 50 aktivitas per halaman.
- Tambahkan halaman Persuratan dengan tiga PDF resmi yang dapat dilihat/diunduh, tautan navigasi desktop/mobile/footer, serta surat orang tua resmi pada formulir peserta belum 17 tahun. Sertakan PDF publik pada build Docker.
- Perbaiki mixed content setelah deployment di belakang proxy: URL aset Vite dan redirect Laravel mengikuti HTTPS pada APP_URL untuk environment production. HTTP lokal tetap bekerja; daftar trusted proxy tidak diperluas. Perlu redeploy image, tanpa migration/reset database.

- Perkuat alat tes QR dengan percobaan gambar utuh pada ukuran asli/setengah setelah kegagalan detektor ZXing; simpan pola token regresi. Tidak mengubah QR, token, atau gambar tiket production.

### Penerapan

Deploy source dan bundle dari tag yang sama untuk app, worker, scheduler dan web. Tidak ada migration baru pada v0.2.0 dibanding main c50a59f; pertahankan environment serta volume database/upload privat. Hasil pemeriksaan dan batas QA dicatat pada rencana implementasi; kamera/scanner fisik dan Safari belum diuji.

## v0.1.0 — 6 November 2026

Versi awal yang dicatat di Git. Fitur di bawah telah dikembangkan sebelum riwayat Git dibuat; catatan ini tidak merekonstruksi commit historis.

### Fitur

- Landing page dengan video, countdown, kegiatan, race kit, gambar rute, timeline, FAQ dan identitas resmi acara.
- Pendaftaran Umum 5K dan Undangan, draf nomor khusus, alamat bertingkat, data pendamping serta surat wali untuk peserta belum 17 tahun.
- Validasi admin sebelum penerbitan tiket/QR, Cek Tiket menggunakan NIK, serta seri BIB Umum/Undangan/inklusif.
- Pengelolaan batch/kuota, instansi dan impor Excel dengan pratinjau, peserta/detail, serta ekspor Excel satu sheet.
- Scanner race pack dengan pencatatan wakil/catatan petugas dan photo booth dengan template monitor 5K serta 2K/Parade.
- Konfigurasi deployment Docker/Coolify untuk VPS Hostinger, worker dan scheduler.

### Pemeliharaan

- Hapus delapan turunan aset lama (678.702 byte) dan favicon scaffold kosong; pertahankan 28 aset publik aktif serta master lokal dan arsip terpisah.
- Tambahkan panduan kontribusi, pelaporan keamanan, template pull request dan workflow pemeriksaan otomatis.
- Kecualikan master desain, data operasional dan backup dari Git. Tes display tidak lagi memerlukan master di luar repository.
- Sesuaikan path halaman Inertia dengan folder Pages pada Linux dan environment pengujian CI; pemeriksaan komponen serta perlindungan production tetap berlaku.

### Batas rilis

Riwayat hasil pengujian dan batas verifikasi tersedia pada [rencana implementasi](docs/IMPLEMENTATION_PLAN.md). Rilis kode ini tidak menyatakan deployment VPS, load test production, restore backup, scanner/kamera atau monitor fisik sudah diverifikasi. Ikuti [panduan deployment](docs/DEPLOYMENT.md) sebelum menerima peserta sungguhan.
