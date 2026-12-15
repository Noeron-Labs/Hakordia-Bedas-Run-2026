# Panduan operasional panitia

[Indeks dokumentasi](START_HERE.md) · [Spesifikasi produk](PROJECT_BRIEF.md) · [Panduan deployment](DEPLOYMENT.md)

Panduan ini mengikuti fitur pada [rilis v0.3.0](../CHANGELOG.md#v030--15-desember-2026). Periksa [status deployment](DEPLOYMENT.md#sinkronisasi-v030--15-desember-2026) untuk mengetahui bagaimana rilis ini diterapkan.

## Akses dan peran

Masuk melalui `/masuk`. Gunakan akun masing-masing sesuai peran.

| Peran | Menu utama |
| --- | --- |
| Admin | Ringkasan, pengaturan acara, validasi, instansi, Peserta & Ekspor, akun petugas, dan Log Sistem. |
| Petugas Race Pack | Dashboard Race Pack dan pemindaian tiket untuk penyerahan perlengkapan. |
| Operator Photo Booth | Pemindaian tiket dan kontrol poster aktif pada booth yang dipilih. |

Peserta mengakses informasi, formulir, [Cek Tiket](https://hakordiabedasrun.bandungkab.go.id/cek-tiket), dan [persuratan](https://hakordiabedasrun.bandungkab.go.id/persuratan) dari website resmi.

## Siapkan pendaftaran

1. Di **Informasi Acara** dan **FAQ**, periksa kontak, ukuran jersey, serta waktu/lokasi pengambilan Race Pack untuk Umum dan Undangan secara terpisah.
2. Di **Pengaturan BIB**, periksa prefix yang sudah dipakai. Instalasi baru memakai `5` untuk Umum, `9` untuk Undangan, dan `7` untuk disabilitas serta pendamping. Prefix aktif terkunci setelah seri dipakai.
3. Di **Batch & Jadwal**, buat batch dengan jalur dan jadwal WIB yang sesuai. Di **Alokasi Kuota**, sediakan slot per kategori. Umum hanya menerima Fun Run 5K; Undangan dapat memakai 5K, Inclusive Walk 2K, dan Integrity Parade.
4. Periksa jadwal, kuota, dan status batch sebelum membukanya. Konfigurasikan akun petugas serta siapkan pembagian tautan Undangan.

| Tahap | Umum | Undangan |
| --- | --- | --- |
| Akses | Dari website publik. Antrean FIFO memanggil sesuai sisa kapasitas, dengan maksimal 40 izin formulir aktif saat antrean diaktifkan. | Melalui tautan kelompok atau tautan draf pribadi dari panitia. |
| Kuota | Reservasi awal menahan slot dengan waktu kedaluwarsa server. Durasi reservasi mengikuti pengaturan admin, default tiga menit. | Alur baru mengambil slot saat **Kirim Pendaftaran** dan tidak memakai timer pengisian. |
| Peserta | Satu peserta, instansi otomatis **Umum/Perorangan**. | Peserta utama dapat menyertakan satu pendamping hanya jika menyatakan disabilitas. Paket membutuhkan dua slot dan masing-masing NIK berbeda. |
| Hasil | Pengajuan menunggu validasi admin. | Pengajuan menunggu validasi admin; keputusan berlaku untuk seluruh paket. |

Pada hari acara **12 Desember 2026**, peserta yang belum berusia 17 tahun wajib melampirkan surat persetujuan orang tua/wali (PDF/JPG/PNG, maksimal 5 MB per orang). Formulir, tiket, dan penamaan instansi mengikuti [spesifikasi produk](PROJECT_BRIEF.md).

### Instansi dan tautan Undangan

- Kelola master melalui **Instansi** (`/admin/master-instansi`). Template impor `.xlsx` berisi satu kolom `nama_instansi`; periksa pratinjau sebelum konfirmasi. X/Escape menutup pratinjau, sedangkan **Batal Impor** membatalkannya. Instansi yang sudah dipakai dapat dinonaktifkan dan tetap muncul pada riwayat.
- Buat tautan kelompok melalui **Undangan** (`/admin/undangan-internal`) dengan batch, target instansi opsional, batas peserta, dan masa berlaku. Tautan kelompok memakai dua penggunaan bila peserta utama mendaftarkan satu pendamping.
- Buat tautan pribadi melalui **Peserta Undangan** (`/admin/undangan-peserta`) dengan batch, nama tanpa gelar, instansi, dan nomor urut BIB khusus opsional. Peserta dapat menyesuaikan nama sebelum mengirim; instansi tetap dikunci. Nomor khusus hanya untuk peserta utama.
- Salin tautan dan bagikan secara privat. **Ganti Tautan** mencabut URL lama. Tautan draf pribadi hanya dapat menghasilkan satu pengajuan atau paket; penolakan tidak membuka pengajuan ulang.

## Validasi, tiket, dan ekspor

1. Buka **Validasi Pendaftaran** (`/admin/validasi`), saring daftar bila perlu, lalu pilih **Lihat Data**. Untuk paket Undangan, periksa data utama dan pendamping dalam satu halaman.
2. Pilih **Valid & Terbitkan Tiket** atau **Tolak Pendaftaran**. Penolakan wajib menyertakan alasan. Pengajuan menunggu masih menahan kuota dan BIB; penolakan melepas kuota dan BIB otomatis yang belum terbit.
3. Peserta melihat status melalui **Cek Tiket** dengan NIK. Untuk paket penyandang disabilitas beserta pendamping, NIK utama dapat menampilkan kedua tiket setelah Valid; NIK pendamping hanya menampilkan tiket pendamping.

Contoh format nomor BIB: `M5 50001`. `M/F` mengikuti jenis kelamin; `5` untuk 5K dan `2` untuk 2K/Parade. Empat digit terakhir berbagi urutan unik per seri, sementara format lama yang sudah terbit tetap berlaku.

Di **Peserta & Ekspor** (`/admin/peserta`), filter daftar sebelum membuka **Lihat Detail** atau mengunduh Excel. Ekspor mengikuti seluruh hasil filter, memakai satu **Sheet1** dengan **30 kolom A–AD**, termasuk Golongan Darah. Riwayat penyakit, jawaban disabilitas, lampiran wali, dan token tiket tidak masuk ekspor. Akses detail dan ekspor tercatat pada audit admin.

Admin dapat membatalkan tiket Valid dari detail peserta dengan alasan dan konfirmasi. Paket dibatalkan bersama, kuota dikembalikan satu kali, QR dinonaktifkan, dan BIB terbit tetap tersimpan. Riwayat pengambilan Race Pack pada salah satu anggota, termasuk yang dikoreksi, memblokir pembatalan.

## Pengambilan Race Pack

| Mode | Cara memulai |
| --- | --- |
| Langsung | Buka **Scan Race Pack** (`/petugas/race-pack`) dan pindai QR/masukkan kode tiket dengan kamera, scanner HID, atau input manual. |
| HP dan laptop | Pada laptop, pilih **Buat Kode di Laptop**. Di HP, masuk dengan akun petugas yang sama pada sesi browser terpisah, lalu pilih **Mulai Pairing di HP**. Kode delapan digit berlaku lima menit. HP mengirim hasil pindai; laptop memeriksa dan mengonfirmasi atau melewatinya. |
| Dari daftar peserta | Admin memilih **Ambil Race Pack** pada tiket Valid yang belum diambil di **Peserta & Ekspor**. QR tidak perlu dimasukkan. |

1. Cocokkan nama, BIB, NIK, dan ukuran jersey pada hasil pemeriksaan. QR pendamping diproses terpisah.
2. Pilih **Diambil sendiri** atau **Pengambilan diwakilkan**. Untuk wakil isi nama lengkap dan nomor WhatsApp; catatan petugas bersifat opsional.
3. Setelah perlengkapan diserahkan, pilih **Perlengkapan Diserahkan — Konfirmasi**. Pemindaian saja belum mencatat penyerahan. Jika koneksi terputus setelah konfirmasi, periksa ulang status sebelum menyerahkan lagi.

Admin dapat mengoreksi pengambilan dengan alasan. Koreksi mengubah status menjadi **Belum diambil** dan menyimpan riwayat audit. Dashboard Race Pack menampilkan rekap kebutuhan jersey per jalur dan ukuran berdasarkan tiket Valid dan penyerahan aktif; gunakan filter batch/kategori untuk mempersempit rekap.

## Photo Booth

1. Admin menyiapkan booth di **Photo Booth** dan memberikan tautan display kepada perangkat monitor.
2. Operator memilih booth lalu memindai QR. Poster peserta langsung tampil pada monitor; pemindaian berikutnya mengganti poster aktif. Operator dapat menampilkan ulang poster atau kembali ke poster utama.
3. Gunakan kamera melalui HTTPS atau scanner USB/Bluetooth mode keyboard dengan akhiran **Enter** atau **Tab**. Pemindaian booth tidak mencatat pengambilan Race Pack.

Tautan display memberi akses pada siapa pun yang memilikinya. Admin dapat mengganti tautan untuk mencabut akses perangkat lama.

## Data pribadi

Lakukan validasi, ekspor, dan pemeriksaan Race Pack hanya melalui menu yang sesuai peran. Jangan menyalin NIK/QR, lampiran wali, atau kontak peserta ke issue, log, maupun tangkapan layar. Cek Tiket menggunakan NIK tanpa kode tambahan; siapa pun yang mengetahui NIK dapat melihat hasil tiket. Laporkan dugaan kebocoran melalui [kanal privat](../SECURITY.md).
