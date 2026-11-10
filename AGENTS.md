# HAKORDIA BEDAS RUN 2026 — instruksi pengembangan

## Mulai dari sini

- Baca `docs/PROJECT_BRIEF.md` dan `docs/IMPLEMENTATION_PLAN.md` sebelum mengubah aplikasi.
- Percakapan dan seluruh teks produk menggunakan bahasa Indonesia. Jelaskan hasil dan batas verifikasi secara singkat.
- Pengguna sudah menyetujui pembangunan website. Kerjakan bertahap sampai fitur yang diminta berfungsi; jangan berhenti pada mockup, scaffold, atau rencana saja.
- Jika pengguna meminta satu tahap tertentu, batasi pekerjaan pada tahap tersebut.
- Gunakan instruksi eksplisit pengguna terbaru jika berbeda dari dokumen ini. Perbarui dokumentasi ketika keputusan berubah.

## Arsitektur yang disepakati

- Monolith Laravel 13, PHP 8.4, React + TypeScript melalui Inertia.js, Tailwind CSS, PostgreSQL, dan Redis.
- Satu repositori, logika bisnis dan database bersama. Worker dan scheduler menggunakan kode/rilis aplikasi yang sama.
- Hosting tujuan: VPS Hostinger KVM 4, dikelola menggunakan Coolify dan Docker. Jangan mengganti tujuan deployment dengan Vercel, Sites, Supabase, atau platform lain tanpa instruksi pengguna.
- Jangan menambahkan backend Next.js, NestJS, Express, microservices, atau payment gateway.
- Konfirmasikan kompatibilitas versi paket melalui dokumentasi resmi sebelum instalasi; pilih versi stabil yang saling mendukung dan simpan lockfile.
- Mulai dengan Nginx + PHP-FPM, queue worker, dan scheduler. Tambahkan layanan hanya jika ada kebutuhan yang terbukti.

## Aset dan desain

- Aset resmi sudah berada pada root: `Asset/`, `Logo/`, `Maskot/`, `Mendali & Race Kit/`, serta `KEY VISUAL HAKORDA BEDAS RUN 2026.pdf`.
- Sejak repository cleaning 6 November 2026, master tersebut dipertahankan lokal/arsip panitia dan dikecualikan dari Git. Clone baru hanya membawa turunan publik aktif; aplikasi/pengujian tidak memerlukan master. Sebelum perubahan desain yang membutuhkan master, minta arsip pengelola bila belum tersedia. Turunan yang terbukti tidak terpakai boleh dihapus setelah pemeriksaan referensi literal/dinamis dan salinan pemulihan.
- Inspeksi visual key visual dan aset sebelum memilih warna, tipografi, dan komposisi. Jangan mengganti identitas acara dengan tema generik atau gambar stok.
- Pertahankan file asli. Salin/optimalkan turunan yang dibutuhkan ke direktori aset publik dengan nama aman untuk URL.
- Ada nama file logo yang mencantumkan 2027. Periksa isi visual; identitas website harus HAKORDIA BEDAS RUN 2026.
- Jangan menyalin semua aset resolusi besar ke bundle frontend. Gunakan turunan berukuran sesuai kebutuhan.
- Responsif, akses keyboard, label formulir terlihat, kontras memadai, pesan kesalahan dekat isian, dan dukungan reduced motion.

## Integritas data wajib

- PostgreSQL menjadi sumber kebenaran reservasi, kuota, tiket, nomor BIB, dan pengambilan race pack.
- Gunakan transaksi singkat, penguncian/pembaruan bersyarat yang tepat, serta unique constraint. Jangan hanya memeriksa kuota lalu menyimpan dalam operasi yang tidak dilindungi.
- Durasi reservasi Umum mengikuti pengaturan admin (default baru 3 menit sejak 9 November 2026) dan memakai waktu kedaluwarsa di database; jangan mempertahankan transaksi/koneksi terkunci selama durasi tersebut.
- Redis mendukung cache, rate limiting, dan queue. Kehilangan cache tidak boleh menerbitkan tiket tambahan atau merusak kuota.
- Retry, klik ganda, refresh, dan beberapa tab tidak boleh menghasilkan reservasi, pengajuan, tiket, BIB, atau pengambilan race pack ganda.
- Keputusan 4 November 2026: Umum/Undangan mengirim pengajuan untuk validasi admin. Pengajuan menunggu menahan kuota/BIB tanpa expiry; hanya keputusan Valid menerbitkan tiket/QR, Ditolak wajib alasan dan melepas kuota serta nomor otomatis yang belum terbit. Tidak ada perbaikan/pengajuan ulang peserta. Tiket lama tetap berlaku.
- Uji aturan concurrency menggunakan PostgreSQL yang sebenarnya, termasuk perebutan slot terakhir, BIB per jalur Umum/Undangan, serta pesanan BIB khusus versus penomoran otomatis. Aturan terbaru 6 November 2026: tampilan [M/F][5/2] + spasi + prefix seri + empat digit (2 untuk Inclusive Walk 2K dan Integrity Parade); angka dasar tetap unik bersama per seri, bukan diulang per gender/kategori; instansi Umum tetap Umum/Perorangan dan instansi Undangan dipilih dari master aktif melalui select yang dapat dicari (keputusan 5 November 2026), dengan snapshot nama pada reservasi/tiket dan kompatibilitas target teks lama. Pertahankan tiket serta hold lama berbasis instansi sesuai expiry asal. SQLite tidak cukup untuk membuktikan aturan ini.
- Keputusan 6 November 2026: tiga seri BIB dengan default Umum 5, Undangan 9, serta disabilitas dan pendamping bersama 7. Peserta utama Undangan yang menyatakan disabilitas dan seluruh pendamping memakai seri inclusive; utama yang tidak disabilitas tetap internal. Revisi 10 November 2026 membatasi pendamping baru hanya bagi utama penyandang disabilitas. Kuota/jalur pendaftaran tidak berubah. Nomor khusus draf dilindungi pada internal/inclusive sampai data menentukan seri akhir; hanya utama menerima nomor khusus. Prefix tersimpan kustom/yang sudah dipakai, hold/pengajuan/tiket lama dan QR tidak dimigrasikan massal. Prefix kelompok dapat dikenali dari BIB sesuai keputusan pengguna; jawaban disabilitas mentah tetap terenkripsi dan terbatas detail admin.
- Revisi 5 November 2026: pengisian Undangan tanpa batas durasi dan tanpa mengambil kuota sebelum Kirim Pendaftaran. Saat kirim, validasi jadwal/tautan/NIK/kuota serta klaim BIB dan pengajuan harus atomik; tidak boleh menyisakan hold aktif jika gagal. Nomor khusus tetap dipesan untuk draf. Umum tetap memakai reservasi sesuai pengaturan; default baru 3 menit sejak 9 November 2026, tanpa mengubah expiry reservasi lama.
- Keputusan 5 November 2026: draf peserta Undangan baru hanya meminta batch, nama tanpa gelar, instansi master, dan nomor urut BIB khusus opsional. Peserta memilih kategori dan mengisi data pribadi. Draf baru ditandai draft_data, bukan adanya draft_identity_id; NIK baru diikat saat pengajuan dikirim. Tautan pribadi maksimal satu paket pengajuan (peserta utama dan satu pendamping opsional), termasuk setelah ditolak; instansi dikunci server. Revisi 6 November 2026: nama admin hanya isian awal yang dapat diedit peserta; saat pengajuan berhasil nama akhir menggantikan invitations.name dan draft_data.name secara atomik, tanpa perbandingan nama atau persetujuan tambahan. Nama setelah kirim tetap final; pemeriksaan tanpa gelar dan konfirmasi inisial oleh peserta tetap berlaku. Pertahankan keterikatan NIK/kategori draf lama.
- Revisi 10 November 2026: pilihan membawa satu pendamping pada Undangan hanya muncul dan diperbolehkan bila peserta utama menyatakan disabilitas. Pendamping tetap opsional bagi penyandang disabilitas. Melepas centang disabilitas mengosongkan pilihan dan data pendamping. Server menolak paket baru dengan pendamping tanpa disabilitas sebelum menyimpan upload, mengambil kuota atau BIB. Paket pengajuan/tiket lama dan retry pengiriman yang sudah berhasil dipertahankan. Pendamping mengisi data lengkap/NIK berbeda, mengikuti batch/kategori/instansi utama, memakai satu slot serta nomor otomatis sendiri; BIB khusus hanya peserta utama. Pengiriman, keputusan admin dan penerbitan dua tiket/QR harus atomik. Tautan kelompok memakai dua penggunaan; draf pribadi otomatis mengizinkan dua hanya saat paket berhasil dikirim, tetap terikat satu peserta utama. Penolakan melepas keduanya tanpa pengajuan ulang. Disabilitas disimpan terenkripsi dan hanya tersedia pada detail admin; Cek Tiket dengan NIK utama menampilkan kedua tiket hanya bila utama menyatakan disabilitas dan membawa pendamping serta kedua tiket Valid. NIK pendamping tetap hanya membuka tiket sendiri; scanner memproses QR masing-masing.
- Master instansi Undangan dikelola di menu Instansi terpisah dari Pengaturan BIB. Impor Excel memakai pratinjau dan konfirmasi, normalisasi kapital/spasi serta unique constraint; jangan menggabungkan singkatan otomatis atau mengubah prefix/BIB berdasarkan instansi. Instansi terpakai hanya boleh dinonaktifkan, bukan dihapus.
- Keputusan 6 November 2026: pratinjau impor instansi berbentuk modal. X/Escape hanya menutup, Batal Impor menghapus pratinjau server sebelum konfirmasi. Pembatalan terikat admin/sesi dan idempoten; konfirmasi membaca ulang file di bawah lock yang sama agar tab/salinan lama tidak dapat mengimpor setelah dibatalkan. Impor yang sudah selesai tidak dibatalkan atau dihapus melalui tindakan ini.
- Keputusan 6 November 2026: peserta Umum/Undangan/pendamping yang belum 17 tahun pada hari acara 12 Desember 2026 wajib surat persetujuan orang tua/wali (PDF/JPG/PNG maksimal 5 MB per orang). Server menghitung ulang usia; tepat 17 tahun tidak wajib. Upload saat pengiriman akhir, paket atomik dan retry tanpa berkas ganda; file privat terenkripsi APP_KEY, metadata hanya pada private_data pengajuan, unduhan admin aktif teraudit. Jangan kirim lampiran/path ke tiket/QR/NIK lookup/daftar/Excel. Pengajuan/tiket lama tidak dimigrasikan. Volume privat bersama app/worker/scheduler wajib persisten; .dockerignore harus mengecualikannya. Cleanup hanya orphan berumur >24 jam, bukan berkas pengajuan valid/ditolak/menunggu.
- Pemeriksaan format NIK bukan verifikasi identitas resmi. Jangan mengklaim terhubung ke Dukcapil atau WhatsApp tanpa integrasi nyata.

## Privasi dan akses

- NIK, WhatsApp, alamat, tanggal lahir, kontak darurat, dan informasi kesehatan adalah data terbatas. Batasi data yang dikirim ke browser berdasarkan peran dan kebutuhan halaman.
- Simpan NIK terenkripsi; gunakan indeks pencocokan berbasis HMAC dengan kunci rahasia untuk keunikan. Jangan memakai hash polos NIK atau mencatat NIK di log.
- Simpan kredensial hanya dalam environment. Jangan commit `.env`, kunci aplikasi, database dump, atau data peserta asli.
- QR memakai token acak yang sulit ditebak, bukan NIK, BIB saja, atau ID berurutan. Token QR tidak membuka data sensitif melalui endpoint publik.
- Pengguna secara eksplisit menyetujui halaman Cek Tiket hanya dengan NIK, tanpa kode akses: siapa pun yang mengetahui NIK dapat melihat tiket/QR. Batasi percobaan dan verifikasi Turnstile server; jangan kirim NIK lewat URL/log atau tampilkan jawaban privat. Pengecualian ini tidak membuka data lengkap atau endpoint admin.
- Periksa autentikasi dan otorisasi di setiap operasi petugas/admin, termasuk ekspor dan endpoint scanner.
- Keputusan 6 November 2026: daftar Peserta & Ekspor hanya No, NIK lengkap, Nama, BIB, Jalur, Batch, Kategori, Instansi, Status Validasi, Status Race Pack serta aksi detail. NIK lengkap pada daftar ini secara eksplisit diminta pengguna, hanya admin aktif. Detail berada di /admin/detail-peserta/{id}; ekspor selalu satu Sheet1/29 kolom sesuai template panitia, tanpa pilihan mode. Tautan dan props daftar tidak boleh membawa kontak/alamat/kesehatan/token.
- Keputusan 6 November 2026: Validasi Pendaftaran memakai filter instansi master dan urutan Instansi A–Z/Z–A otomatis seperti Peserta & Ekspor. Detail di /admin/detail-validasi/{id} menampilkan semua input peserta dalam satu tabel berurutan tanpa pengelompokan; pasangan memakai kolom utama/pendamping. Data pribadi/kesehatan hanya untuk admin aktif dengan audit akses, tidak ikut props daftar. Pertahankan konteks filter/urutan/halaman setelah kembali atau memutuskan; keputusan paket tetap atomik, final dan idempoten.
- Jangan menyediakan akun admin dengan password tetap pada production. Sediakan perintah pembuatan admin dengan input rahasia.
- Data contoh hanya untuk development/testing dan diberi label jelas. Production mulai tanpa peserta atau klaim kuota fiktif.

- Keputusan 9 November 2026: informasi acara dan 10 FAQ saat ini menjadi default instalasi/reset baru melalui config/event_defaults.php (durasi Umum 3 menit, ukuran XS–5XL, race pack Umum 10 Desember dan Undangan 9 Desember 2026). Migrasi 000021 hanya mengganti baseline historis yang belum diubah; pengaturan/FAQ khusus atau yang sengaja dikosongkan tetap dipertahankan. Default tidak memuat akun, peserta, batch, kuota atau rahasia.

- Keputusan 9 November 2026: pembatalan tiket Valid oleh admin aktif berlaku bagi Umum maupun Undangan, wajib alasan/konfirmasi, mengembalikan kuota tepat sekali serta menonaktifkan tiket/QR. Paket utama/pendamping dibatalkan bersama. Riwayat race pack pada anggota mana pun, termasuk yang dikoreksi, memblokir pembatalan. BIB terbit tetap disimpan/tidak digunakan ulang; NIK lama tidak menerima pengajuan ulang.

## Workflow

- Root saat ini berisi aset/dokumentasi. Scaffold Laravel di direktori sementara bila installer membutuhkan direktori kosong, lalu gabungkan dengan hati-hati. Jangan menghapus atau menimpa aset/dokumen yang ada.
- Periksa kondisi proyek dan instruksi turunan sebelum bekerja. Gunakan implementasi paling kecil yang memenuhi kebutuhan; hindari abstraction, event bus, atau repository layer tanpa manfaat nyata.
- Jalankan test relevan, build frontend, dan browser QA desktop/mobile jika tersedia. Perbaiki kegagalan sebelum melanjutkan.
- Jangan menyebut concurrency, keamanan, atau deployment sudah terverifikasi jika belum diuji. Laporkan batas pemeriksaan secara spesifik.
- Siapkan deployment Docker/Coolify dan pandu konfigurasi environment. Gunakan akses yang secara eksplisit diberikan pengguna; jangan menebak kredensial VPS/domain.
- Update `docs/IMPLEMENTATION_PLAN.md` dengan tahap selesai, hasil pemeriksaan, dan pekerjaan tersisa agar sesi lain dapat melanjutkan.
