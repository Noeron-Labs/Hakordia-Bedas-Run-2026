# Laporan uji beban production HAKORDIA BEDAS RUN 2026

Tanggal: **7 November 2026**, sekitar **02.05–02.17 WIB**.

Target: https://hakordiabedasrun2026.noeronlabs.cloud/

Status: **uji baca selesai; belum lulus kesiapan war tiket ribuan orang**.

## Kesimpulan untuk keputusan publikasi

**Jangan menjadikan hasil ini sebagai persetujuan pembukaan war tiket untuk ribuan peserta serentak.** Pada target 50 request/detik untuk status pendaftaran, p95 mencapai **6,93 detik** dan pengujian berhenti otomatis. Uji campuran dengan target 20 request/detik menghasilkan **17 timeout dari 979 request (1,74%)**, dengan batas waktu klien 8 detik. Tidak diperlukan restart untuk memulihkan layanan.

Beban 5 request/detik campuran dan 25 request/detik status berhasil pada pengujian singkat. Hasil 10 request/detik bervariasi: p95 awal 2,45 detik, pengulangan 0,37 detik. Karena variasi tersebut, angka tertinggi yang lulus **bukan kapasitas aman berkelanjutan**.

Teramati **CPU steal hingga 82%** pada satu sampel host dan peringatan batas worker PHP-FPM tercapai. RAM tetap longgar. Ini alasan untuk menyelidiki ketersediaan CPU VPS dan antrean aplikasi, bukan langsung menambah worker atau RAM. Penyebab tunggal timeout belum dibuktikan; waktu jaringan/host bersama juga berpengaruh.

## Lingkungan yang diperiksa

| Komponen | Kondisi aktual |
|---|---|
| Server | VPS Hostinger, 4 vCPU, RAM 15.992 MiB, swap 0 |
| Disk root sebelum uji | 193 GB, terpakai 25 GB (13%) |
| Pemakaian awal | RAM terpakai sekitar 2,9 GB; MemAvailable sekitar 13 GB |
| Layanan lain | Coolify, proxy, dan beberapa aplikasi/database lain berbagi VPS |
| Aplikasi | PHP 8.4.27, Laravel, Nginx, PostgreSQL, Redis |
| PHP-FPM efektif | dynamic; max_children 12; start_servers 3; max_spare_servers 5 |
| Cache/session | Cache Redis; session database |
| Runtime | production; debug false; Turnstile bypass false |
| Cache Laravel | config_cached false; routes_cached false |
| PostgreSQL | max_connections 100; sekitar 1 koneksi aplikasi saat tenang |
| FPM status/queue | Endpoint status belum dikonfigurasi; kedalaman antrean FPM tidak diukur langsung |
| Fingerprint Inertia | b115cb2540a7b817b5e1f1b78d1119fc |

SHA-256 LandingHeader.tsx, Registration.php, Operations.php dan docker/fpm.conf pada container cocok dengan source lokal v0.2.0. Label commit image tidak tersedia; pemeriksaan empat berkas ini bukan pembuktian seluruh image identik byte demi byte.

DNS A saat diperiksa mengarah langsung ke IP VPS. Respons tidak menunjukkan header CF-Cache-Status. Pemanfaatan proxy/cache Cloudflare belum terbukti aktif dan tidak diasumsikan melindungi beban origin.

## Metode dan batas pengujian

- Generator **Grafana k6 v2.3.0** berjalan di Mac, terpisah dari VPS. Binary resmi diverifikasi dengan checksum rilis; tidak memasang pembangkit beban pada VPS.
- Trafik melalui domain HTTPS publik, dari satu koneksi internet/satu sumber IP. Tidak memakai pemalsuan IP, bypass WAF, atau perubahan firewall.
- Executor constant-arrival-rate: angka target adalah request/iterasi per detik, **bukan jumlah pengunjung bersamaan**. Satu iterasi mengirim satu GET.
- Campuran: 70% GET /, 20% GET /daftar, 10% GET /cek-tiket. Pembagian memakai nomor iterasi global. Setiap VU memiliki cookie jar sendiri; cookie mengikuti reset iterasi bawaan k6. Ini tidak memodelkan ribuan session browser yang menunggu serentak.
- Status: GET / dengan header Inertia dan partial data options,server_time, seperti pemuatan ulang status beranda. Komponen Home dan bentuk props diperiksa.
- Respons harus HTTP 200 **dan komponen/isi halaman yang benar**. Tidak menganggap halaman error atau penolakan sebagai sukses.
- Target p95 baca <1.000 ms, kegagalan <1%, valid_page >99%, dropped_iterations 0. Penghentian otomatis juga dipasang untuk p95 >5.000 ms, error atau isi tidak valid setelah masa evaluasi awal.
- Monitoring SSH: vmstat, MemAvailable, Docker stats, statistik aktivitas/lock/deadlock PostgreSQL, Redis INFO, status restart/OOM. Sampling beberapa detik; bukan tracing setiap request.
- Pada uji campuran 20 request/detik, 100 VU sudah dialokasikan sejak awal. Batas maksimum 100 tetap tercapai ketika request melambat. Pengujian lain memakai alokasi VU bertahap sesuai laju.
- Tidak mengunduh seluruh gambar/video/font per iterasi. Ini **kapasitas HTTP dinamis**, bukan pengukuran LCP/render browser atau kapasitas distribusi video.

## Hasil pengujian

| Skenario | Target req/dtk | Durasi | Request | Req/dtk terukur | p95 ms | p99 ms | Gagal | Iterasi tidak dimulai |
|---|---:|---|---:|---:|---:|---:|---:|---:|
| Awal campuran | 1 | 10 dtk | 10 | 1.00 | 263.23 | 275.66 | 0.00% | 0 |
| Campuran | 5 | 30 dtk | 150 | 5.00 | 256.31 | 333.09 | 0.00% | 0 |
| Awal status | 1 | 10 dtk | 11 | 1.07 | 150.35 | 168.30 | 0.00% | 0 |
| Campuran pertama | 10 | 30 dtk | 295 | 9.80 | 2451.54 | 3053.48 | 0.00% | 6 |
| Status | 25 | 30 dtk | 750 | 24.91 | 223.26 | 316.22 | 0.00% | 0 |
| Status — dihentikan | 50 | ~20 dtk; target 30 | 623 | 31.16 | 6928.88 | 7436.61 | 0.00% | 140 |
| Campuran ulang | 10 | 30 dtk | 301 | 9.99 | 366.52 | 668.66 | 0.00% | 0 |
| Campuran — dihentikan | 20 | ~54 dtk; target 60 | 979 | 18.13 | 1936.26 | 8000.28 | 1.74% | 1 |

Total request pada delapan eksekusi k6: **3,119**. Probe kesehatan/recovery dan pemeriksaan awal berada di luar hitungan ini.

p95 adalah waktu di bawahnya 95% sampel berada. Angka http_req_duration mencakup kirim/tunggu/terima HTTP; tidak mencakup seluruh DNS/TCP/TLS, unduh aset, atau render halaman. Req/dtk terukur dapat berbeda dari target karena respons lambat, penghentian, dan waktu penyelesaian request terakhir.

Dropped iterations berarti **generator tidak dapat memulai jadwal iterasi** dengan VU yang tersedia. Itu bukan jumlah HTTP 500 atau bukti bahwa server menolak request sebanyak itu. Alokasi generator dan perlambatan respons sama-sama memengaruhinya; jangan menyebutnya kehilangan tiket.

Semua respons yang lolos pemeriksaan adalah HTTP 200 dengan halaman/props sesuai. Pada uji campuran 20 request/detik terdapat 17 pesan request timeout, sejalan dengan jumlah request gagal. Tidak ditemukan respons HTTP 5xx dalam hasil yang diterima. Tidak ada request POST reservasi atau penerbitan tiket selama uji ini.

## Temuan server dan pemulihan

1. **Lonjakan latensi sudah terlihat pada beban baca puluhan request/detik.** Status 50 request/detik tidak memenuhi target; kenaikan menuju 100/200 request/detik dan simulasi ribuan kedatangan tidak dilanjutkan. Uji lebih rendah diulang untuk memeriksa variasi dan pemulihan.
2. **CPU steal tinggi:** maksimum 82% dari 81 sampel vmstat. Pada sampel 19.10.01 UTC / 02.10.01 WIB, idle 0%, user 11%, system 7%, steal 82%. Steal menunjukkan waktu vCPU yang tidak tersedia bagi guest karena penjadwalan hypervisor. Sampel ini perlu dikonfirmasi ulang dan dibawa ke penyedia VPS; tidak membuktikan apakah penyebabnya noisy neighbor, pembatasan paket, atau kondisi host lain.
3. **Worker:** setidaknya satu peringatan max_children tercapai ditemukan dalam jendela log yang mencakup uji. Queue depth tidak tersedia, sehingga jumlah request mengantre tidak diklaim.
4. **Memori:** MemAvailable minimum sekitar 12.56 GiB selama sampling. Penambahan RAM belum didukung temuan ini.
5. **Database:** maksimum 10 koneksi ke database aplikasi terlihat pada sampling, maksimum 6 aktivitas query aktif; tidak ada lock wait yang tertangkap dan deadlock tetap 0. Ini hanya alur baca; tidak membuktikan lock reservasi aman dari bottleneck saat war.
6. **Redis:** rejected_connections dan evicted_keys tetap 0 pada sampel. Tidak ada perubahan konfigurasi Redis.
7. **Container:** app, web, worker, scheduler, PostgreSQL dan Redis tetap running; restart count 0 dan OOM false pada pemeriksaan akhir.
8. **Recovery:** probe beranda pertama setelah kegagalan masih 5,27 detik; probe berikutnya 0,16 detik, probe akhir **HTTP 200 / 0,23 detik**. /up kembali HTTP 200 sekitar 0,08 detik. /up hanya bootstrap, bukan verifikasi mendalam seluruh dependensi.
9. **Konfigurasi cache:** config dan route cache Laravel belum aktif pada container yang diperiksa. Pengaktifan perlu dilakukan terencana pada setiap container PHP dengan environment benar, lalu ukur ulang; jangan menganggapnya otomatis menyelesaikan masalah.

Docker CPU% memakai satu core sebagai 100% dan sampel tiap container tidak selalu persis serentak. Persentase antarcontainer tidak dijumlahkan sebagai pengukuran total CPU host; temuan steal menggunakan vmstat host.

## Dampak terhadap war tiket

Sebagai ilustrasi beban, 1.000 halaman yang memeriksa status setiap 30 detik menghasilkan sekitar **33 request/detik**, sedangkan 3.000 halaman sekitar **100 request/detik**, belum termasuk pembukaan halaman, refresh serentak, dan klik reservasi. Saat pergantian jadwal, request dapat terkumpul lebih rapat daripada rata-rata ini.

Pengujian ini belum membuktikan batas aman untuk 1.000–3.000 peserta. Skenario mutasi bahkan memiliki tambahan validasi Turnstile, session, transaksi kuota/BIB dan lock bersama. Lulus GET tidak boleh diterjemahkan menjadi lulus war tiket.

## Rekomendasi sebelum pembukaan

Urutan yang disarankan:

1. **Periksa CPU VPS terlebih dahulu.** Ulang vmstat pada waktu tenang dan beban moderat; laporkan timestamp dan steal tinggi ke Hostinger. Periksa juga konsumsi aplikasi lain. Jangan memutuskan upgrade hanya dari ukuran RAM.
2. **Profilkan jalur status dan beranda.** Ukur query/connection churn, query kapasitas berulang, session database, dan antrean FPM di staging. Status publik dapat dievaluasi untuk cache singkat dan jitter polling agar tidak serentak. Validasi kuota/BIB tetap harus membaca PostgreSQL secara transaksional.
3. **Terapkan cache konfigurasi/rute secara benar pada rilis berikutnya**, untuk app/worker/scheduler dengan environment yang sama. Ukur hasil sebelum menaikkan jumlah worker; worker lebih banyak saat CPU tidak tersedia dapat memperpanjang antrean.
4. **Pastikan distribusi aset melalui CDN bila dipakai.** Pertahankan no-store untuk halaman/data privat. Jangan mengaktifkan Cache Everything untuk formulir, tiket, undangan atau endpoint pendaftaran.
5. **Uji mutasi pada lingkungan terisolasi:** rilis setara, data sintetis, database/kuota terpisah, Turnstile uji yang sesuai hostname/action. Ukur reservasi Umum, pengajuan, retry dan rebutan slot dengan HTTP/session/CSRF yang benar. Jangan mematikan Turnstile production untuk pengujian.
6. Setelah perbaikan, ulangi ramp, spike pembukaan, dan beban berkelanjutan 30–60 menit pada target yang disepakati. Pertimbangkan antrean masuk bila kapasitas terukur belum memenuhi lonjakan yang diperkirakan.

Tidak ada tuning, pemasangan layanan baru, restart, deployment, perubahan kuota, atau perubahan proteksi production yang dilakukan dalam sesi ini.

## Data dan penutupan akses

- Jumlah awal dan akhir tetap sama: 4 tiket, 6 reservasi, 5 pengajuan, 2 batch, 2 alokasi. Ini dataset kecil; hasil belum mewakili database dengan ribuan peserta.
- Tidak membaca nama/NIK/kontak peserta, tidak mengirim pendaftaran, tidak mengubah jadwal, BIB, kuota atau status pengambilan. Session teknis GET dapat dibuat oleh aplikasi dan mengikuti pembersihan normal Laravel.
- Semua generator beban dan proses monitoring pengujian dihentikan. Koneksi SSH dan ControlMaster yang dibuat agen ditutup. Sesi terminal SSH milik pengguna tidak ditutup.
- Password tidak disimpan dalam source, laporan atau file environment. **Pengguna dapat mengganti password VPS sekarang.** Mengganti password tidak otomatis memutus sesi SSH lama; tinjau sesi yang masih aktif bila diperlukan.
- Output mentah dan skrip sementara berada di tmp/load-test-2026-11-07/ yang diabaikan Git. Laporan ini disertakan dalam pembaruan repositori 8 November 2026.

## Batas verifikasi

Belum dilakukan: POST reservasi/pengajuan, simulasi ribuan pengguna serentak, soak 30–60 menit, pengujian multi-IP/region, kapasitas pengiriman aset/video penuh, dampak Turnstile/EMSIFA di bawah beban, failover, restart Redis, atau uji ketahanan transaksi production. Tidak ada klaim aman publish untuk war tiket sebelum tahap tersebut dan masalah latensi diselesaikan.

Rujukan alat: [k6 arrival-rate](https://grafana.com/docs/k6/latest/using-k6/scenarios/concepts/arrival-rate-vu-allocation/), [k6 thresholds](https://grafana.com/docs/k6/latest/using-k6/thresholds/).
