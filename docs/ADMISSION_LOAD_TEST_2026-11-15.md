# Laporan antrean sebelum pendaftaran dan uji beban

**HAKORDIA BEDAS RUN 2026 — 15 November 2026 (WIB)**

Pembaruan 08.17 WIB: [uji lanjutan 10.000 sesi](ADMISSION_10000_TEST_2026-11-15.md) dihentikan karena CPU tinggi dan respons 503 antrean; 10.000 sesi belum lulus. Kelulusan 4.000 sesi dalam laporan ini tidak menjadi jaminan kapasitas 10.000.

Gerbang sudah aktif di production sejak **04.03.52 WIB**: maksimum **40 pengguna aktif pada pendaftaran Umum**, dengan laju maksimum **1 pengguna baru per detik**. Pengunjung lain menunggu berdasarkan urutan yang tersimpan di Redis. Landing, Cek Tiket, Undangan dan petugas tidak masuk gerbang Umum.

Konfigurasi ini lulus pengujian 4.000 sesi logis yang mengantre dan sebagian mendaftar secara bertahap pada stack terisolasi di VPS yang sama. **Hasil ini bukan bukti 4.000 POST serentak, bukan batas seluruh pengunjung website, dan bukan jaminan bebas downtime.**

## 1. Perubahan yang diterapkan

- Ruang tunggu statis menampilkan posisi dan masuk otomatis saat server memberi izin. Polling setiap 15–20 detik, jeda awal acak hingga 10 detik dan backoff saat gagal; refresh tidak membuat nomor baru selama cookie/state masih berlaku.
- Nginx memeriksa GET `/daftar` dan POST `/reservasi` sebelum meneruskan ke Laravel. Middleware aplikasi memeriksa ulang izin; mengirim POST langsung, cookie palsu atau header partial tidak memberikan akses.
- Redis menyimpan FIFO, kapasitas, masa berlaku serta ikatan izin ke reservasi melalui Lua atomik. Cookie berisi ID acak bertanda tangan HMAC, bukan NIK. Gunakan APP_KEY asli; tidak membuat kunci baru.
- Pool PHP-FPM khusus antrean maksimum **4 worker**, terpisah dari pool Laravel maksimum **12**. Pemeriksaan antrean memakai Predis yang sudah terpasang, koneksi persisten terpisah dan EVALSHA dengan fallback NOSCRIPT, tanpa boot Laravel atau membuka sesi PostgreSQL.
- Izin awal berlaku 120 detik dan mendapat perlindungan singkat saat request diproses. Setelah reservasi, izin mengikuti expiry database asal dengan tambahan perlindungan pemrosesan; **waktu pengisian di database tidak diperpanjang**. Izin dilepas sesudah pengiriman/batal, terikat ID reservasi agar tab lama tidak melepas izin baru.
- Konfirmasi/upload dan Undangan tidak diberi gerbang baru. Hold lama memakai cookie prioritas terautentikasi serta pemeriksaan pemilik di database. State antrean hilang menahan pengunjung baru sampai `admission:prepare`, yang memperhitungkan hold Umum lama secara idempoten.

Antrean tidak memesan kuota atau menerbitkan tiket. PostgreSQL tetap memutuskan NIK, kuota, BIB, pengajuan dan penerbitan QR setelah validasi admin. Posisi antrean bukan jaminan mendapat tiket; ketersediaan tetap diperiksa pada alur pendaftaran.

## 2. Lingkungan dan metode

**Host:** 4 vCPU, RAM sekitar 16 GiB, masih menjalankan HAKORDIA, Noshy, aplikasi lain, Docker dan Coolify. Tidak mereset VPS atau menghapus layanan lain.

**Stack uji:** database `hakordia_admission_test`, Redis, jaringan, volume unggahan, kunci dan fixture sintetis terpisah. Hanya port loopback `127.0.0.1:18085`; tidak menerima peserta nyata. Runtime menggunakan image dasar VPS dan source terbaru. Pembatasan CPU/memori:

| Komponen uji | CPU | Memori |
| --- | ---: | ---: |
| App dan dua pool FPM | 1,5 | 1.536 MiB |
| PostgreSQL | 0,5 | 512 MiB |
| Redis | 0,2 | 192 MiB |
| Nginx | 0,2 | 128 MiB |

Generator Python standard library berjalan dengan prioritas rendah pada host yang sama. Setiap sesi memiliki cookie sendiri; seluruhnya memakai IP sintetis bersama untuk memeriksa jaringan bersama. Maksimum **80 request HTTP sedang berlangsung**, dengan penjadwalan polling/think time sehingga 4.000 sesi tetap hidup. Ini memodelkan orang yang menunggu/mengisi, bukan 4.000 koneksi yang mengirim formulir pada satu saat.

Alur: antre → izin → formulir → reservasi → refresh → empat pilihan wilayah → jeda pengisian 25–65 detik → kirim → retry idempoten. Pengunjung belum masuk berhenti dipanggil setelah durasi arus uji; peserta yang sudah masuk diberi waktu menyelesaikan pengisian. Tahap pilot 500 sesi belum memakai drain tersebut, sehingga hasil penyelesaiannya tidak dibandingkan sebagai throughput.

Target penerimaan: tidak ada error HTTP tak terduga/5xx, p95 operasi utama di bawah 2 detik, jumlah pengguna aktif tidak melewati batas, dan integritas pengajuan/kuota/BIB tetap benar. CPU, steal dan memori diambil setiap sekitar lima detik. Generator dihentikan bila memori tersedia kurang dari 2.500 MiB, atau tiga sampel berturut-turut menunjukkan CPU sibuk >90%/steal >50%.

Peralatan: Docker, Python HTTP/thread pool dan assertions, metrik `/proc`, PHPUnit dengan PostgreSQL/Redis nyata, Node test runner, TypeScript/Vite, tes FastCGI/Nginx sintetis, Chrome headless/Playwright, curl dan OpenSSL. Tidak memasang dependensi atau layanan baru.

## 3. Hasil pengujian beban

| Tahap | Sesi | Arus / total termasuk penyelesaian | Batas aktif | HTTP | Pengajuan Umum selesai + retry | 5xx |
| --- | ---: | --- | ---: | ---: | ---: | ---: |
| Pilot | 500 | 60 / 60 detik | 60 | 2.376 | 3 | 0 |
| Menengah | 2.000 | 90 / 154 detik | 60 | 13.062 | 77 | 0 |
| Awal 4.000 | 4.000 | 180 / 247 detik | 60 | 46.805 | 149 | **19** |
| Setelah tuning | 4.000 | 180 / 247 detik | **40** | 42.021 | 112 | **0** |
| Kode final | 4.000 | 120 / 183 detik | **40** | 28.540 | 68 | **0** |
| Bersamaan Undangan | 4.000 | 90 / 164 detik | **40** | 21.527 | 59 | **0** |

**Kegagalan awal tidak diabaikan.** Sembilan belas 503 terjadi pada pemeriksaan antrean; seluruh peserta yang sudah masuk tetap dapat mengirim. Pool antrean 3 worker mencapai batas; p95 reservasi juga mencapai 3.075 ms. Konfigurasi ini tidak dipilih untuk production.

Perbaikan: koneksi Redis persisten dengan identitas koneksi terpisah, EVALSHA, pool antrean 4 worker, polling lebih jarang dan kapasitas aktif diturunkan menjadi 40. Tiga tahap terakhir menghasilkan **92.088 request tanpa 5xx** pada alur Umum. Jumlah aktif teramati tidak melebihi 40. Penurunan kapasitas memang mengurangi laju penyelesaian dan menambah waktu menunggu; tujuannya menyisakan kapasitas untuk peserta yang sedang mengisi serta layanan lain.

Latensi **kode final**, 4.000 sesi (milidetik):

| Operasi | p95 | p99 | Maksimum |
| --- | ---: | ---: | ---: |
| Status antrean | 174 | 362 | 999 |
| Membuka formulir | 527 | 1.240 | 1.240 |
| Reservasi | **1.321** | 2.453 | 2.453 |
| Refresh hold | 587 | 1.399 | 1.399 |
| Wilayah | 327 | 786 | 1.070 |
| Konfirmasi | **602** | 806 | 806 |
| Retry konfirmasi | 225 | 746 | 746 |

Pada tahap final, CPU sibuk host memiliki median sekitar 28% dan maksimum sampel 73,73%; memori tersedia minimal sekitar **12.555 MiB**. Angka mencakup generator dan layanan lain. Steal maksimum sampel final **28,13%**; pada tahap awal pernah **68,77%**. Fluktuasi tersebut tetap menjadi risiko di luar kontrol antrean. Perbedaan p95 antara tahap tuning dan final memperlihatkan hasil pendek tidak boleh dianggap kapasitas pasti sepanjang hari.

Saat 4.000 sesi Umum berjalan pada tahap campuran, **18 pengajuan Undangan dan 18 retry** berhasil tanpa masuk antrean. Waktu pengiriman Undangan teramati sekitar **117–567 ms**. Ini bukti sampel Undangan tetap berjalan, bukan bukti burst besar Undangan serentak.

## 4. Fungsional, concurrency dan integritas

- **277 tes backend PostgreSQL, 6.146 assertion; 175 tes frontend; TypeScript; build frontend dan Docker app/web; Pint; serta tes Nginx lulus.** Suite backend mencakup aturan kuota, slot terakhir, BIB, QR dan retry yang sudah ada, ditambah gerbang baru.
- HTTP stack VPS membuktikan: akses tanpa izin ditahan, cookie/header palsu ditolak, refresh mempertahankan hold, cookie prioritas tanpa sesi pemilik tidak membuka data, hold lama bisa diteruskan, metadata antrean hilang menahan pengguna baru, dan peserta aktif tetap dapat mengirim ketika marker antrean paused. Redis sendiri tetap menyala pada uji marker hilang ini.
- Burst **4.000 GET/POST tanpa izin**, maksimum 100 request paralel, selesai sekitar **6,99 detik**: 1.334 redirect 302 dan 2.666 respons Inertia 409. Tidak ada 5xx; p95 sekitar 223 ms. Jumlah sesi Laravel tetap **460 → 460**, membuktikan burst ini tidak mencapai pembuatan sesi aplikasi.
- Setelah seluruh alur, stack sintetis memiliki **488 pengajuan**, 488 identitas pengajuan unik, 488 reservasi pengajuan unik, dan 488 klaim BIB tanpa orphan. Umum: 469 pending dari kuota 5.000; Undangan: 19 pending dari kuota 500. Tidak overselling, tidak ada hold aktif tersisa, dan tiket masih 0 karena belum divalidasi admin pada skenario HTTP tersebut.
- Chrome headless desktop **1440×900** dan mobile **390×844**: posisi terlihat, tidak ada overflow horizontal/error JavaScript, dan halaman benar-benar masuk otomatis ke `/daftar` setelah mendapat izin. Screenshot ditinjau visual. Pengujian masuk otomatis diisolasi dari cookie sesi screenshot yang sudah ditutup agar tidak menunggu pemanggilan peserta uji yang telah meninggalkan halaman.

Percobaan awal dua suite bersamaan sempat bertabrakan pada database tes lokal. Proses dihentikan dan suite diulang berurutan sampai lulus; angka kelulusan di atas berasal dari pengulangan, bukan percobaan yang bertabrakan. Production tidak menggunakan database tes itu.

## 5. Penerapan production dan pembersihan

Aktivasi **15 November 2026, 04.03.52 WIB** melalui pembaruan source/caches pada app, worker dan scheduler, serta reload graceful FPM/Nginx. Hash 35 target diperiksa; satu guard video runtime yang berbeda dari Git diperiksa dan dipertahankan. Konfigurasi efektif dipertahankan seluruhnya, dengan hanya subtree admission ditambahkan; tidak membangun ulang konfigurasi dari environment lama yang mungkin berbeda.

Tidak menjalankan migration/reset, mengganti APP_KEY/NIK_HMAC_KEY, mengubah jadwal/kuota/pendaftaran, membuat ulang container/volume production, atau menghentikan Noshy/aplikasi lain. Agregat sebelum dan sesudah penerapan tetap **274 pengajuan / 230 tiket**. Smoke HTTP membuat satu sesi anonim biasa, tanpa mengirim NIK atau pendaftaran; entri antrean probe dihapus hanya milik probe tersebut.

Pemeriksaan HTTPS dengan validasi sertifikat pada **04.05 WIB**:

| Permintaan | Hasil |
| --- | --- |
| Beranda | 200 |
| Formulir tanpa izin | 302 ke ruang tunggu |
| Formulir Inertia tanpa izin | 409 + X-Inertia-Location |
| Ruang tunggu / API status | 200 |
| Formulir sesudah izin | 200 |
| Halaman Undangan | 200 |
| Script antrean | 200 |
| Video yang sengaja diblokir selama mitigasi | 204 |

Backup source/config/cache sebelum perubahan disimpan terenkripsi di laptop, berdampingan backup sebelumnya:

`/Users/Rifqi/Backups/Noshy-Hakordia/20261115T023524WIB/production-before-admission.tar.gz.cms`

SHA-256: `81940aeeee22495e6813dc56dc6d653b09abb04b2cd204bc683f989d0fdb0553`. Transfer dan dekripsi autentikasi berhasil diperiksa. Kunci pemulihan tetap terpisah di laptop. **Ini backup konfigurasi, bukan snapshot database baru**; backup database sebelumnya tetap memiliki batas waktu 02.41 WIB.

Pada **04.16 WIB**, seluruh empat container, dua jaringan serta dua volume sintetis dihapus sesuai metadata/label; tidak memakai prune global. Tidak ada generator tersisa. App/web/PostgreSQL/Redis HAKORDIA, API/S3/PostgreSQL Noshy dan proxy healthy; worker/scheduler serta frontend lain berjalan. Pemeriksaan penutup **04.19 WIB**: beranda, ruang tunggu dan halaman Undangan HTTP 200 setelah lingkungan uji dihapus.

## 6. Operasional dan batas kesimpulan

Gunakan **ADMISSION_ENABLED=true, ADMISSION_LIMIT=40, ADMISSION_RATE=1**. Sesudah rilis/database siap, `php artisan admission:prepare` pada container app; jangan menghapus Redis/sesi untuk mereset posisi. Rincian ada pada [panduan deployment](DEPLOYMENT.md#antrean-sebelum-formulir-umum--15-november-2026).

Source **belum commit/push/rilis GitHub**. Jangan redeploy image/repo lama yang menimpa hotfix aktif. Rencana reset VPS dan deployment manual tanpa Coolify belum dilakukan; setelah perubahan infrastruktur, volume, proxy atau resource, ukur ulang kapasitasnya.

Yang belum dibuktikan:

- 4.000 POST/koneksi HTTP pada satu saat, trafik WAN terdistribusi, serta beban Internet/TLS dan unduhan seluruh aset oleh 4.000 browser baru. Generator dan target berada pada VPS yang sama; bukan benchmark kapasitas bandwidth publik.
- Stress upload file besar, tantangan/verifikasi Turnstile nyata di bawah beban, burst besar Undangan/admin, atau uji berjam-jam. Wilayah dan bypass Turnstile sintetis digunakan hanya pada stack uji.
- Perangkat HP/scanner fisik, pemulihan penuh aplikasi setelah reset, dan ketahanan terhadap DDoS/kerusakan infrastruktur. Antrean masih pada VPS, bukan edge; jaringan, proxy, Redis dan CPU steal tetap dapat menjadi titik gagal.
- Redis mati total masih dapat mengganggu cache/wilayah/rate limiting aplikasi. Perlindungan hold pada gerbang tidak menjamin semua operasi aplikasi tetap sukses ketika Redis/database/network gagal.

**Kesimpulan:** batas 40/1 terbukti lebih stabil pada skenario yang diuji dan sudah aktif, sambil mempertahankan data serta akses peserta yang memiliki hold. Pantau error 5xx, latensi, pool FPM, CPU/steal dan memori saat war; hasil ini mengurangi risiko, bukan menghapusnya.

Referensi teknis: [Laravel Redis](https://laravel.com/docs/13.x/redis), [Predis: persistent connections dan Lua](https://github.com/predis/predis/blob/main/README.md), [Redis scripting](https://redis.io/docs/latest/develop/programmability/eval-intro/).
