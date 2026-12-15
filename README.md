# HAKORDIA BEDAS RUN 2026

Website informasi dan pendaftaran tiket gratis milik Inspektorat Daerah Kabupaten Bandung. Laravel 13, PHP 8.4, React 19/TypeScript melalui Inertia 3, Tailwind 4, PostgreSQL 17, dan Redis 7. Deployment ditujukan ke Docker/Coolify di VPS Hostinger.

Domain production tujuan: **https://hakordiabedasrun.bandungkab.go.id**. Panduan perpindahan DNS, Coolify dan Turnstile tersedia di [Deployment](docs/DEPLOYMENT.md#perpindahan-domain-resmi--9-november-2026).

Pendaftaran Umum kini memakai antrean FIFO sebelum formulir, dengan batas awal 40 pengguna aktif dan 1 pengguna baru/detik. Hold yang sudah aktif tetap dapat dilanjutkan; Undangan terpisah. Siapkan state dengan `php artisan admission:prepare` setelah database/rilis siap. Lihat [penerapan antrean](docs/DEPLOYMENT.md#antrean-sebelum-formulir-umum--15-november-2026) dan [hasil pengujian](docs/ADMISSION_LOAD_TEST_2026-11-15.md); hasil ini bukan jaminan bebas downtime.

## Dokumentasi dan versioning

Versi terbaru: **v0.2.0** (7 November 2026). Rincian perubahan dan petunjuk penerapan tersedia pada [catatan rilis](CHANGELOG.md#v020--7-november-2026).

Repository: [Noeron-Labs/Hakordia-Bedas-Run-2026](https://github.com/Noeron-Labs/Hakordia-Bedas-Run-2026). Lihat [catatan rilis](CHANGELOG.md), [panduan kontribusi dan Git](CONTRIBUTING.md), serta [pelaporan keamanan](SECURITY.md). Sumber kebutuhan ada pada [brief](docs/PROJECT_BRIEF.md); konfigurasi produksi pada [panduan Docker/Coolify](docs/DEPLOYMENT.md).

Clone baru sudah menyertakan seluruh turunan aset yang dipakai aplikasi. Master desain disimpan lokal/arsip panitia dan dikecualikan dari Git; minta arsip kepada pengelola sebelum mengubah desain. Lihat [inventaris aset](docs/ASSETS_AND_VERSIONS.md). Kredensial, data peserta, upload privat dan backup tidak termasuk repository. Versi awal `v0.1.0` tidak menyatakan production sudah siap.

Halaman publik `/persuratan` menyediakan PDF resmi surat kuasa pengambilan race pack, persetujuan orang tua, dan pemberitahuan perlindungan data pribadi. Peserta dapat melihat di tab baru atau mengunduhnya melalui navigasi/footer. Salinan kosong berada di `public/documents/` dan ikut image Docker; unggahan surat peserta tetap privat.

Ringkasan admin menampilkan indikator pendaftaran, kebutuhan jersey per ukuran dari tiket valid (termasuk pendamping), progres race pack dan kapasitas batch. Gunakan Perbarui data untuk memuat angka terbaru. Audit berada pada menu Log Sistem (`/admin/log-sistem`), khusus admin aktif, dengan pagination 50 aktivitas per halaman.

## Format BIB

Tampilan BIB kini **M5 50001**, **F2 90001**, atau **M2 70001**: M/F mengikuti jenis kelamin, 5 = 5K, dan **2 = Inclusive Walk 2K serta Integrity Parade**. Prefix tetap diatur admin; urutan empat digit tetap bersama per seri BIB dan tidak diulang per gender/kategori. Nomor khusus Undangan tetap dipesan melalui draf sebagai angka dasar; kode ditambahkan otomatis setelah validasi admin.

Format sama dipakai tiket/PNG, Cek Tiket, petugas, display photo booth, pencarian dan ekspor Excel. Migration `2026_11_05_000011` menambahkan snapshot `bib_code`; angka BIB dasar dan token QR/akses tetap sama. Tiket lama yang memiliki gender tersimpan mendapat kode otomatis; yang tidak memiliki gender mempertahankan format lama. Jalankan migration setelah backup dengan APP_KEY yang sama. Keputusan 6 November 2026 memakai kode 2 juga untuk Integrity Parade. Migration `2026_11_06_000017_use_2k_bib_code_for_integrity_parade` mengganti snapshot Parade M1/F1 menjadi M2/F2, tanpa mengganti angka dasar atau token QR/akses. Migrasi lokal sudah diterapkan setelah backup terenkripsi; deployment lain menjalankan `php artisan migrate --force` setelah backup. Unduh ulang gambar tiket Parade lama bila masih menampilkan kode 1. Migrasi data ini tidak mengembalikan kode sementara melalui rollback.

Default tiga seri berlaku setelah migration `2026_11_06_000018_add_inclusive_bib_series`. Peserta utama Undangan yang mencentang disabilitas dan seluruh pendamping memakai **satu seri bersama**; utama tanpa disabilitas tetap memakai seri Undangan meskipun membawa pendamping. Setiap seri mempunyai urutan unik sendiri, lintas gender/kategori. Jalur dan kuota tetap Umum/Undangan. Nomor khusus draf dilindungi pada kedua kemungkinan seri sampai peserta mengirim data, sehingga otomatis melewati nomor yang dipesan; nomor khusus tidak diberikan kepada pendamping.

Migrasi lokal sudah diterapkan setelah backup terenkripsi. Default lama 52/53 hanya diperbarui bila belum dipakai dan belum dikustomisasi; prefix aktif/kustom serta nomor hold/pengajuan/tiket lama tetap. Database lokal sudah memakai Umum 53/Undangan 55 sehingga keduanya dipertahankan, dengan seri bersama baru 7. Instalasi baru memakai 5/9/7. Prefix dapat diatur admin sebelum seri digunakan; duplicate prefix ditolak. Lingkungan lain menjalankan `php artisan migrate --force` setelah backup. BIB membuat kelompok bersama dapat dikenali, tetapi tidak membedakan disabilitas dari pendamping; jawaban pribadi tetap terbatas admin.

## Validasi pendaftaran dan Cek Tiket

Pendaftaran **Umum dan Undangan** sekarang mengirim pengajuan; tiket/QR baru terbit setelah admin menyatakan **Valid**. Buka **Validasi Pendaftaran** (`/admin/validasi`), pilih **Lihat data**, periksa jawaban dan persetujuan peserta, lalu **Valid & Terbitkan Tiket** atau **Tolak Pendaftaran** dengan alasan wajib. Keputusan final tidak dapat dibalik melalui menu ini; peserta tidak memperoleh alur perbaikan atau pengajuan ulang.

Daftar validasi memuat 25 paket per halaman, dengan filter nama peserta/pendamping, hasil, jalur, batch/kategori, dan instansi dari master yang dapat dicari. Default **Belum diproses** dan **Pengajuan terlama**; pilih **Instansi A–Z/Z–A** untuk mengurutkan sebelum pagination. Urutan instansi mengikuti nama snapshot pendaftaran, lalu waktu pengajuan dan ID untuk hasil yang stabil. Nama memakai debounce 400 ms; select langsung memperbarui hasil dan kembali ke halaman pertama. Request daftar sebelumnya dibatalkan, URL diperbarui tanpa menambah riwayat setiap ketikan, serta detail/pagination dikunci saat hasil belum sesuai. Opsi instansi memakai debounce 300 ms dan 20 pilihan per pemuatan, sama seperti Peserta & Ekspor.

**Lihat Data** membuka `/admin/detail-validasi/{id}` dengan satu tabel berurutan berisi seluruh isian peserta dan persetujuan, termasuk NIK, kontak, alamat, kesehatan dan disabilitas. Untuk pasangan, tabel memiliki kolom peserta utama dan pendamping berdampingan. Data ini hanya tersedia bagi admin aktif dan akses detail dicatat dalam audit. Keputusan tetap berlaku atomik untuk satu paket. Kembali atau selesai memutuskan mempertahankan filter, urutan, dan halaman; bila halaman terakhir menjadi kosong, daftar kembali ke halaman terakhir yang masih tersedia. Tombol keputusan dan navigasi aplikasi dikunci saat mengirim; bila hasil tidak dapat dipastikan karena gangguan jaringan/server, gunakan **Periksa status** sebelum mencoba lagi.

Peserta membuka **Cek Tiket** (`/cek-tiket`) dan memasukkan NIK saja. Pesan menunggu tampil sampai keputusan; Valid menampilkan tiket/QR/unduhan, Ditolak menampilkan alasan. Tiket lama tetap bisa dicari. Pengguna menyetujui bahwa siapa pun yang mengetahui NIK dapat melihat tiket/QR; jawaban privat tetap tidak disertakan. Turnstile diverifikasi server dan percobaan dibatasi; jangan aktifkan bypass pada production.

Pengajuan menunggu tetap menahan kuota/BIB setelah waktu pengisian berakhir. Penolakan melepas kuota dan BIB otomatis belum terbit; nomor khusus Undangan tetap dipesan untuk admin. Pengurangan kuota/batas Undangan dan revisi draf memperhitungkan pengajuan menunggu. Klik ulang tidak menerbitkan tiket kedua.

Jalankan `php artisan migrate --force` sebelum memakai rilis ini, setelah backup. Migration `2026_11_04_000010` menambahkan tabel `submissions` tanpa mengubah tiket/BIB/QR lama. Jangan rollback skema setelah ada pengajuan. Admin perlu memeriksa FAQ yang sudah pernah diedit agar petunjuknya sesuai alur baru.

## Menjalankan lokal

Prasyarat: PHP **8.4** dengan PDO PostgreSQL, GD (FreeType/WebP), intl, mbstring; Composer 2; Node 22.12+; npm; Docker yang sedang berjalan. Pada komputer ini PHP 8.4 tersedia di `/opt/homebrew/opt/php@8.4/bin/php`; awali perintah PHP/Composer dengan `PATH=/opt/homebrew/opt/php@8.4/bin:$PATH` jika shell masih memakai 8.3.

```sh
cp .env.example .env
```

Isi `DB_PASSWORD` dengan nilai acak lokal dan `NIK_HMAC_KEY` dengan kunci acak minimal 32 karakter (misalnya hasil `openssl rand -hex 32`). Jangan masukkan kunci tersebut ke Git. Pertahankan kunci HMAC agar pencocokan identitas tidak berubah. Environment lokal yang dibuat sesi implementasi sudah berisi kunci acak dan tidak dilacak.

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

Buka `http://127.0.0.1:8000`. Akses panitia di `/masuk`. Perintah pembuatan admin meminta kata sandi secara tersembunyi. Tidak ada akun/password admin bawaan atau peserta contoh. Untuk pengembangan tampilan jalankan `npm run dev` pada terminal lain. Scheduler lokal: `php artisan schedule:work`; worker: `php artisan queue:work redis --tries=3`.

Login dengan email/kata sandi salah tetap berada di `/masuk` dengan pesan merah “Email atau kata sandi salah.” Email tetap terisi dan kata sandi dikosongkan untuk percobaan berikutnya. Akun nonaktif mendapat pesan penolakan yang sama. Validasi formulir login tidak bergantung pada Referer atau halaman sebelumnya.

Untuk mencoba pendaftaran **hanya di lokal**, atur `TURNSTILE_LOCAL_BYPASS=true`. Banner development tampil di formulir. Production mengabaikan bypass ini dan mensyaratkan kunci Turnstile, hostname, serta hasil verifikasi server dengan action `registration`.

### Menyalakan kembali setelah restart

Buka Docker Desktop dan tunggu engine siap, lalu jalankan dari root proyek:

```sh
docker compose -f compose.dev.yaml up -d --wait
PATH=/opt/homebrew/opt/php@8.4/bin:$PATH php artisan serve --host=127.0.0.1 --port=8000
```

`php artisan serve` hanya menyalakan Laravel. PostgreSQL lokal (`127.0.0.1:55432`) dan Redis (`127.0.0.1:56379`) juga harus hidup. Perintah startup ini memakai data yang sudah ada; tidak perlu menjalankan ulang `key:generate`, membuat admin, atau reset database. Aset hasil build sebelumnya tetap dapat dipakai.

Gunakan `compose.dev.yaml` untuk alur ini. `compose.yaml` menjalankan stack production yang database/Redis-nya hanya dapat diakses dari jaringan container. Project development bernama `hakordia-bedas-dev` agar tidak berbenturan dengan stack production; nama volume development lama dipertahankan untuk menjaga data. Compose dapat memperingatkan bahwa volume dibuat oleh project lama; volume tetap dipakai, bukan dikosongkan. Layanan development memakai `restart: unless-stopped`; setelah dihentikan secara manual, nyalakan kembali dengan perintah di atas.

Jika muncul 500, periksa `docker compose -f compose.dev.yaml ps` dan log `storage/logs/laravel.log`. `Connection refused` pada port 55432 berarti koneksi PostgreSQL lokal belum tersedia. Jangan memakai `down -v` atau `database:reset` sebagai perbaikan koneksi karena keduanya dapat menghapus data.

## Reset database dan membuat admin

```sh
php artisan database:reset
php artisan create:admin
```

`database:reset` menampilkan nama database/environment dan meminta konfirmasi (default Tidak), lalu menghapus seluruh tabel dan menjalankan ulang migration. Semua akun, peserta, tiket, BIB, reservasi, kuota, serta pengaturan operasional hilang. Buat backup terlebih dahulu bila data masih diperlukan; jangan jalankan saat pendaftaran/worker aktif. Tanpa interaksi (`--no-interaction`) reset dibatalkan. Database kembali berisi konfigurasi awal, tiga kategori, dan dua jenis peserta; tidak ada akun/password atau peserta contoh. File `.env`, kunci, aset, dan backup di filesystem tidak dihapus. Informasi Acara dan 10 FAQ memakai salinan pengaturan panitia 9 November 2026 di `config/event_defaults.php`: durasi Umum 3 menit, ukuran XS–5XL, jadwal race pack Umum 10 Desember dan Undangan 9 Desember 2026. Migrasi 000021 hanya memperbarui default historis yang belum diedit; pengaturan khusus pada database yang sudah berjalan tetap dipertahankan.

`create:admin` meminta nama, email unik, dan kata sandi tersembunyi minimal 12 karakter yang mengandung huruf dan angka. Akun dibuat aktif dengan peran admin. Command lama `app:create-admin` tetap tersedia sebagai alias. Jika menggunakan Docker, jalankan melalui terminal interaktif container aplikasi, misalnya `docker compose exec app php artisan create:admin`.

## Pengaturan operasional

1. Masuk sebagai admin, buka `/panel`. Seluruh menu pengaturan berada di sidebar dan memiliki URL sendiri, misalnya `/admin/instansi`, `/admin/batch`, dan `/admin/informasi`. Memuat ulang halaman mempertahankan menu yang sedang dibuka.
2. Atur ukuran kaos, informasi acara, kontak, serta jadwal/lokasi race pack **jalur Umum dan jalur Undangan** secara terpisah di `/admin/informasi`. Jadwal lama tetap menjadi jadwal Umum; isi jadwal Undangan pada kolom baru. Timeline dan tiket mengikuti pengaturan jalurnya; jadwal Undangan kosong tidak menyalin jadwal Umum.
3. Buka **Pengaturan BIB** (`/admin/instansi`) dan atur tiga prefix: **Umum `5`, Undangan `9`, Disabilitas & Pendamping `7`** sebagai default instalasi baru, dengan urutan empat digit `0001–9999`. Prefix dikunci setelah pesanan nomor atau reservasi; BIB lama tetap berlaku. Master instansi Undangan dikelola terpisah melalui menu Instansi; prefix mengikuti kelompok peserta, bukan instansi.
4. Buka **Batch & Jadwal**, pilih tab **Batch Umum** atau **Batch Undangan**, lalu buat batch draf dengan jadwal **WIB** masing-masing. Buat alokasi sesuai jalur: Umum hanya 5K; Undangan dapat 5K/2K/Parade. Batch lama campuran tetap ditandai sebagai batch lama dan tidak dipecah otomatis.
5. Ubah batch ke Terjadwal/Dibuka. Jadwal tetap divalidasi server. Penutupan normal tidak membatalkan hold yang masih berlaku.
6. Buat akun petugas race pack/operator booth sesuai peran. Menu Photo Booth pada `/admin/photo-booth` mengatur booth/display; menu Operator Photo Booth memindai dan langsung menampilkan peserta pada monitor booth pilihan. Admin dapat mengganti tautan display untuk mencabut akses perangkat lama.

Pada **Operator Photo Booth**, pilih booth lalu pindai QR. Peserta langsung menjadi poster aktif; monitor memperbarui melalui polling sekitar satu detik. Scan berikutnya mengganti peserta sebelumnya. Kamera yang diaktifkan tetap menyala sampai dihentikan atau meninggalkan halaman; jauhkan QR setelah terbaca sebelum scan berikutnya. Tampilkan Ulang/Poster Utama tetap tersedia, dan antrean lama masih dapat diproses. Scan tidak mengubah pengambilan race pack.

Scanner USB/Bluetooth memakai **mode keyboard (HID)** dengan akhiran **Enter atau Tab**, mengirim kode QR tiket 64 karakter. Input siap fokus, dikosongkan setelah scan dan difokuskan kembali sesudah respons. Scanner juga dikenali saat fokus berada di luar isian; tidak mengambil ketikan pada isian lain. Tunggu indikator pemrosesan selesai sebelum scan berikutnya. Bila koneksi gagal, pindai ulang tiket yang sama untuk memastikan status; retry tidak menggandakan riwayat atau mengganti poster peserta berikutnya. Kamera race pack juga tetap menyala setelah membaca tiket atau konfirmasi. Jauhkan QR setelah terbaca dan selesaikan pengambilan sebelum scan peserta berikutnya; scan saja tetap tidak mencatat penyerahan. Kamera berhenti melalui Hentikan Kamera atau saat meninggalkan halaman.

Display photo booth otomatis memilih template BIB resmi: `BIB MONITOR 5K NEW.png` untuk 5K dan `BIB MONITOR 2K NEW.png` untuk 2K serta Integrity Parade. Nama/BIB aktual tampil pada bidang tengah, dengan ukuran nama menyesuaikan ruang; logo dan gambar tetap utuh. Muat ulang halaman display yang sudah terbuka setelah memperbarui aplikasi; jika memakai image Docker, build ulang rilis. Revisi template ini tidak membutuhkan migrasi database.

Setelah simpan/hapus atau validasi gagal, formulir kembali ke halaman menu terkait. Sidebar menandai halaman aktif; pada layar kecil buka tombol Menu Panitia untuk menampilkan navigasi.

FAQ memiliki menu sendiri di **FAQ** (`/admin/faq`). Semua pertanyaan dan jawaban, termasuk lima FAQ bawaan, dapat diubah, ditambah, dan dihapus. Tekan **Simpan FAQ** untuk menerapkan seluruh perubahan ke beranda; menghapus semua baris lalu menyimpan membuat daftar kosong tanpa memunculkan kembali FAQ bawaan. FAQ tambahan lama dipertahankan saat migration. Penyimpanan Informasi Acara tidak mengubah FAQ, dan penyimpanan FAQ tidak mengubah pengaturan acara lainnya.

Pada **Peserta & Ekspor**, daftar tetap memuat pengajuan Menunggu/Valid/Ditolak dan tiket lama, 30 peserta per halaman. Tabel hanya menampilkan **No, NIK lengkap, Nama, Nomor BIB, Jalur, Batch, Kategori, Instansi, Status Validasi, Status Race Pack**, lalu kolom Aksi dengan tombol **Lihat Detail**. Nomor urut berlanjut antarhalaman. Filter otomatis hanya nama/BIB, instansi, jalur, batch, kategori, status validasi dan status race pack. Tidak ada Filter lanjutan, tombol Terapkan filter, pemilih kolom atau checkbox mode ekspor. Seluruh akses hanya untuk admin aktif dan respons tidak disimpan dalam cache.


Pencarian nama/BIB menunggu **400 ms** setelah ketikan terakhir; memilih select langsung memuat hasil terbaru dan kembali ke halaman 1. Perubahan membatalkan request filter lama; reset membatalkan timer dan mengirim satu request, termasuk bila tombol ditekan berulang saat request sama berjalan. Hanya data tabel/filter/instansi terpilih diperbarui melalui partial reload; opsi batch/kategori dipakai kembali. Selama debounce/request/gagal pembaruan, ekspor dan pagination dinonaktifkan agar tidak memakai hasil yang belum sesuai. Kegagalan menampilkan Coba lagi. URL filter memakai replace, dan kembali dari detail/history memulihkan pilihan tanpa request pencarian tambahan.

Filter **Instansi** memakai select pencarian dari master admin, dengan pilihan Semua instansi. Daftar dimuat saat mulai dicari, jeda **300 ms**, 20 opsi per halaman melalui endpoint admin `/admin/master-instansi/pilihan`; pencarian lama dibatalkan. Instansi aktif tersedia, instansi nonaktif tersedia jika telah terpakai pada pengajuan/tiket dan diberi label Nonaktif. Pilihan tetap **Umum/Perorangan** memakai penanda `public` untuk peserta jalur Umum yang memang tidak menyimpan ID master; Undangan menggunakan ID instansi. Pencarian pilihan tidak mengubah filter tabel sampai pilihan dipilih. Nama snapshot pada tiket tetap dipertahankan. Parameter filter lanjutan lama diabaikan dan tidak diteruskan ke pagination/ekspor/detail.

**Lihat Detail** membuka halaman `/admin/detail-peserta/{id}`. Halaman berisi 29 isian sesuai template panitia, dikelompokkan menjadi Identitas, Kontak & Alamat, Pendaftaran, Hubungan Peserta, Validasi & Tiket, serta Race Pack. Tombol kembali membawa filter dan halaman daftar sebelumnya. URL memakai ID pengajuan/tiket; tidak membawa NIK. No pada daftar mengikuti konteks tautan dan ditampilkan kosong bila halaman dibuka langsung. Akses detail tercatat dalam audit. Endpoint JSON detail lama dipertahankan untuk kompatibilitas; data kesehatan tetap tersedia melalui akses admin sebelumnya/validasi, tidak ikut halaman template atau ekspor.

**Ekspor Excel (.xlsx)** memakai satu format lengkap sesuai contoh panitia: **satu Sheet1, 29 kolom A–AC**, judul pada baris 1–3 (merge A–D), baris 4 kosong, header hijau `274E13` pada baris 5 dan data mulai baris 6. Nama/urutan kolom, lebar, font Aptos Narrow/Arial, border hitam, perataan, tinggi baris 15,75 dan orientasi landscape mengikuti contoh. Tidak ada header kelompok, footer tambahan, freeze pane atau autofilter tambahan. Waktu ekspor/jumlah peserta diperbarui otomatis, seluruh hasil filter diekspor melampaui pagination, data kosong menghasilkan header tanpa peserta fiktif. NIK/BIB/telepon ditulis sebagai teks literal agar digit/nol awal utuh dan tidak menjadi formula; tanggal lahir berupa sel tanggal `dd/mm/yyyy`. Nama/WA wakil kosong bila diambil sendiri, catatan tetap tersedia untuk kedua metode. Data contoh template tidak disalin atau disimpan dalam repositori. Ekspor tercatat sebagai `participants.exported` / `xlsx:lengkap`.

Pengajuan tanpa tiket menampilkan BIB sebagai Dipesan bila nomor masih ditahan, atau Belum terbit; pengajuan ditolak tidak diberi BIB pengganti. Pengambilan yang dikoreksi kembali Belum diambil, dengan waktu/petugas/alasan koreksi tetap tersedia. Keterangan waktu pengambilan terakhir dipertahankan sebagai riwayat. Revisi pengambilan diwakilkan berikut menambahkan skema penerima tanpa mengubah penerbitan tiket.

Pada **Pengambilan Race Pack**, pindai QR lalu pilih **Diambil sendiri** atau **Pengambilan diwakilkan**. Untuk wakil, isi **Nama Lengkap Wakil** dan **Nomor WhatsApp Wakil** (keduanya wajib). **Catatan Petugas** opsional tersedia untuk kedua metode; nilainya tetap saat berpindah metode. Konfirmasikan setelah perlengkapan diserahkan. Scan saja tidak mencatat pengambilan. Scan/konfirmasi ulang menampilkan penerima pertama tanpa menimpanya; QR pendamping tetap diproses terpisah. Hanya admin dapat membatalkan catatan dengan alasan sebelum konfirmasi ulang.

Data wakil, catatan kedua metode dan snapshot koreksi disimpan terenkripsi. Status race pack tersedia di daftar; metode/nama wakil/catatan tersedia di halaman detail dan Excel satu sheet; **WhatsApp wakil hanya tersedia untuk petugas race pack, detail admin dan Excel template lengkap**. Pengambilan lama berlabel **Metode belum tercatat**. Migrasi `2026_11_06_000015_add_pickup_representatives` dan `2026_11_06_000016_add_pickup_staff_notes` harus dijalankan saat rilis; migrasi tidak mengubah catatan pengambilan lama. Bila koneksi gagal setelah konfirmasi, pindai ulang untuk memeriksa status sebelum menyerahkan perlengkapan lagi.


Ekspor Excel memerlukan ekstensi PHP ZIP/XML dan PhpSpreadsheet dari lockfile. Setelah memperbarui source jalankan `composer install`; jika memakai Docker, build ulang image app/web dari Dockerfile terbaru yang sudah memasang ZIP.

Jenis peserta tetap hanya **Umum** dan **Undangan**. Umum hanya mendaftar **Fun Run 5K**, dengan instansi otomatis **Umum/Perorangan**. Undangan tetap mendukung 5K, 2K, serta Integrity Parade melalui tautan khusus panitia. Admin mengatur status aktif dan kuota per batch/jenis/kategori. Alokasi Umum 2K/Parade lama hanya menjadi riwayat; hold aktif tetap dapat selesai sampai expiry semula. Tiket, BIB, dan QR lama tetap berlaku. Pembatalan Umum dan Undangan tersedia khusus admin melalui Detail Peserta, mengembalikan kuota peserta/paket dan mempertahankan BIB terbit. Alasan dan konfirmasi wajib; NIK peserta yang dibatalkan tetap tidak dapat dipakai mendaftar ulang. Riwayat pengambilan race pack pada salah satu anggota memblokir pembatalan.

Formulir Umum hanya meminta pilihan batch 5K; instansi selalu **Umum/Perorangan**. Formulir Undangan menggunakan **select Instansi yang dapat dicari**, dengan pilihan dari master aktif dan pemuatan bertahap. Instansi tujuan dari tautan/draf dikunci oleh server. Semua instansi Undangan berbagi prefix dan urutan yang sama; pergantian instansi tidak memulai penomoran baru.

Upgrade dengan `php artisan migrate` sebelum memakai source terbaru. Migration `2026_11_03_000008` menambah seri/klaim BIB dan data draf; `2026_11_03_000009` memberi jalur pada batch lama yang hanya dipakai satu jalur. Kolom dan data lama dipertahankan. Pengaturan instansi bawaan dari migration sebelumnya tidak lagi mengendalikan pendaftaran baru. Hold lama dapat selesai dengan aturan asal; tiket/BIB/QR lama tidak dinomori ulang.

Kolom **Nama lengkap tanpa gelar** berlaku untuk Umum dan Undangan. Gelar umum di awal/akhir nama (termasuk variasi `Skom`, `S.Kom`, `M.Kom`, dan `Ph.D`) diperiksa di browser dan server. Peserta dapat memilih **Gunakan nama ini** setelah memeriksa saran; nama tidak dibersihkan otomatis. Awalan `H.` meminta peserta menghapusnya bila gelar atau mencentang konfirmasi bila benar inisial nama asli. Mengubah nama membatalkan konfirmasi sebelumnya. Ringkasan menegaskan nama yang akan tercetak pada tiket dan poster. Daftar pola bukan verifikasi identitas dan tidak mencakup semua gelar; nama tunggal, aksen, apostrof, dan tanda hubung tetap diperbolehkan. Tiket/data peserta lama tidak diubah.

## Pendaftaran Undangan

1. Siapkan batch dan alokasi **Undangan** untuk ketiga kategori yang hendak dibuka pada Alokasi Kuota. Gunakan batch Undangan; jadwalnya terpisah dari batch Umum.
2. Buka menu **Undangan** (`/admin/undangan-internal`) → Tambah Undangan. Isi nama, satu batch, pilih instansi tujuan opsional dari master aktif, maksimal peserta, masa berlaku WIB, dan status aktif.
3. Simpan dan salin tautan rahasia yang tampil. Tombol **Salin Tautan** pada setiap baris dapat digunakan kembali setelah refresh/login ulang, khusus admin aktif. Token disimpan terenkripsi dan dibaca hanya saat diminta admin. Undangan lama yang hanya menyimpan hash perlu **Ganti Tautan** sekali untuk mengaktifkan salin ulang; tautan lama akan berhenti menerima reservasi baru. Bagikan sendiri kepada penerima.
4. Peserta membuka tautan, lalu diarahkan ke `/daftar-undangan`. Sebelum batch dibuka muncul countdown. Setelah buka peserta memilih 5K/2K/Parade, mengisi NIK/WhatsApp, lalu menekan **Lanjutkan Isi Data** untuk melengkapi formulir tanpa countdown pengisian. Kuota baru diambil saat **Kirim Pendaftaran**. Instansi dikunci jika ditetapkan pada Undangan.

Batas penggunaan dihitung dari **tiket terbit + pengajuan menunggu validasi + reservasi aktif**, lintas ketiga kategori. Keduanya juga memakai kuota alokasi; batas Undangan tidak menambah kuota atau menjamin kursi. Satu NIK tetap hanya satu tiket lintas Umum/Undangan. BIB memakai satu urutan Undangan lintas instansi, dan QR berlaku untuk race pack serta booth.

Nonaktif, kedaluwarsa, atau ganti tautan menghentikan pengajuan Undangan baru. Hold dari alur lama masih dapat dikonfirmasi melalui endpoint lama sampai expiry tanpa perpanjangan; tiket terbit tetap berlaku. Pembatalan/expiry hold mengembalikan kapasitas. Batas tidak dapat diturunkan di bawah tiket + pengajuan menunggu + hold aktif, dan batch/instansi dikunci setelah pernah dipakai. Daftar admin menampilkan batas, terbit, ditahan, sisa batas, dan status. Tautan bisa diteruskan oleh penerima; ini bukan verifikasi identitas dan belum mencakup pengiriman otomatis.

Upgrade source lama dengan `php artisan migrate` sebelum memakai fitur. Migration `2026_11_01_000004` menambah metadata Undangan dan referensi pada reservasi tanpa mengubah data peserta/BIB/QR lama. Undangan lama yang belum dikonfigurasi tetap nonaktif. Jangan rollback migration ini setelah digunakan karena referensi Undangan akan hilang; pertahankan skema dan ikuti panduan backup/rollback deployment.

Migration `2026_11_01_000005` menambah kolom token terenkripsi yang nullable, tanpa mengganti tautan/data lama. Token baru atau hasil Ganti Tautan dapat disalin ulang. Hash lama tidak dapat dikembalikan menjadi token; perubahan ini tidak mencabut tautan lama otomatis. Pertahankan `APP_KEY` agar token terenkripsi tetap dapat dibaca.

## Disabilitas dan pendamping Undangan

Formulir Undangan memiliki checkbox opsional **Saya penyandang disabilitas**. Setelah dicentang, tampil pilihan opsional **Saya membawa satu pendamping**. Penyandang disabilitas tetap bisa mendaftar sendiri. Melepas centang disabilitas mengosongkan pilihan dan seluruh isian/lampiran pendamping; server menolak paket baru dengan pendamping tanpa disabilitas. Memilih pendamping membuka data lengkap dengan NIK sendiri yang berbeda dan belum terdaftar. Batch/kategori/instansi mengikuti peserta utama; nomor WhatsApp boleh sama. Periksa ringkasan keduanya dan centang persetujuan peserta serta pendamping sebelum mengirim. Pengisian tetap tanpa timer; Umum tetap satu peserta.

Pasangan membutuhkan **dua slot** dan **dua penggunaan Undangan kelompok**. Atur batas kelompok agar cukup; tidak ada penambahan kuota otomatis. Untuk tautan draf pribadi, sistem otomatis mengizinkan dua peserta hanya saat paket berhasil dikirim, tetap satu peserta utama dan satu pendamping. BIB khusus hanya milik utama, pendamping mendapat nomor otomatis. Kekurangan kuota/nomor atau kesalahan salah satu data membatalkan pengiriman keduanya.

Di **Validasi Pendaftaran**, pasangan tampil satu baris. **Lihat data** menampilkan kedua data dan status disabilitas terbatas admin. Valid/Ditolak berlaku untuk keduanya sekaligus; setelah Valid bukti kirim menampilkan **dua tiket/QR**. Jika peserta utama menyatakan disabilitas dan membawa pendamping, Cek Tiket melalui **NIK peserta utama** langsung menampilkan dua kartu tiket/QR beserta tombol unduh masing-masing setelah keduanya Valid. Pencarian dengan NIK pendamping tetap hanya menampilkan tiket pendamping; peserta lain tetap satu tiket. Mengetahui NIK utama pada kondisi ini berarti dapat membuka kedua tiket. Race pack/booth memindai masing-masing QR; pemindaian utama tidak mencatat pendamping otomatis. Tidak ada perbaikan/pengajuan ulang setelah dikirim.

Rilis ini memerlukan migration `2026_11_05_000013_link_companion_reservations` setelah backup: `php artisan migrate --force`. Migrasi lokal sudah diterapkan tanpa reset/data contoh; lingkungan lain perlu menjalankannya bersama source dan bundle terbaru. Jangan kembali ke aplikasi lama yang belum memahami paket setelah fitur dipakai.

## Input peserta Undangan dan BIB khusus

1. Buka **Peserta Undangan** (`/admin/undangan-peserta`) → **Tambah Peserta Undangan**.
2. Isi hanya **Batch Undangan, Nama lengkap tanpa gelar, Instansi**, dan **Nomor urut BIB khusus** (opsional). Instansi memakai select master aktif. Contoh urutan `1` memesan nomor khusus `90001` pada seri Undangan atau `70001` pada seri bersama (dengan prefix default); prefix akhir mengikuti data peserta. Kosong berarti otomatis. Masa berlaku tautan mengikuti penutupan batch. Batch harus memiliki alokasi Undangan; kategori dipilih peserta.
3. Tekan **Simpan Draf & Pesanan BIB**, lalu **Salin Tautan** dan bagikan pribadi secara manual. Tidak ada pengiriman WhatsApp/email otomatis. Refresh tidak menghilangkan kemampuan salin ulang.
4. Peserta membuka tautan, memilih kategori dalam batch, mengisi NIK/WhatsApp, lalu melengkapi seluruh data pribadi tanpa batas durasi. Tahap ini belum mengambil kuota. Nama dari admin menjadi isian awal yang dapat diedit peserta; instansi tetap ditentukan panitia. Saat pengajuan berhasil dikirim, nama akhir langsung menggantikan nama pada draf admin dan digunakan pada tiket/ekspor/photo booth, tanpa perbandingan nama atau persetujuan tambahan. Nama tetap wajib tanpa gelar. Jika kiriman gagal, perubahan nama belum disimpan. Peserta menyetujui pernyataan dan mengirim pengajuan untuk validasi admin. Tiket baru terbit setelah Valid; contoh Perempuan kategori 2K dengan urutan 1 menjadi `F2 530001`. Draf belum mengambil kuota; pesanan BIB hanya menahan nomor.
5. Nomor yang dipesan dilewati nomor otomatis. Expiry/cancel hold mempertahankan pesanan khusus untuk draf, sedangkan nomor otomatis yang belum terbit dilepas. Expiry tautan sendiri tidak melepas pesanan; gunakan **Batalkan Draf** jika nomor tidak diperlukan.
6. **Ubah** tersedia sebelum pengajuan dikirim dan saat tidak ada hold aktif/tiket. Revisi mencabut tautan lama; salin dan bagikan ulang tautan terbaru. Hold kedaluwarsa/batal dapat dicoba ulang dan tidak melepas pesanan BIB khusus. Saat pengajuan dikirim, tautan terikat NIK peserta utama dan tidak dapat digunakan untuk paket lain, termasuk setelah Ditolak; satu pendamping hanya dapat disertakan pada pengiriman awal. **Batalkan Draf** dapat melepas pesanan khusus sesudah penolakan, tanpa mengizinkan pengajuan ulang.

Snapshot nama instansi tampil pada daftar/ekspor Excel; **Cari instansi** mencari nama baru maupun riwayat lama. Filter **Instansi lama** hanya untuk referensi master lama. Endpoint Ubah hanya mengirim metadata nama/batch/instansi/nomor, tanpa data pribadi; akses dicatat dalam audit. Draf lama tetap mempertahankan keterikatan NIK/kategori dan isian terenkripsi lainnya; nama mengikuti nama akhir yang berhasil dikirim peserta. Data pengajuan lengkap tetap diperiksa admin melalui Validasi Pendaftaran sesuai hak akses.

## Beranda kegiatan

Beranda mengalir dengan smooth scrolling melalui hero + countdown, timeline kegiatan, 5K, 2K, Parade, race kit, panduan, dan FAQ. Tidak ada snap, navigasi titik, atau tombol pergantian slide. Gambar berasal dari aset resmi; slogan/pengantar panjang diringkas. Hero memakai video dokumentasi pilihan pengguna yang disajikan lokal dari public/assets/hero-event.mp4 (sekitar 5,8 MB), dengan overlay hijau gelap, logo terpusat dan countdown besar. Video berulang tanpa suara; kontrol Jeda/Putar dihapus sesuai konfirmasi pengguna. Poster hero-poster.webp tampil saat menunggu/gagal memuat atau autoplay diblokir. Reduced motion menampilkan poster tanpa memuat video otomatis. Tidak menggunakan iframe Google Drive untuk pemutaran publik. Desain jersey 5K/2K dapat diganti melalui tombol pada galeri. Judul Jersey Resmi, Medali Finisher dan Goodie Bag tampil besar dan rata tengah di atas gambar, satu baris bila ruang cukup serta membungkus alami bila sempit, memakai tipografi kapital miring dan aksen hijau/kuning. Medali memakai desain lengkap beserta tali dari MENDALI FULL.png melalui turunan ringan medal-full.webp; desktop tiga kolom, mobile satu kolom. FAQ, kontak, pengumuman, dan informasi race pack tetap mengikuti pengaturan admin.

Animasi masuk bertahap pada judul, benefit, galeri, panduan, dan FAQ dilengkapi parallax ornamen serta gambar, memakai Intersection Observer tanpa dependensi tambahan. Tinggi kegiatan mengikuti isi; preferensi reduced motion mematikan animasi. Hero gabungan countdown + navbar mengisi viewport, sementara konten panjang/zoom besar boleh memanjangkan section agar tetap terbaca. Sumber aset dan hasil QA tercatat di `docs/ASSETS_AND_VERSIONS.md` dan `docs/IMPLEMENTATION_PLAN.md`.

## Peta rute kegiatan

Section **Rute Kegiatan** memakai gambar lokal resmi. Pilihan **Fun Run 5K** menampilkan `/assets/rute-layout-5k.webp`, sedangkan **INCLUSIVE WALK 2K & INTEGRITY PARADE** memakai `/assets/rute-layout-2k.webp`. Tombol Lihat rute pada kegiatan memilih kategori yang sesuai sebelum menuju `/#rute`.

Gambar tampil utuh sesuai lebar layar dan rasio asli, tanpa crop. Di mobile, pilihan tersusun vertikal; ketuk gambar atau **Perbesar peta** untuk membuka resolusi penuh di tab baru dan memperbesar detail melalui browser. Path gambar terpusat di `resources/js/lib/eventRoutes.ts`; file asli yang dipilih pengguna dipertahankan. Landing tidak memuat iframe/layanan peta eksternal.

## Countdown pembukaan pendaftaran

Countdown pembukaan berada di dalam hero, berupa empat kotak besar di bawah logo terpusat dan dapat dituju melalui `/#pendaftaran`. Timeline di `/#timeline` menampilkan alur pendaftaran, pengambilan race pack dari Informasi Acara, serta tanggal/waktu/lokasi pelaksanaan. Admin mengatur tanggal **Buka/Tutup** dalam WIB pada **Batch & Jadwal**, menyediakan alokasi kuota **Umum 5K** aktif, lalu memublikasikan batch sebagai **Terjadwal**. Countdown memakai pembukaan terdekat dari batch publik yang tersedia; batch draf, ditutup, Undangan, dan jenis peserta nonaktif tidak membuka countdown publik. Jika belum ada jadwal, tampil “Jadwal pendaftaran segera diumumkan”.

Sebelum pembukaan, tombol daftar di beranda disembunyikan dan tautan informasi mengarah ke countdown dalam hero. Akses langsung `/daftar` menampilkan countdown sampai server menyatakan tersedia slot. Saat angka mencapai nol, status diperiksa ulang sebelum tombol/formulir muncul. Hitungan memakai waktu server dan interval lokal; status diperbarui melalui partial reload Inertia setiap 30 detik ketika tab aktif, saat batas jadwal, ketika kembali ke tab, dan ketika koneksi pulih. Kegagalan pemeriksaan menampilkan tombol Coba Lagi. Halaman masuk/tiket memakai tautan Pendaftaran ke beranda.

Saat mengisi formulir Umum, panel sisa waktu berwarna hijau dengan angka besar dan aksen kuning berada di atas formulir dan tetap menempel di bagian atas layar saat digulir, termasuk pada ringkasan. Panel mengikuti waktu kedaluwarsa server dan berubah saat reservasi berakhir. Undangan tetap tanpa timer pengisian.

Reservasi aktif tetap dapat dilanjutkan sesuai expiry walaupun batch ditutup. Partial reload hanya mengambil opsi dan waktu server, mempertahankan isian formulir. Countdown bukan reservasi slot; jadwal/kuota tetap diperiksa di server ketika peserta memesan.

## Pengujian

Pemeriksaan frontend: `npm test`. Jalankan build sebelum suite HTTP; jangan membangun ulang bundle saat tes HTTP berjalan karena versi Inertia mengikuti manifest. Master desain tidak diperlukan untuk pengujian.

Pengujian menggunakan database terpisah **hakordia_test**; migration di database uji dihapus dan dibuat ulang. Jangan arahkan `.env.testing` ke database peserta.

```sh
cp .env.testing.example .env.testing
# Isi DB_PASSWORD sesuai PostgreSQL development dan NIK_HMAC_KEY acak khusus pengujian.
php artisan key:generate --env=testing
docker compose -f compose.dev.yaml exec -T postgres createdb -U hakordia hakordia_test
npm run check
npm test
npm run build
php artisan test --compact
composer audit
```

Fixture seluruhnya sintetis. Concurrency memakai proses PHP/koneksi PostgreSQL terpisah, bukan SQLite. Redis cache DB 15 dikhususkan untuk pengujian penghapusan cache. `RealHttpTest` membuka port loopback 18080 sementara, memeriksa CSRF sesungguhnya dan mengunduh PNG tiket. Hasil PNG sintetis disimpan sementara di direktori temp sistem untuk pemeriksaan QR.

GitHub Actions menjalankan TypeScript, seluruh tes JavaScript, build dan suite backend dengan PostgreSQL 17/Redis 7 terisolasi. Kunci dibuat sementara per job; tidak menggunakan kredensial production dan tidak melakukan deployment.

Lihat [rencana dan catatan pemeriksaan](docs/IMPLEMENTATION_PLAN.md), [panduan deployment](docs/DEPLOYMENT.md), dan [batas pengujian beban](docs/LOAD_TEST_REPORT.md). Browser QA desktop/mobile, kamera fisik, dan load test VPS harus dilakukan sebelum pembukaan production.


## Migrasi dari empat jenis peserta lama

Jalankan `php artisan migrate` setelah membuat backup database terenkripsi dan memastikan tidak ada perubahan data selama penerapan. Migration `2026_11_01_000003` mengonsolidasikan alokasi publik menjadi Umum dan internal menjadi Undangan, menjumlahkan kuota alokasi yang bertumpuk, serta mempertahankan tiket/BIB/QR dan expiry reservasi. Perubahan kapasitas dikunci dan dibatalkan bersama bila data lama tidak konsisten. Bila ada jenis lama nonaktif pada alokasi suatu jalur, jenis hasil konsolidasi jalur tersebut tetap nonaktif sampai ditinjau admin.

Konsolidasi data tidak dibalik oleh `migrate:rollback`; perintah itu hanya mencabut constraint/kolom baru. Pemulihan jenis/alokasi lama memerlukan restore backup pra-migrasi ke database terisolasi dan pengecekan sebelum pergantian rilis. Backup lokal sesi implementasi disimpan terenkripsi di `storage/app/private/backups/` (diabaikan Git), memakai APP_KEY yang sama; simpan kunci itu secara rahasia. Jangan menimpa database berisi pendaftaran baru dengan backup lama.


Pendaftaran Umum dan Undangan mengumpulkan jenis kelamin (radio) dan alamat berjenjang yang bisa dicari: provinsi, kota/kabupaten, kecamatan, serta kelurahan/desa. Data berasal dari EMSIFA API v2 melalui endpoint `/wilayah/...`, di-cache 24 jam, dan diperiksa sebelum transaksi tiket. Detail jalan/RT/RW tetap diisi terpisah. Data ini tersimpan terenkripsi; tidak dimasukkan ke tiket publik atau ekspor umum. VPS memerlukan akses HTTPS keluar ke `www.emsifa.com`; tidak memerlukan API key maupun migration tambahan.


## Master instansi Undangan dan impor Excel

1. Buka **Instansi** (`/admin/master-instansi`) sebagai admin. Menu ini terpisah dari **Pengaturan BIB**.
2. Gunakan **Tambah Instansi** atau **Unduh Template Excel**. Template hanya berisi header `nama_instansi`; isi nama instansi pada baris berikutnya, satu nama per baris. Format `.xlsx`, satu sheet/satu kolom, maksimal 5 MB dan 5.000 baris data.
3. Pilih file → **Periksa Pratinjau**. Tinjau seluruh halaman: Baru, Sudah Ada, Duplikat dalam File, atau Bermasalah. Baris kosong dilewati. Formula/nilai bukan teks/nama di atas 150 karakter ditolak. Jika ada masalah, perbaiki lalu unggah ulang; belum ada instansi yang disimpan pada tahap ini.
4. Tekan **Konfirmasi Impor** untuk menyimpan nama baru. Nama yang sudah ada, termasuk yang nonaktif, tidak ditimpa atau diaktifkan ulang. Retry tidak menggandakan data. Pratinjau berlaku 30 menit dan hanya dapat digunakan oleh admin/sesi pembuatnya.
5. Cari, ubah nama, aktifkan/nonaktifkan, atau hapus instansi melalui daftar. Instansi yang pernah dipakai tidak dapat dihapus; nonaktifkan untuk menghentikan pilihan baru sambil mempertahankan riwayat.

Formulir Undangan, tujuan tautan, dan draf peserta memakai select pencarian yang sama seperti alamat, dengan 20 hasil per pemuatan. Server mengambil nama berdasarkan ID master aktif. Target tautan tetap terkunci. Umum tetap otomatis Umum/Perorangan. Prefix, urutan bersama, nomor khusus, dan format BIB tidak berubah. Nama pada hold/tiket merupakan snapshot; mengganti nama master tidak menulis ulang riwayat.

Normalisasi hanya mengabaikan kapital dan merapikan spasi; singkatan berbeda tidak digabung otomatis. Target teks pada tautan/draf lama tetap dapat digunakan tanpa pemetaan paksa; pilih master aktif saat mengganti target. Duplikat master lama tetap disimpan sebagai riwayat, hanya entri pertama menjadi pilihan baru.

Upgrade membutuhkan migration `2026_11_05_000012` dan bundle frontend terbaru. Database lokal workspace sudah dimigrasikan setelah backup terenkripsi; deployment lain tetap menjalankan `php artisan migrate --force` setelah backup. Lihat [panduan deployment](docs/DEPLOYMENT.md).


Revisi draf empat isian menggunakan skema yang sudah ada, tanpa migration baru atau perubahan massal data. Draf baru dikenali melalui draft_data, bukan NIK. Memperbarui jadwal batch melalui admin menyelaraskan masa berlaku draf baru dalam batch tersebut; batas kategori/expiry draf lama tidak ditulis ulang otomatis. Gunakan source/bundle terbaru bersama. Tautan pribadi sebelum terikat NIK dapat diisi siapa pun yang memilikinya; bagikan hanya kepada penerima dan periksa kesesuaian nama saat validasi.


**Pratinjau kini tampil dalam modal.** Setelah Periksa Pratinjau berhasil, modal terbuka dengan ringkasan jumlah dan tabel 50 baris per halaman. Isi dapat digulir; tombol **Batal Impor** dan **Konfirmasi Impor** tetap terlihat. X/Escape hanya menutup modal, lalu **Lihat Pratinjau** dapat membukanya kembali. **Batal Impor** membuang pratinjau di server, membersihkan pilihan file, dan menampilkan pesan pembatalan. Untuk mengimpor setelah batal, unggah dan periksa file lagi. Tindakan ini tidak menghapus instansi yang sudah berhasil diimpor.

Selama pembatalan/konfirmasi berjalan, tombol dan navigasi aplikasi dikunci. Bila hasil belum pasti akibat gangguan jaringan/server, gunakan **Periksa status** sebelum mengulang. Pembatalan terikat admin/sesi, dicatat dalam audit dan aman diulang; konfirmasi membaca ulang pratinjau di dalam lock transaksi yang sama, sehingga tab lama tidak dapat memakai pratinjau yang sudah dibatalkan. Pagination hanya memuat pratinjau tanpa mengulang query daftar master; fokus dan scroll kembali ke atas modal saat halaman berganti.

## Undangan tanpa batas durasi pengisian

Berlaku untuk tautan kelompok dan draf pribadi. Alur: pilih kategori/NIK/WhatsApp → Lanjutkan Isi Data → lengkapi → periksa/setujui → Kirim Pendaftaran. Tidak ada countdown pengisian atau pemesanan slot sebelum Kirim. Kuota dan BIB otomatis diperiksa/diambil saat pengajuan berhasil disimpan; nomor khusus draf tetap dipesan seperti sebelumnya. Jadwal batch dan masa berlaku tautan tetap berlaku.

Jika kuota habis atau validasi gagal saat kirim, modal menampilkan alasan dan isian tetap berada dalam formulir. Data tidak disimpan ke localStorage: muat ulang penuh/menutup tab dapat menghilangkan isian yang belum dikirim. Kiriman yang sudah berhasil dapat diulang dengan aman pada sesi dan tautan yang sama. Tiket tetap menunggu keputusan Valid admin.

Jalur Umum tetap memakai reservasi awal sesuai pengaturan (default baru 3 menit sejak 9 November 2026; expiry reservasi lama tetap). Rilis ini tidak membutuhkan migration/reset database; gunakan source dan bundle terbaru bersama. Formulir Undangan dari bundle lama yang belum mengirim seluruh jawaban perlu dimuat ulang. Hold lama tetap menjadi riwayat; saat dikirim melalui alur baru, hold milik sesi yang sama diganti dalam transaksi, tanpa menambah kapasitas. Tinjau FAQ panitia mengenai durasi agar membedakan kedua jalur.


### Surat persetujuan peserta belum 17 tahun

Formulir Umum, Undangan dan pendamping otomatis meminta surat persetujuan orang tua/wali bila usia pada **12 Desember 2026** belum 17 tahun. Tepat 17 tahun tidak wajib. Format PDF/JPG/PNG maksimal 5 MB per orang; contoh surat cetak tersedia dekat isian. Admin mengunduh lampiran pada detail Validasi Pendaftaran atau detail Peserta. Surat disimpan terenkripsi dan tidak muncul pada tiket atau ekspor Excel. Tidak mengubah pengajuan/tiket lama dan tidak memerlukan migration baru.

PHP host harus mengizinkan dua lampiran: `php -d upload_max_filesize=5M -d post_max_size=12M artisan serve`. Docker memerlukan rebuild app/web untuk batas upload terbaru serta volume private_data persisten yang sama pada app, worker, scheduler. Backup volume privat dan database bersama APP_KEY; database saja tidak memuat isi surat. Scheduler harian membersihkan file tanpa pengajuan setelah 24 jam. Lihat [deployment](docs/DEPLOYMENT.md) untuk rollout volume dan batas proxy.
