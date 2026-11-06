# Catatan rilis

## Belum dirilis

- Perbaiki mixed content setelah deployment di belakang proxy: URL aset Vite dan redirect Laravel mengikuti HTTPS pada APP_URL untuk environment production. HTTP lokal tetap bekerja; daftar trusted proxy tidak diperluas. Perlu redeploy image, tanpa migration/reset database.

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
