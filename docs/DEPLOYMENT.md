# Deployment Docker/Coolify — Hostinger KVM 4

[Indeks dokumentasi](START_HERE.md) · [Pengembangan lokal](DEVELOPMENT.md) · [Operasional panitia](OPERATIONS.md)

## Panduan cepat

| Tujuan | Bagian yang perlu dibaca |
| --- | --- |
| Menyiapkan resource atau memperbarui konfigurasi | [Environment](#environment-rahasia) · [Langkah Coolify](#langkah-coolify) |
| Menerapkan versi baru pada resource yang sama | [Catatan v0.3.0](#sinkronisasi-v030--15-desember-2026) · [Rollout dan rollback](#rollout-dan-rollback) |
| Memulihkan data atau menguji backup | [Backup terenkripsi dan latihan restore](#backup-terenkripsi-dan-latihan-restore) |
| Memeriksa domain, TLS, atau URL aset | [Domain resmi](#perpindahan-domain-resmi--9-november-2026) · [Mixed content](#mixed-content-setelah-tls-dihentikan-di-proxy) |

GitHub Actions memeriksa kode. Deployment produksi dijalankan terpisah melalui Coolify dengan **Auto Deploy nonaktif**. Bagian bertanggal merekam kondisi ketika perubahan diterapkan; gunakan petunjuk umum dan catatan rilis terbaru untuk pembaruan berikutnya.

## Sinkronisasi v0.3.0 — 15 Desember 2026

Resource `hakordia-bedas-run-2026` tetap memakai branch `main` di Coolify. **Auto Deploy** dinonaktifkan sebelum sinkronisasi Git; pemeriksaan GitHub Actions tetap berjalan terpisah. Publikasi `v0.3.0` tidak menjalankan deployment. Source Race Pack dan konfigurasi Nginx efektif di VPS sudah direkonsiliasi ke Git, termasuk respons 204 pada `/assets/hero-event.mp4`. `HERO_VIDEO_ENABLED=true` saja tidak membuka kembali video selama aturan Nginx ini aktif.

Jika ada deployment manual berikutnya, gunakan commit rilis yang sama untuk app, web, worker, dan scheduler. Periksa `php artisan migrate:status` terlebih dahulu: migrasi `2026_11_19_000024_add_manual_slots_to_allocations` sudah tercatat di produksi dan menambah `manual_slots` dengan default nol pada database lain yang belum memilikinya. Pertahankan konfigurasi efektif, kunci yang sudah digunakan, volume persisten, dan antrean Redis.

## Pengisian otomatis hingga 40 formulir — 18 November 2026

Rilis terbaru mengisi seluruh tempat formulir yang kosong, maksimal ADMISSION_LIMIT=40, menggantikan pacing ADMISSION_RATE=1 pada catatan historis di bawah. Field rate dan key next tetap diterima untuk kompatibilitas; tidak perlu mengubah environment/cache konfigurasi yang efektif. Publisher setiap lima detik memanggil fill setelah memublikasikan snapshot, tanpa polling PostgreSQL tambahan dari browser. Interval browser tetap 15–20 detik. Key Redis ke-14 bound_at baru akan terisi secara bertahap; jangan flush/reset antrean atau sesi.

Paket runtime mencakup app/Services/Admission.php, app/Services/Registration.php, docker/admission/queue.lua dan routes/console.php pada app, worker dan scheduler. Terapkan Lua yang kompatibel lebih dahulu, kemudian source PHP, dan reload PHP-FPM secara graceful. Publisher berikutnya membaca source baru; periksa snapshot TTL tetap positif. Pertahankan konfigurasi efektif, source hotfix lain, volume, kunci, jadwal, kuota, seluruh data peserta dan izin yang sudah sah. Tidak memerlukan migration, perubahan Nginx, rebuild aset runtime, config:cache/config:clear atau restart database. Semua hotfix tetap perlu masuk image baru sebelum redeploy berikutnya.

## Status akses publik terbaru — 17 November 2026

Pengguna sudah memerintahkan pembukaan publik. `site:access disable` diterapkan sekitar 02.44 WIB dan diperiksa melalui HTTPS tanpa cookie. **Production sekarang publik**, sementara jadwal batch, antrean dan login petugas tetap berlaku. Bagian akses sementara di bawah adalah riwayat sebelum pembukaan ini; jangan mengaktifkan kembali pembatasan atau merotasi tautan tanpa instruksi baru pengguna. Tidak diperlukan restart, flush Redis maupun perubahan database.

## Akses sementara melalui tautan khusus — 17 November 2026

Pada penerapan awal, produksi dibatasi sampai ada instruksi untuk membuka kembali. Mode ini tidak memiliki jadwal buka otomatis; `site:access disable` dijalankan hanya untuk pembukaan yang disetujui. Pengaturan tersimpan di `storage/app/private/site-access.json` (0600) pada volume privat bersama. Pertahankan volume tersebut di luar image/Git. Perubahan status akses tidak membutuhkan migrasi database.

Pada terminal container **app**:

```sh
php artisan site:access status
# Hanya setelah ada instruksi eksplisit untuk membuka publik:
php artisan site:access disable
# Hanya untuk mengaktifkan/mengganti tautan sesuai instruksi pengelola:
php artisan site:access enable
```

`enable` membuat tautan acak baru dan mencabut cookie dari generasi lama. Simpan hasilnya privat; siapa pun yang memiliki tautan dapat memperoleh akses situs. Cookie tujuh hari tidak menggantikan login/otorisasi petugas atau Turnstile. Tautan membersihkan address bar melalui redirect 303, tidak masuk navigasi, dan memakai Referrer-Policy no-referrer. Jangan mengaktifkan log URL rahasia.

Rilis harus mencakup `SiteAccess`, `RestrictedSite`, bootstrap middleware, command console, dua entrypoint ringan `docker/site-access.php`/`docker/admission.php`, halaman persiapan dan Nginx pada **app/worker/scheduler/web**. Guard Nginx berjalan sebelum cache publik, termasuk direct `/index.php`; guard formulir menggabungkan pengecekan akses dan antrean, sehingga cookie situs tidak melewati antrean. Health `/up`, aset dan otorisasi asli petugas/tautan pribadi tetap berjalan. Denial tidak membaca PostgreSQL/Redis. Setelah menonaktifkan, cache dan jadwal asli kembali berlaku; tidak perlu config:clear, cache:clear atau restart database.

Penerapan langsung 17 November sekitar 01.27 WIB memakai backup source `/root/hakordia-backups/20261116T182354Z-site-access`, lint Nginx dan reload graceful, tanpa recreate container atau membangun ulang cache konfigurasi lama. Override video production dipertahankan. Tautan tersimpan di berkas privat di luar repository pada laptop pengelola. Semua hotfix runtime masih perlu dimasukkan ke rilis GitHub sebelum redeploy image; jangan gunakan image historis yang menghilangkan guard.

## Antrean dinamis dan pemulihan dari landing — 16 November 2026

Revisi terbaru memakai **13 key** Redis: active, waiting, seen, sequence, next, ready, bindings, positions, retained, availability, capacity, cooldowns dan settling. Kapasitas eligible mengikuti sisa kuota/BIB Umum pada snapshot PostgreSQL, dikurangi izin formulir yang belum terhitung. Snapshot availability/capacity diterbitkan atomik setiap lima detik dengan TTL 15 detik; hilang/kedaluwarsa berarti paused. Ledger settling baru diakui snapshot dengan timestamp Redis sebelum pembacaan database yang lebih baru dari pelepasan. Jangan flush/reset key ini saat merilis.

Sertakan source PHP/Lua dan publisher pada app/worker/scheduler, endpoint pool FPM `/antrean/pulihkan` pada web, script ruang tunggu serta bundle landing. Endpoint resume tidak boot Laravel atau membuka PostgreSQL; GET tanpa ID/intent mengembalikan idle dan tidak membuat posisi. Cookie hakordia_outside hanya petunjuk UI, bukan hak akses. Pengunjung di luar mencoba lagi 45–60 detik berdasarkan cooldown server; pengunjung landing biasa tidak polling. Ruang tunggu tetap 15–20 detik, izin aktif tetap 40/1 masuk per detik.

Penerapan langsung production selesai dengan backup terenkripsi dan salinan laptop privat. Aktifkan publisher baru dan periksa TTL/timestamp otomatis sebelum Lua baru; reload graceful dan pertahankan seluruh aset build lama. Konfigurasi runtime Nginx yang sudah disesuaikan, termasuk guard video, dipertahankan. Tidak membutuhkan migration, reset, perubahan kunci, jadwal, kuota atau data peserta. Cache konfigurasi efektif lama tidak dibangun ulang dari environment historis. Source belum dipush: jangan recreate/redeploy image lama; masukkan seluruh hotfix ke rilis baru lebih dahulu. Detail verifikasi dan batas pengujian tercatat pada IMPLEMENTATION_PLAN.md.

## Status kuota pada antrean — 16 November 2026

Revisi sebelumnya menambah key Redis `availability` (sepuluh key antrean, kini diperluas menjadi 13 di atas) dan command `admission:refresh-status` yang dijadwalkan setiap lima detik. Pastikan scheduler memakai source baru dan snapshot diperbarui otomatis; TTL 15 detik habis akan menahan izin baru dengan paused. Publikasikan status sebelum mengaktifkan Lua baru, tanpa flush/reset Redis atau menjalankan migration. Izin dengan binding reservasi tetap terlindungi. Rilis menyertakan source app/worker/scheduler serta script ruang tunggu dan bundle app/web; pertahankan aset build lama untuk tab yang masih terbuka. Halaman tunggu yang telah memuat JavaScript lama perlu refresh sekali. Tidak mengubah limit 40/1 atau data peserta.

## Hotfix pemulihan antrean — 16 November 2026

Admission.php, queue.lua dan config/admission.php sudah diterapkan langsung pada app/worker/scheduler dengan backup source dan reload FPM graceful. Heartbeat 90 detik kini terpisah dari retensi urutan 30 menit; pertahankan sembilan key antrean saat merilis source terbaru dan jangan flush/reset Redis untuk pembaruan ini. Script menerima protokol tujuh key lama selama reload; cache konfigurasi lama memakai fallback retensi 1.800 detik. Tidak membutuhkan migration, perubahan database peserta atau perubahan limit 40/1. Ikutkan semua hotfix runtime pada build baru sebelum redeploy; source belum dipush. Detail pemeriksaan ada pada IMPLEMENTATION_PLAN.md.


## Antrean sebelum formulir Umum — 15 November 2026

Gerbang FIFO menggantikan limiter GET 8 request/detik pada catatan historis di bawah. Production sudah memakai **40 pengguna aktif / 1 pengguna baru per detik**, bukan batas seluruh pengunjung website. Landing, Undangan, Cek Tiket dan petugas tetap dapat diakses. Uji serta keterbatasan tersedia di [laporan antrean](ADMISSION_LOAD_TEST_2026-11-15.md).

Rilis memuat perubahan app **dan** web: `docker/admission.php`, Lua Redis, pool FPM port internal 9001 serta konfigurasi Nginx bersama. Tetap satu aplikasi Laravel; tidak ada dependensi, service, volume atau migration baru. Jangan memperbarui web sendirian terhadap image app lama yang belum memiliki pool/script tersebut. Kode app, worker dan scheduler berasal dari rilis yang sama. Development `php artisan serve` tidak menyediakan endpoint pool/Nginx; biarkan `ADMISSION_ENABLED=false` di development, dan pakai Docker untuk menguji gerbang lengkap.

Environment production:

```dotenv
ADMISSION_ENABLED=true
ADMISSION_LIMIT=40
ADMISSION_RATE=1
```

Angka 40 dipilih untuk VPS 4 vCPU/16 GiB yang masih berbagi layanan dan CPU steal; jangan menaikkannya menjadi 500 tanpa pengujian. Ini jumlah browser yang diizinkan pada alur Umum, bukan jumlah worker PHP. Pool Laravel tetap 12 worker; pool antrean maksimum 4 worker terpisah. Izin sebelum reservasi berlaku 120 detik sejak diberikan dan diperpanjang singkat saat akses; setelah reservasi, expiry database asal tetap berlaku. Pemeriksaan status antrean setiap 15–20 detik dengan jeda acak; peserta menunggu yang tidak aktif lebih dari 90 detik dapat kehilangan posisinya. Halaman tunggu belum menahan kuota.

Setelah source terbaru dipush, CI lulus dan image baru dibangun pada **resource/project serta volume yang benar**, siapkan konfigurasi/route masing-masing container PHP sesuai prosedur rilis, kemudian pada container **app** jalankan:

```sh
php artisan admission:prepare
```

Command idempoten, tidak menghapus urutan/izin jika sudah siap. Pada state baru, command memasukkan hold Umum yang masih aktif ke hitungan agar tidak memaksa mereka keluar. Jika state Redis hilang, pengunjung baru tetap menunggu sampai command dijalankan lagi setelah database siap; konfirmasi peserta tidak diberi gerbang baru. Gangguan Redis secara menyeluruh masih dapat mengganggu cache/wilayah/rate limiting aplikasi dan bukan hanya antrean.

Aktivasi gateway tidak memerlukan `database:reset`, `migrate:fresh`, penggantian kunci, `down -v`, atau pembersihan sesi/Redis. Pertahankan APP_KEY/NIK_HMAC_KEY untuk tanda tangan baru dan data/tiket lama. Untuk instalasi baru/pemulihan, database beserta unggahan dan kunci harus siap dahulu sebelum `admission:prepare`. Jangan mengarahkan Compose dengan project/volume baru ke database kosong saat bermaksud memperbarui instalasi lama.

Penerapan runtime 15 November mempertahankan konfigurasi efektif lama lalu menambah **hanya** admission; tidak membangun ulang cache konfigurasi dari environment historis yang mungkin berbeda. FPM direload graceful dengan override admission, Nginx diuji lalu direload, dan guard video runtime `204` tetap dipertahankan. Source belum dipush: jangan recreate/redeploy image lama. Rilis baru harus membawa seluruh hotfix dan environment terbaru; rencana reset/deployment manual tanpa Coolify belum dijalankan.

Verifikasi setelah rilis: tanpa cookie GET `/daftar` menuju ruang tunggu (Inertia memakai 409 + X-Inertia-Location); `/antrean/status` memberi posisi/izin tanpa membuka sesi database; setelah izin, formulir bisa dibuka dan refresh tetap berlaku. Periksa juga Undangan, hold lama dan konfirmasi, serta error/latensi pool utama. Pemeriksaan ini tidak memerlukan pengiriman peserta palsu ke production.

## Hasil uji kesiapan dan limiter jaringan bersama — 14 November 2026 sore

Perbaikan `confirmation` (600/IP/menit dan 20/sesi/menit) serta `regions` (1.200/IP/menit dan 60/sesi/menit) sudah diterapkan langsung dengan backup/hash source pada app, worker dan scheduler. Tidak ada migration/reset. Source dan cache route harus berasal dari rilis yang sama; OPcache production memerlukan reload FPM atau container baru setelah perubahan PHP.

Uji sore menemukan satu worker Nginx lama masih melayani konfigurasi sebelum admission control. Sesudah setiap perubahan Nginx manual, jalankan `nginx -t`, reload graceful, lalu verifikasi cohort worker lama selesai dan HTTP benar-benar memakai konfigurasi baru. Jangan menganggap file config terbaru atau hasil `nginx -t` membuktikan semua worker telah berganti. Jangan menyalin PID lama dari laporan untuk dihentikan; identifikasi ulang container/proses yang benar. Hindari restart proxy bersama atau membunuh seluruh worker saat ada peserta aktif.

Laporan [kesiapan war ulang](REWAR_READINESS_2026-11-14.md) memisahkan hasil origin, WAN, antrean dan backup. Origin lulus hingga 200 request/detik; arus 9.991 request formulir/30 detik dilayani melalui antrean. Itu bukan bukti 4.000 POST serentak. CPU steal sempat 71% dan satu probe timeout; konfirmasikan penyebab pada penyedia bila berulang, tanpa menyimpulkan throttling hanya dari metrik guest.

Sebelum pembukaan 19.00 WIB, pengguna harus mengubah batch Umum dari closed menjadi Terjadwal dengan waktu baru, sementara Undangan dipertahankan. Hindari redeploy/uji beban/clear cache atau sesi dekat pembukaan. Jangan menimpa hotfix runtime dengan Git/image lama; push dan build seluruh rilis terbaru dahulu, dengan volume dan kunci yang sama.

## Mitigasi war aktif — 14 November 2026

Paket ini mengubah middleware/cache publik, Nginx, halaman tunggu dan kontrol video. Tidak membutuhkan migration atau reset. Perubahan sudah diterapkan langsung pada container production atas permintaan pengguna, tanpa recreate container/database. Jangan redeploy image lama yang menimpa hotfix; push source terbaru dan bangun **app/web/worker/scheduler dari rilis yang sama** sebelum redeploy berikutnya. Pertahankan resource, volume PostgreSQL/Redis/private-data, APP_KEY dan NIK_HMAC_KEY.

- Compose production kini menyediakan `HERO_VIDEO_ENABLED=false` secara default. Poster tetap tampil tanpa unduhan video; set true hanya setelah kapasitasnya dinilai memadai. Development tetap dapat memakai true.
- Cache Nginx hanya menerima respons publik bertanda middleware, dengan host/format/versi/partial props pada key. Formulir lengkap, admin, tiket, Undangan dan respons cookie tetap tidak dicache. Root/formulir dengan parameter promosi dialihkan ke URL kanonis karena controller tidak memakai parameter tersebut.
- GET awal formulir Umum dibatasi 8 request/detik, burst 8. Kelebihan diarahkan ke `/waiting-room.html`, yang mencoba kembali acak 8–16 detik saat tab terlihat. Ini bukan antrean FIFO/bernomor dan tidak menjamin slot. Cookie prioritas hanya petunjuk trafik; tidak memberikan otorisasi atau menggantikan pemeriksaan hold di database. Pembatasan ini bukan perlindungan bot/DDoS di edge.
- Pengiriman, upload, konfirmasi, polling status publik dan pemilik cookie reservasi tidak ikut limiter GET tersebut. Masa berlaku reservasi lama tetap; tidak diperpanjang diam-diam. Cache beberapa tingkat dapat menampilkan status beberapa detik tertinggal; semua klaim tetap diperiksa ulang secara atomik.
- Cache konfigurasi/route yang dipakai runtime saat insiden perlu dibuat kembali setelah recreate app, worker dan scheduler dengan `php artisan config:cache` serta `php artisan route:cache`. Tidak perlu mengosongkan cache/sesi saat war untuk menerapkan paket ini.
- Sebelum deployment berikutnya, jalankan `python3 tests/Support/nginx-protection.py` dengan Docker. Tes memakai FastCGI sintetis/port lokal acak, tanpa database production; CI juga menjalankannya. Rincian insiden, backup dan batas pemeriksaan: [INCIDENT_2026-11-14.md](INCIDENT_2026-11-14.md).

## Paket dan batas saat ini

Perbaikan pagination 12 November 2026: pada production dengan APP_URL HTTPS, resolver path paginator memakai pembentuk URL Laravel yang sudah dipaksa HTTPS. Ini mencegah tautan Berikutnya/Sebelumnya berbentuk HTTP ketika TLS berakhir di proxy. Redeploy image aplikasi yang memuat perubahan AppServiceProvider; tidak ada migration/reset database atau perubahan trusted proxy yang diperlukan untuk perbaikan ini. Setelah redeploy, muat ulang halaman peserta/validasi dan periksa perpindahan halaman beserta filter.

Gunakan `compose.yaml`, `Dockerfile`, dan konfigurasi dalam `docker/`. Layanan: Nginx, PHP-FPM, worker, scheduler, PostgreSQL, Redis. Worker dan scheduler memakai **image aplikasi yang sama**. Database dan Redis tidak mempublikasikan port production. Compose development mempublikasikannya hanya ke loopback.

Ekspor peserta memakai PhpSpreadsheet dan menghasilkan `.xlsx`. Dockerfile memasang `libzip` dan ekstensi PHP `zip`; bangun ulang image app/web setelah pembaruan ini, memakai `composer.lock` yang disertakan. Instalasi PHP di luar Docker perlu memenuhi `composer check-platform-reqs --no-dev` termasuk ZIP, DOM, SimpleXML, XMLReader, dan XMLWriter. Tidak ada migration database untuk perubahan format ekspor.

Untuk `php artisan serve` pada host lokal, gunakan `docker compose -f compose.dev.yaml up -d --wait`. Compose development memakai project `hakordia-bedas-dev` dan mempertahankan nama volume lokal lama `hakordia-bedas_postgres_dev`/`hakordia-bedas_redis_dev`. Kedua database terpisah; jangan memindahkan data dengan reset atau mengubah APP_KEY. Lihat [panduan restart lokal](DEVELOPMENT.md#menjalankan-ulang-aplikasi).

Domain production yang dipilih pengguna: `https://hakordiabedasrun.bandungkab.go.id`, dengan Coolify di `https://admin.noeronlabs.cloud` dan repository private Noeron-Labs/Hakordia-Bedas-Run-2026. Deployment dilakukan pengguna; agen hanya memeriksa konfigurasi dan HTTP publik. Browser/kamera membutuhkan HTTPS. Pengaturan awal FPM 12 worker dan memori PHP 256 MB perlu dituning berdasarkan VPS aktual dan hasil load test; jangan menganggap angka ini sebagai kapasitas terukur.

### Redeploy dan pengosongan data dummy — 10 November 2026

Perubahan kontak membawa migration 000022 dan 000023. Pengaturan Akun juga membawa route /akun. Pilih source main terbaru pada resource aplikasi yang sama dan Redeploy setelah pemeriksaan GitHub Actions lulus. Pantau commit yang dipakai pada Deployment Logs. App, web, worker dan scheduler harus memakai source/rilis yang sama. Panduan tindakan tersedia di [dokumentasi deployment Coolify](https://coolify.io/docs/applications/deployments/overview) dan [terminal aplikasi](https://coolify.io/docs/applications/operations/overview).

#### Pembaruan dengan data dipertahankan

Setelah redeploy, buka Terminal resource dan pilih container app. Jalankan perintah berikut, kemudian refresh browser.

```bash
php artisan migrate --force
php artisan optimize:clear
```

#### Reset database dummy sesuai permintaan pengguna

Reset menghapus seluruh tabel, termasuk semua akun, instansi, batch, alokasi/kuota, peserta, pengajuan, tiket/BIB, pengambilan race pack, sesi, audit dan kontak. Informasi Acara/FAQ kembali ke default instalasi. Jika ada pengaturan yang ingin dipakai kembali, salin atau ekspor lebih dahulu. Backup PostgreSQL diperlukan bila data masih perlu dipulihkan. APP_KEY, NIK_HMAC_KEY dan environment tidak perlu dibuat ulang.

1. Selesaikan redeploy main terbaru. Buka Terminal aplikasi dan pilih app, masuk ke /var/www/html, lalu jalankan php artisan down. Selama proses berikut jangan menerima pendaftaran/scan.
2. Buka Terminal server localhost di Coolify. Tampilkan nama container, lalu hentikan hanya worker dan scheduler milik resource HAKORDIA. Ganti NAMA_WORKER dan NAMA_SCHEDULER dengan nama lengkap dari daftar. Catat keduanya untuk dinyalakan kembali.

   ```bash
   docker ps --format 'table {{.Names}}\t{{.Image}}'
   docker stop NAMA_WORKER NAMA_SCHEDULER
   ```

3. Kembali ke Terminal aplikasi app dan jalankan satu per satu. database:reset meminta konfirmasi dan menjalankan seluruh migration ulang, sehingga tidak perlu menjalankan migrate terlebih dahulu untuk alur reset ini.

   ```bash
   php artisan database:reset
   php artisan queue:clear redis --queue=default --force
   php artisan optimize:clear
   php artisan app:prune-guardian-consents
   php artisan create:admin
   ```

   Periksa nama database/environment pada konfirmasi reset, lalu jawab yes hanya untuk database resource acara yang ingin dikosongkan. Hentikan langkah berikut jika ada perintah gagal. create:admin meminta nama, email dan password tersembunyi minimal 12 karakter huruf/angka. Akun lama termasuk admin terhapus. Seluruh kuota, batch, instansi, booth dan kontak perlu disiapkan lagi melalui admin.

4. Masih di app, jalankan php artisan up. Kembali ke Terminal server dan jalankan docker start NAMA_WORKER NAMA_SCHEDULER dengan nama yang sama. Tunggu layanan sehat, lalu login menggunakan admin baru.
5. Periksa daftar peserta kosong dan pengaturan awal. Buat ulang batch/kuota, instansi, petugas, booth serta kontak sebelum membuka pendaftaran.

Reset database tidak menghapus aset publik, environment, backup atau volume upload privat. app:prune-guardian-consents membersihkan hanya surat wali tanpa pengajuan yang sudah lebih dari 24 jam. Berkas lebih baru dibersihkan scheduler setelah memenuhi umur tersebut. Dokumen yang masih terikat pengajuan tidak dibersihkan melalui mekanisme ini. Jangan membagikan APP_KEY, password database atau kredensial admin dalam log/screenshot.

Langkah ini merupakan panduan untuk dijalankan pengguna di Coolify. Agen tidak menjalankan reset atau deployment production.

### Upgrade source 9 November 2026

Revisi ini membawa dashboard race pack, pembatalan Umum dan tiga migration: **000019** menyelaraskan expiry Undangan ke penutupan batch, **000020** mengganti nama kategori, **000021** menerapkan default informasi/FAQ hanya pada baseline yang belum diedit. Setelah backup dan deploy source/bundle yang sama ke semua layanan, jalankan `php artisan migrate --force` di terminal **app** sebelum membuka akses operasional rilis baru. Jangan menjalankan `database:reset`; pertahankan APP_KEY, NIK_HMAC_KEY serta seluruh volume. Perubahan domain/environment mengikuti langkah di bawah, bukan dilakukan otomatis oleh Git push.

### Perpindahan domain resmi — 9 November 2026

Domain utama baru: **https://hakordiabedasrun.bandungkab.go.id**. Domain sebelumnya `hakordiabedasrun2026.noeronlabs.cloud` hanya menjadi alamat transisi. Gunakan resource Coolify dan volume aplikasi yang sama; tidak perlu membuat aplikasi/database baru. Konfigurasi lokal tetap localhost. Mengganti domain sendiri tidak membutuhkan perubahan kode atau migration; migration fitur lain yang tertunda mengikuti prosedur rilisnya sendiri.

1. Minta pengelola DNS `bandungkab.go.id` memastikan record `hakordiabedasrun` mengarah ke IP publik VPS aplikasi yang tercatat pada server Coolify. Jika DNS diproxy Cloudflare, IP publik hasil dig adalah IP edge dan tidak membuktikan origin sudah benar; periksa target record di dashboard DNS. Jangan memindahkan nameserver seluruh domain pemerintah. Pastikan record AAAA bila ada menuju origin IPv6 yang benar atau dikelola oleh proxy.
2. Pada resource aplikasi yang sudah berjalan di Coolify, buka Domains → Add domain. Pilih Service **web**, Protocol **https**, Domain **hakordiabedasrun.bandungkab.go.id**, Port internal **80**, Path kosong. Service app memakai PHP-FPM, bukan penerima HTTP. Ikuti penerbitan sertifikat Coolify dan, bila menggunakan Cloudflare, gunakan Full (strict) setelah origin memiliki sertifikat valid.
3. Pada Environment Variables resource yang sama, isi:

   ```dotenv
   APP_URL=https://hakordiabedasrun.bandungkab.go.id
   TURNSTILE_HOSTNAME=hakordiabedasrun.bandungkab.go.id
   ```

   Compose meneruskan kedua nilai ke app/worker/scheduler melalui environment bersama. Pertahankan APP_KEY, NIK_HMAC_KEY, kredensial DB/Redis serta volume lama. SESSION_DOMAIN tidak diisi pada Compose saat ini sehingga cookie terbatas pada host aktif; jangan membuat cookie bersama untuk seluruh bandungkab.go.id. Jika konfigurasi di server sudah dikustomisasi, hapus domain cookie lama. Bila ASSET_URL pernah ditambahkan pada konfigurasi kustom, hapus override domain lama atau sesuaikan ke domain baru.
4. Pada Cloudflare → Turnstile → widget yang dipakai → Settings → Hostname Management, tambahkan **hakordiabedasrun.bandungkab.go.id** tanpa https/path. Site key dan secret yang sama dapat dipertahankan untuk widget yang sama. Verifikasi server aplikasi membandingkan hostname secara persis dengan TURNSTILE_HOSTNAME, sehingga domain lama sebaiknya tidak lagi melayani formulir setelah perpindahan.
5. Simpan dan Redeploy resource yang sama agar environment baru dipakai seluruh container PHP. Jika pernah membuat cache konfigurasi, hapus/bangun ulang cache pada setiap container PHP sesuai prosedur deployment (bukan hanya app). Dockerfile repo tidak membuat config cache. Jangan reset database atau membuat ulang kunci/admin.
6. Periksa HTTPS, URL CSS/JS, login admin, Turnstile/pengiriman formulir, Cek Tiket dan tautan Undangan yang disalin ulang. Login dan reservasi berbasis sesi tidak ikut berpindah antardomain: lakukan perpindahan saat tidak ada pengisian Umum aktif. Tiket/QR dan token Undangan di database tetap sama; QR berisi token acak, bukan URL domain.
7. Setelah domain baru berfungsi, arahkan GET/HEAD pada domain lama ke domain baru dengan mempertahankan path/query untuk tautan tiket/Undangan yang sudah dibagikan. Pertahankan DNS/HTTPS domain lama selama masa transisi dan gunakan redirect sementara sebelum menetapkan permanen. Jangan redirect POST formulir yang sedang berjalan atau membagikan token pribadi dalam dokumentasi/log.

Dokumentasi resmi: [domain Docker Compose Coolify](https://coolify.io/docs/applications/builds/docker-compose), [hostname Turnstile](https://developers.cloudflare.com/turnstile/additional-configuration/hostname-management/).

Pemeriksaan agen 9 November 2026: DNS publik A/AAAA merespons dengan alamat edge Cloudflare; origin, akses dashboard DNS/Coolify, sertifikat dan perpindahan trafik belum diverifikasi atau diubah. Tidak memakai kredensial VPS lama.

### Mixed content setelah TLS dihentikan di proxy

Jika halaman HTTPS memanggil CSS/JavaScript build melalui HTTP, pastikan APP_URL pada Environment Variables Coolify bernilai `https://hakordiabedasrun.bandungkab.go.id` dan TRUSTED_PROXIES berisi IP/CIDR proxy yang benar-benar menghubungi Nginx, bukan IP contoh. Periksa nilai runtime melalui terminal app dengan `printenv APP_URL TRUSTED_PROXIES` tanpa mencetak environment lengkap. Cloudflare tetap memakai Full (strict) dengan sertifikat origin valid.

AppServiceProvider kini memastikan URL hasil generator Laravel (termasuk tag Vite dan redirect) memakai HTTPS bila environment production dan skema APP_URL adalah https. HTTP lokal tetap bekerja; tidak menambahkan trust wildcard atau menganggap header proxy dari semua pengirim tepercaya. Pengaturan proxy tetap perlu benar untuk IP pengunjung, pemeriksaan request secure dan rate limiting. Ini tidak menggantikan sertifikat HTTPS pada Coolify.

Setelah source perbaikan masuk main, lakukan Redeploy dari Coolify agar image app/web berasal dari source terbaru. Jika cache konfigurasi pernah dibuat, jalankan `php artisan config:clear` pada terminal app sebelum pemeriksaan ulang; cache runtime berada di container masing-masing. Muat ulang halaman dengan hard refresh. Periksa HTML publik agar seluruh URL build menggunakan https dan respons aset 200. Perubahan ini tidak memerlukan migration, reset, penggantian APP_KEY/HMAC atau pembuatan admin ulang.

### Aset landing dan cache Nginx

Revisi performa 6 November 2026 memerlukan build ulang image web bersama bundle terbaru. Nginx mengirim CSS/JavaScript pada `/build/assets/` dengan gzip dan `Cache-Control: public, max-age=31536000, immutable`; nama ber-hash berubah setiap isi bundle berubah. Aset tanpa hash pada `/assets/` dan `/fonts/` tetap memakai cache tujuh hari. Bila mengganti isi aset tanpa mengganti namanya, lakukan purge URL terkait pada CDN atau gunakan nama baru. Pratinjau rute memakai delapan URL baru, sementara tautan pembesaran tetap ke gambar asli. HTML/Inertia dan endpoint privat tetap no-store; jangan aktifkan Cache Everything untuk aplikasi. Uji gzip/header pada domain sesudah redeploy karena proxy/CDN dapat memodifikasinya. Tidak ada migration atau perubahan environment untuk optimasi ini.

## Environment rahasia

Isi melalui environment Coolify (bukan source Git):

| Nama | Kegunaan |
| --- | --- |
| `APP_KEY` | Kunci Laravel hasil `php artisan key:generate --show`; cadangkan secara rahasia |
| `APP_URL` | Domain HTTPS resmi |
| `NIK_HMAC_KEY` | Kunci acak terpisah minimal 32 karakter; contoh pembangkitan `openssl rand -hex 32` |
| `DB_PASSWORD` | Password acak PostgreSQL |
| `REDIS_PASSWORD` | Password acak Redis |
| `TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET_KEY` | Widget Turnstile untuk hostname resmi |
| `TURNSTILE_HOSTNAME` | Hostname saja, tanpa protokol/path; harus sesuai hasil Siteverify |
| `TRUSTED_PROXIES` | IP/CIDR proxy Coolify yang benar, dipisahkan koma; jangan isi `*` tanpa pembatasan ingress yang benar |
| `RELEASE_TAG` | Penanda rilis image yang sama untuk app/worker/scheduler |

`APP_ENV=production`, `APP_DEBUG=false`, session terenkripsi dan cookie Secure, serta `TURNSTILE_LOCAL_BYPASS=false` sudah ditetapkan Compose. Kunci HMAC yang berubah membuat pencocokan NIK lama tidak cocok; jangan mengganti tanpa migrasi terencana. Kehilangan APP_KEY membuat data terenkripsi tidak terbaca. Cadangkan database **beserta kunci secara terpisah**.

## Langkah Coolify

1. Hubungkan repository yang benar ke resource Docker Compose dan pilih `compose.yaml`. Pertahankan aset/dokumen asli di repository; `.dockerignore` mengecualikan aset master berukuran besar dari image.
2. Tetapkan environment wajib, build image `app` dan `web` dari source yang sama. Untuk rilis berikutnya sebaiknya build di CI, push ke registry privat, lalu gunakan image yang sama pada ketiga layanan PHP agar VPS tidak melakukan build berat saat batch dibuka. Kredensial registry belum tersedia.
3. Arahkan domain HTTPS Coolify hanya ke service `web:80`. Batasi akses langsung PHP/DB/Redis dan jangan menambahkan reverse proxy lain. Atur forwarded headers dan `TRUSTED_PROXIES` sesuai jaringan aktual.
4. Setelah database sehat jalankan melalui terminal aplikasi: `php artisan migrate --force`. Migration menghasilkan konfigurasi kosong, tiga aktivitas, dan dua jenis peserta tetap (Umum/Undangan). Pada instalasi lama, migration konsolidasi memetakan alokasi berdasarkan jalurnya dan menjumlahkan kuota yang bertumpuk. Backup terenkripsi dan pemeriksaan konsistensi wajib dilakukan sebelum migration konsolidasi. Tidak memasukkan jadwal, kuota, instansi, peserta, atau password demo.
5. Pada instalasi baru, jalankan `php artisan create:admin` melalui terminal interaktif. Masukkan nama/email dan kata sandi rahasia, lalu buat akun petugas dari panel admin. Command lama `app:create-admin` tetap menjadi alias. Untuk pembaruan rilis, pertahankan akun dan data existing; `database:reset` menghapus seluruh tabel.
6. Periksa `/up`, login, pengaturan, form pendaftaran, scanner, dan display. `/up` memeriksa bootstrap aplikasi; itu **bukan** pemeriksaan mendalam koneksi DB/Redis. Healthcheck PostgreSQL/Redis terpisah; pantau kegagalan aplikasi juga.
7. Jalankan `php artisan config:cache`, `php artisan route:cache`, `php artisan view:cache` pada rilis yang sudah memperoleh environment benar jika dibutuhkan. Jangan membuat config cache berisi rahasia saat build CI. Image awal dapat berjalan tanpa cache konfigurasi; cache CLI pada satu container tidak otomatis dibagikan ke container lain.
8. Worker menjalankan `queue:work`, scheduler `schedule:work`. Scheduler membersihkan hold setiap menit, tetapi request selalu memeriksa `expires_at` langsung walaupun scheduler terlambat. Redis tidak menentukan kuota.

Nginx menonaktifkan access log agar URL rahasia tiket/display/undangan tidak tersimpan. **Periksa juga log proxy Coolify/Cloudflare**: redaksi atau kecualikan path `/tiket/*`, `/display/*`, dan `/undangan/*`, termasuk sistem observability yang ditambahkan kemudian. Jangan cache halaman dinamis, endpoint pribadi, formulir, atau mutasi. Cache CDN hanya `/build/*`, `/assets/*`, dan `/fonts/*`. Jangan memasang analytics pihak ketiga pada halaman tiket/undangan.

## Backup terenkripsi dan latihan restore

Siapkan target backup di luar VPS dan alat enkripsi yang dikelola panitia. Jadwalkan dump PostgreSQL, enkripsi sebelum disimpan/diunggah. Contoh alur memakai `age` dengan public recipient backup yang benar:

```sh
docker compose exec -T postgres pg_dump -U hakordia -Fc hakordia | age -r "$BACKUP_RECIPIENT" > "$BACKUP_DESTINATION"
```

`BACKUP_DESTINATION` harus menunjuk penyimpanan backup terkelola, bukan repository. Tetapkan jadwal, retensi, penerima/kunci dekripsi, dan tujuan offsite dengan panitia; belum ada credential penyimpanan backup yang diberikan. Simpan APP_KEY/NIK_HMAC_KEY dalam pengelola rahasia dengan akses terpisah.

Latihan restore menggunakan database **baru/terisolasi**: buat database tujuan kosong, dekripsi dump, lalu jalankan `pg_restore --no-owner` ke tujuan itu. Jalankan pemeriksaan jumlah tiket, keunikan HMAC/BIB, kuota, QR, dan pengambilan pada salinan yang aksesnya dibatasi. Jangan menimpa database production untuk latihan. Catat durasi serta hasil restore sebelum menerima peserta sungguhan.

Redis memiliki volume AOF untuk antrean/cache. Cadangan Redis tidak menggantikan PostgreSQL. Cadangkan konfigurasi Coolify/environment dan metadata release. Data utama berada pada PostgreSQL. Surat persetujuan wali tersimpan terenkripsi pada volume private_data yang dipasang di storage/app/private untuk app, worker, dan scheduler; Nginx tidak diberi volume ini. Cadangkan volume privat bersama database pada titik waktu yang konsisten dan simpan APP_KEY secara terpisah. Tiket PNG tetap dirender saat diminta. Jangan menjalankan down -v untuk memperbarui rilis.

## Rollout dan rollback

Simpan image dan tag rilis sebelumnya. Deploy saat batch belum dibuka bila memungkinkan. Migration konsolidasi jenis peserta menggabungkan data alokasi. `migrate:rollback` hanya mencabut skema baru dan tidak memisahkan data hasil penggabungan; pemulihan bentuk lama memerlukan backup pra-migrasi. Jangan menghapus tabel/tiket untuk rollback aplikasi. Jika ada masalah, tutup batch baru, pertahankan DB, lalu kembali ke image rilis yang kompatibel. Hentikan worker dengan grace period 75 detik; jalankan worker/scheduler dari image tag yang sama dengan app. Verifikasi transaksi yang sudah sukses lewat database sebelum mencoba ulang; konfirmasi idempotent mengembalikan tiket yang sama.

Migration `2026_11_01_000004` menambah metadata Undangan dan referensinya pada reservasi. Undangan lama tetap nonaktif sampai dikonfigurasi; tidak ada tautan/akun/peserta contoh. Setelah migration, atur alokasi Undangan per kategori dan buat tautan melalui admin. Jangan rollback migration ini setelah fitur dipakai: `down()` menghapus referensi asal Undangan. Jika menurunkan aplikasi ke rilis sebelum fitur Undangan, hentikan reservasi Undangan baru dan selesaikan hold aktif dahulu; pertahankan skema serta backup, jangan menghapus tiket/BIB.

Migration `2026_11_01_000005` menambah kolom token Undangan nullable untuk penyimpanan terenkripsi menggunakan `APP_KEY`. Jalankan `php artisan migrate --force` pada rilis baru; pertahankan kunci enkripsi/backup yang sama. Tombol Salin Tautan mengambil URL melalui endpoint admin aktif, bukan props daftar atau API publik. Tautan lama tetap berlaku sesuai statusnya, tetapi perlu Ganti Tautan sekali jika hanya hash yang tersedia. Rollback kolom ini menghilangkan kemampuan salin ulang token tersimpan; validasi tautan melalui hash dan tiket/BIB tetap tersedia.

Migration `2026_11_03_000006` memindahkan lima FAQ bawaan beranda ke `event_settings.faqs`, diikuti FAQ tambahan lama tanpa perubahan isi/urutan. Jalankan `php artisan migrate --force` bersama source terbaru; tidak mengubah skema atau data peserta. `down()` mempertahankan konten karena mungkin sudah diedit panitia. Hindari rollback ke frontend lama yang masih menambahkan FAQ bawaan secara hardcoded: kombinasi tersebut menampilkan duplikat. Jangan menjalankan ulang migration konten secara manual setelah menghapus catatan migrasinya.

Catatan rilis lama (pemetaan instansi bawaan digantikan oleh seri BIB jalur pada migration 000008): migration `2026_11_03_000007` membatasi reservasi Umum baru ke 5K dan menambah referensi instansi bawaan. Deploy source/bundle terbaru bersama `php artisan migrate --force` setelah backup. Tepat satu instansi bernama Umum/Perorangan (abaikan kapital/spasi luar) dipilih otomatis; bila kosong/ambigu, pilih manual di Instansi & BIB. Tidak membuat instansi, prefix, alokasi, atau peserta contoh. Instansi bawaan harus aktif sebelum membuka pendaftaran. Alokasi Umum 2K/Parade lama tetap tersimpan; hold aktif boleh selesai sampai expiry asal, dengan instansi/BIB asal. FAQ bawaan hanya diperbarui bila isinya belum diedit; tinjau FAQ khusus panitia. `down()` menghapus pemetaan baru dan mengembalikan izin tiga kategori Umum, tanpa mengubah riwayat atau mengembalikan isi FAQ. Jangan rollback saat masih menerima reservasi baru tanpa meninjau aturan rilis tujuan.

Migration `2026_11_03_000008` menambah `bib_series` (default Umum 52, Undangan 53), klaim `bib_numbers`, snapshot instansi teks pada hold/tiket baru, dan data draf Undangan terenkripsi. Jalankan `php artisan migrate --force` sebelum menerima request source terbaru, sesudah backup PostgreSQL terenkripsi dan saat mutasi pendaftaran dihentikan. Gunakan APP_KEY/HMAC yang sama. Tidak mengubah BIB, QR, data peserta, instansi/counter, atau expiry lama. Prefix bisa diatur di Pengaturan BIB sebelum pesanan/reservasi; semua penerbitan baru menggunakan empat digit. Hold lama tetap memakai jalur kompatibilitas dan melewati nomor yang sudah terbit/dipesan.

Migration `2026_11_03_000009` menambah jalur batch. Batch yang hanya memiliki satu jalur alokasi/Undangan diberi jalur tersebut; batch campuran/kosong tetap nullable sebagai batch lama. Tidak memindahkan alokasi, Undangan, hold, atau tiket. Tinjau batch lama; buat batch baru per jalur untuk jadwal independen. Jangan mengubah prefix instansi lama untuk menyesuaikan seri baru.

Rollback migration 000008 pada environment non-testing ditolak bila sudah ada klaim BIB, data instansi Undangan baru, atau reservasi baru. Jangan memaksa rollback/drop kolom setelah fitur digunakan. Hentikan reservasi baru, pertahankan skema, dan gunakan rilis kompatibel atau pemulihan backup terencana. Draf menyimpan data sensitif terenkripsi; backup memerlukan APP_KEY yang sama. Pembatalan draf hanya melepas nomor belum terbit tanpa hold aktif; revisi mengganti token dan mencabut tautan lama. Tidak ada pengiriman tautan otomatis atau persetujuan admin atas nama peserta.

## Keputusan yang diperlukan sebelum pembukaan

Dua prefix BIB jalur, daftar penerima/nomor khusus, ukuran jersey, batch/kuota/jadwal, kontak dan race pack, domain/akses VPS, kunci Turnstile, backup offsite, serta QA perangkat. Pemulihan/distribusi otomatis tiket, ketentuan usia/pendamping, retensi data, dan pembatalan tiket menunggu keputusan panitia. Undangan per instansi/kelompok dibagikan manual melalui tautan yang dibuat admin.

## Rilis validasi admin — 4 November 2026

Backup PostgreSQL beserta APP_KEY/NIK_HMAC_KEY, hentikan mutasi pendaftaran selama rollout, lalu jalankan `php artisan migrate --force` dari image terbaru. Migration `2026_11_04_000010_create_submissions` hanya menambahkan tabel pengajuan dengan keunikan identitas/reservasi dan constraint hasil keputusan. Bundle frontend, app, worker dan scheduler harus satu rilis. Jangan jalankan reset/seeder; tiket lama dapat dicari tanpa record pengajuan dan tetap mempertahankan BIB/QR.

Sebelum menerima trafik, uji pengajuan → menu `/admin/validasi` → Valid/Ditolak → `/cek-tiket`, dengan data sintetis pada lingkungan uji. Konfigurasi Turnstile harus menerima action `registration` dan `ticket_lookup` pada hostname resmi; bypass hanya local/testing. Verifikasi cache/rate limiting Redis, cookie HTTPS dan header no-store. Cek Tiket dengan NIK saja adalah keputusan eksplisit pengguna; mengetahui NIK berarti dapat membuka QR. Hasil publik tidak memuat jawaban privat. Grant hasil bertahan 15 menit; batas awal 40/IP/menit, 10/sesi/menit dan 6/HMAC NIK/5 menit.

Pengajuan menunggu menahan kuota dan klaim BIB tanpa expiry; scheduler hanya mengakhiri hold pengisian. Valid menerbitkan tiket sekali; penolakan melepas nomor otomatis belum terbit, mempertahankan pesanan khusus Undangan. Admin tidak dapat menurunkan kuota/batas di bawah tiket + hold aktif + pengajuan menunggu, atau mengubah draf yang sedang diajukan. Tinjau FAQ panitia secara manual.

Rollback migration ditolak di non-testing bila sudah ada pengajuan. Aplikasi sebelum rilis ini tidak memahami status reservasi `submitted` dan tidak aman untuk menerima mutasi pada database yang sudah memuat pengajuan: hentikan semua mutasi lalu gunakan rilis yang kompatibel atau pulihkan backup terencana. Tidak menghapus tabel/menomori ulang BIB untuk rollback.

## Rilis kode BIB gender/kategori — 5 November 2026

Backup database terenkripsi dengan APP_KEY yang sama, hentikan mutasi saat rollout, lalu jalankan `php artisan migrate --force` sebelum source/bundle baru menerima trafik. Migration `2026_11_05_000011_add_ticket_bib_codes` menambahkan kolom nullable dua karakter dan constraint M/F + 1/2/5. Backfill membaca gender terenkripsi dan alokasi tiket lama; hanya kolom baru yang diperbarui. APP_KEY yang salah/ciphertext rusak membatalkan migrasi. Gender kosong/tidak dikenal tidak ditebak; label lama tetap angka dasar. Tidak memutar QR/token akses, mengubah nomor/counter atau memesan kapasitas baru.

Format tampilan memakai snapshot kode + spasi + angka dasar; semua query kapasitas/keunikan masih memakai angka dasar. Terapkan source, bundle, worker dan scheduler pada rilis yang sama. Rollback kolom kode hanya menghilangkan tambahan kode, tidak menghapus atau menomori ulang BIB dasar; kembalikan source yang kompatibel bersamaan. Kode 1 untuk Parade bersifat sementara; jangan mengubah tiket terbit tanpa keputusan migrasi eksplisit. Uji ulang tiket/PNG, lookup NIK, pencarian BIB lengkap/angka, ekspor, scanner dan display sebelum membuka trafik.


## Rilis 5 November 2026 — master instansi Undangan

Backup PostgreSQL terenkripsi dan pertahankan APP_KEY/HMAC sebelum `php artisan migrate --force`. Migration `2026_11_05_000012` membuat prefix instansi nullable serta menambah unique `name_key` untuk kapital/spasi yang dinormalisasi. Tidak mengubah nama/prefix/counter lama, referensi peserta, BIB, token QR, atau expiry. Untuk nama lama yang sama setelah normalisasi, ID pertama menjadi kanonis; record lain tetap utuh dengan name_key NULL dan tetap dapat dirujuk target lama. Tidak menggabungkan atau memindahkan data otomatis.

Rilis source dan bundle React bersama pada aplikasi, worker, dan scheduler; tidak ada dependensi atau layanan baru. Pastikan volume storage privat yang persisten dan dapat ditulis tersedia pada aplikasi: `storage/app/private/institution-imports`. Pratinjau JSON terikat admin/sesi, berlaku 30 menit, dan file kedaluwarsa dibersihkan saat unggahan berikutnya; file Excel asli tidak disimpan. Jangan publikasikan direktori privat ini. Pada beberapa replika aplikasi, gunakan storage privat bersama agar pratinjau dapat dibaca saat konfirmasi. Batas upload PHP/Nginx harus mengizinkan file 5 MB beserta overhead multipart.

Setelah upgrade, admin membuka Instansi → Unduh Template Excel → Periksa Pratinjau → Konfirmasi Impor. Siapkan master aktif sebelum tautan Undangan baru yang membebaskan pilihan instansi dibagikan. Target teks lama tetap kompatibel; tidak memerlukan pemetaan massal. Umum dan konfigurasi prefix dua jalur tetap sama.

Rollback migration ditolak pada environment non-testing bila sudah ada instansi baru tanpa prefix. Jangan mengarang prefix, menghapus instansi, atau memaksa rollback; pertahankan skema dan gunakan rilis kompatibel atau pemulihan terencana. Backup lokal sebelum migrasi: `storage/app/private/backups/before-institution-directory-20261105-024857.dump.enc` (0600, AES-256-CBC/PBKDF2 menggunakan APP_KEY). Checksum/jumlah 10 tabel lama sama setelah mengabaikan name_key baru; pemulihan backup belum diuji. Ini bukan bukti deployment VPS sudah dilakukan.


## Rilis 5 November 2026 — draf Undangan empat isian

Rilis source dan bundle frontend bersama pada aplikasi/worker/scheduler. Tidak memerlukan migration, dependensi, atau reset database. Draf baru memakai draft_data terenkripsi sebagai penanda meskipun draft_identity_id masih NULL; NIK diikat saat peserta mengirim pengajuan. Admin hanya mengirim batch/nama/instansi/nomor khusus, dan data pribadi ditolak pada endpoint simpan draf. Masa berlaku draf baru mengikuti closes_at batch; perubahan jadwal melalui admin menyelaraskan expires_at draf baru secara transaksional. Draf lama dengan allocation_id tetap mempertahankan kategori/expiry asal sampai revisi eksplisit; NIK/data lama tidak dihapus.

Jangan menjalankan penulisan dengan rilis lama yang menganggap semua draft_identity_id NULL sebagai Undangan kelompok setelah draf baru dibuat. Gunakan rilis kompatibel bila perlu rollback aplikasi. Tidak ada migrasi data peserta pada rilis ini; pengujian mutasi hanya pada database uji. Bagikan tautan secara pribadi karena belum terikat NIK sampai pengajuan dikirim. QA domain/Turnstile production, HP fisik dan rebuild/deploy VPS belum dilakukan.


## Rilis 5 November 2026 — pengisian Undangan tanpa timer

Tidak ada perubahan skema/dependensi atau kebutuhan migration baru. Deploy source dan bundle React bersama pada aplikasi, worker, dan scheduler. POST `/reservasi-undangan` kini menerima formulir lengkap serta persetujuan dan Turnstile registration, lalu menyimpan pengajuan; request tahap awal dari bundle lama ditolak validasi dan perlu reload. Umum tetap memakai endpoint/timer sebelumnya.

Service memakai lock acara yang sama untuk reserve+submit dalam transaksi tunggal: tidak ada hold baru yang menetap sebelum peserta mengirim, dan kegagalan membatalkan identitas/reservasi/nomor baru. Tidak menghapus/mengubah hold lama secara massal. Konfirmasi lama tetap tersedia sampai expiry asal. Pengiriman baru dapat mengganti hold aktif milik sesi dan Undangan yang sama secara atomik, dengan pemeriksaan ulang jadwal/grant. Pending tetap tidak kedaluwarsa dan hanya keputusan admin menerbitkan tiket/QR.

Data isian belum dikirim hanya berada dalam state komponen browser; tidak ada penyimpanan NIK/alamat/kesehatan ke localStorage. Formulir yang sedang diisi tidak ditutup oleh refresh parsial status saat kuota berubah. Retry pengajuan milik sesi/tautan sama tidak memerlukan Turnstile atau EMSIFA ulang setelah keberhasilan; akses sesi lain tetap ditolak. Tinjau FAQ tersimpan secara manual agar penjelasan 10 menit hanya untuk Umum. QA production Turnstile/domain, HP fisik, load test, rebuild/deploy Docker/Coolify/VPS belum dilakukan.


## Rilis 5 November 2026 — paket pendamping Undangan

Backup PostgreSQL terenkripsi sebelum `php artisan migrate --force`. Migration `2026_11_05_000013_link_companion_reservations` menambahkan parent_reservation_id nullable, self foreign key restrict-delete, unique satu pendamping per utama, serta check bukan dirinya sendiri. Record lama tetap NULL dan tidak diubah menjadi pasangan. Tidak perlu reset database, dependensi, atau layanan tambahan. Rilis source, bundle produksi, worker dan scheduler bersamaan; hentikan mutasi selama upgrade skema.

Admin tetap membuat draf empat isian. Peserta dapat memilih satu pendamping; grup memerlukan dua penggunaan dan alokasi dua slot. Draf pribadi menaikkan max_uses dari 1 ke 2 hanya di transaksi paket sukses dan tetap mengikat satu utama. Jangan mengedit batas secara manual untuk memisahkan keputusan pasangan. Uji data sintetis: kirim dua peserta → satu baris validasi → dua detail privat → satu keputusan → dua QR, lookup masing-masing NIK dan dua pemindaian terpisah. Jawaban disabilitas terenkripsi, tidak ditambahkan ke ekspor atau QR.

Jangan rollback ke penulis lama yang tidak memahami parent_reservation_id: keputusan satu peserta dapat memecah paket. down() menolak pada non-testing jika hubungan sudah dipakai; pertahankan skema dan gunakan rilis kompatibel atau pemulihan terencana. Backup lokal pra-migrasi: `storage/app/private/backups/before-companions-20261105-081952.dump.enc`, izin 0600, AES-256-CBC/PBKDF2 menggunakan APP_KEY. Jumlah/checksum 12 tabel lama sama setelah mengabaikan kolom hubungan baru. Backup tidak dipublikasikan; APP_KEY disimpan terpisah dan harus dipertahankan. Restore backup, image Docker dan deployment VPS belum diuji untuk rilis ini.


### Penyesuaian Cek Tiket pasangan — 5 November 2026

NIK peserta utama yang menyatakan disabilitas dan membawa pendamping menampilkan dua tiket/QR setelah Valid, termasuk unduhan terpisah. NIK pendamping tetap satu tiket. Keputusan diambil dari flag terenkripsi dan hubungan reservasi tersimpan; tidak menerima ID pendamping dari browser atau memperlihatkan jawaban privat. Akses berbasis NIK kini mencakup tiket pendamping pada kondisi tersebut, sehingga pemegang NIK utama dapat membuka keduanya. Turnstile, batas percobaan dan grant sesi 15 menit tetap berlaku.

Tidak ada migration, dependensi atau perubahan database peserta untuk revisi lookup ini. Rilis controller/source dan bundle terbaru bersama; jalankan build ulang image jika memakai Docker. QA browser memakai bundle produksi/data sintetis pada loopback, bukan database peserta atau domain production.

## Kode BIB Integrity Parade menjadi 2 — 6 November 2026

Gunakan source dan bundle terbaru lalu jalankan `php artisan migrate --force` setelah backup terenkripsi. Migration `2026_11_06_000017_use_2k_bib_code_for_integrity_parade` hanya mengganti `tickets.bib_code` M1→M2/F1→F2 pada alokasi Integrity Parade. Nomor BIB dasar, urutan/prefix, klaim nomor khusus, tiket/QR/token, data pribadi dan kode kosong dipertahankan. Kode 2 kini dipakai untuk INCLUSIVE RUN 2K dan Integrity Parade; kategori acara tetap berbeda. Database lokal workspace sudah dimigrasikan. Migrasi data ini tidak mengembalikan kode sementara saat rollback; pemulihan historis memerlukan backup terencana. PNG tiket Parade yang sudah diunduh perlu diunduh ulang untuk menampilkan kode baru.

## Tiga seri BIB dengan default 5/9/7 — 6 November 2026

Setelah backup terenkripsi, jalankan `php artisan migrate --force` bersama source/bundle terbaru. Migration `2026_11_06_000018_add_inclusive_bib_series` menambahkan seri `inclusive` default 7 dan mengganti default lama 52→5/53→9 hanya jika seri belum dipakai dan masih memakai nilai bawaan lama. Prefix kustom/yang sudah digunakan tidak ditulis ulang; hold, pengajuan, tiket, QR dan klaim lama tetap. Konflik prefix 7 dengan seri lain membatalkan migration dan perlu peninjauan konfigurasi. Setelah seri inclusive dipakai, rollback ditolak di lingkungan aplikasi. Instalasi baru memakai Umum 5, Undangan 9 dan seri bersama disabilitas/pendamping 7. Database lokal mempertahankan Umum 53/Undangan 55 yang sudah terpakai dan menambahkan seri 7. Backup sesi ini belum diuji restore.


## Surat persetujuan orang tua/wali — 6 November 2026

Unggahan baru wajib bila usia pada `config/event.php` (`2026-12-12`) belum 17 tahun, untuk Umum, Undangan dan setiap pendamping. Tidak mengubah pengajuan/tiket lama. Tanpa migration/dependency baru; metadata memakai private_data pengajuan yang sudah terenkripsi, isi berkas dienkripsi APP_KEY pada storage/app/private/guardian-consents. Metadata tidak disalin ke tiket atau ekspor Excel. Hanya admin aktif dapat mengunduh lampiran melalui endpoint berotorisasi dan teraudit.

Build ulang app/web agar php.ini dan nginx.conf terbaru aktif: upload_max_filesize=5M, post_max_size=12M dan client_max_body_size=12m (paket dua lampiran masing-masing 5 MB). Untuk php artisan serve di host, sesuaikan PHP host juga; contoh: `php -d upload_max_filesize=5M -d post_max_size=12M artisan serve`. Proxy Coolify juga harus mengizinkan body 12 MB. Volume private_data harus dipertahankan lintas rilis. Jika sebelumnya ada file privat pada container lama, cadangkan dan pindahkan isinya sebelum mengaktifkan volume kosong; mount tidak otomatis mengambil data dari container yang sudah berjalan. .dockerignore mengecualikan storage privat agar surat/backup tidak masuk image.

Berkas baru dikirim bersama formulir akhir: memilih file, batal, atau expiry pada browser tidak membuat file aplikasi permanen. Kegagalan kirim/paket dan retry menghapus berkas kiriman yang tidak dipakai. Scheduler harian `app:prune-guardian-consents` membersihkan berkas tanpa referensi yang berumur lebih dari 24 jam (misalnya proses mati sebelum commit); tidak menghapus berkas pengajuan menunggu/valid/ditolak. Kebijakan retensi pengajuan belum ditetapkan panitia. Jalankan scheduler dengan volume dan APP_KEY yang sama. Kehilangan volume atau APP_KEY membuat lampiran tidak dapat dipulihkan dari database saja. Jangan kembali ke rilis lama yang mengirim seluruh private_data ke detail tanpa whitelist lampiran.

Contoh surat dapat dicetak dari /documents/contoh-persetujuan-wali.html. Pemeriksaan otomatis memeriksa usia, format dan ukuran berkas; isi dan tanda tangan tetap diperiksa admin. Docker/image, proxy upload 12 MB, backup/restore volume dan deployment VPS belum diverifikasi untuk rilis ini.


## Revisi 7 November 2026 — Scan photobooth langsung tampil

Rilis controller/service dan bundle frontend bersama, lalu muat ulang halaman operator serta display yang sudah terbuka. Tidak ada migration, dependency, perubahan token QR, environment atau konfigurasi booth baru. Endpoint antrean operator sekarang langsung mengaktifkan poster dalam transaksi yang sama; tombol manual tetap untuk antrean lama/riwayat. Monitor masih polling sekitar satu detik. Hindari scan berikutnya sebelum foto selesai karena poster langsung diganti.

Scanner USB/Bluetooth harus dikonfigurasi mode keyboard/HID dengan akhiran Enter atau Tab, mengirim token QR tiket tanpa prefix tambahan. Browser harus aktif; fokus dalam isian lain tidak ditangkap otomatis. Kamera memerlukan HTTPS/izin browser dan tetap aktif hanya selama halaman operator terbuka; hentikan bila tidak digunakan. Uji perangkat kamera/scanner acara dan latensi monitor pada domain HTTPS sesudah redeploy. Tes otomatis menggunakan mock kamera/keyboard dan concurrency PostgreSQL lokal, bukan sertifikasi perangkat keras atau load test VPS. Audit booth.scanned menyimpan receipt retry terenkripsi tanpa token QR; jangan menghapus audit operasional sebagai cara memperbarui rilis.
