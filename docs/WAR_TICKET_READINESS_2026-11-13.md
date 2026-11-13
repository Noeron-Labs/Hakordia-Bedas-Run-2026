# Laporan simulasi war tiket — 13 November 2026

**Kesimpulan: belum lulus kesiapan untuk ribuan pengunjung serentak.** Aturan integritas data lulus pengujian, tetapi pengujian beban baca menemukan perlambatan dan timeout. Ada konfigurasi kepercayaan proxy production yang perlu diperbaiki sebelum pembukaan.

**Pembaruan 13 November, 17.52 WIB:** perbaikan proxy sudah diterapkan setelah persetujuan pengguna; lihat bagian 10. Hasil kapasitas di bawah berasal dari sebelum perbaikan dan belum diukur ulang.

| Informasi | Nilai |
| --- | --- |
| Website | https://hakordiabedasrun.bandungkab.go.id |
| Jadwal pembukaan yang terbaca dari server | 14 November 2026, 12.30 WIB |
| Kuota batch Umum yang terbaca | 300 slot |
| Referensi source lokal | `e6cc9b00fc6a0536c1cc31b2aead9808300d95a3` |
| Pemantauan server | 13 November 2026, 16.20–16.47 WIB, 328 sampel |
| Pemeriksaan akhir setelah pembersihan | Sekitar 16.51 WIB: beranda HTTP 200, 103 ms dari VPS |

## 1. Perlindungan data production

Sesuai instruksi pengguna, pengujian tidak melakukan reset, restore, migration, pendaftaran, persetujuan, pembatalan, atau pemindaian tiket pada database production. Beban ke website production hanya memakai GET publik. Pembacaan SQL dibatasi pada statistik dan jumlah agregat; data pribadi peserta tidak disalin ke lingkungan uji.

Seluruh transaksi sintetis dijalankan pada stack Docker terpisah dengan database, Redis, network, volume, APP_KEY dan kunci HMAC baru. Image aplikasi/web menggunakan image yang sedang berjalan di production. Tidak ada kebutuhan backup/restore production karena isolasi berhasil dilakukan. GET aplikasi tetap dapat menimbulkan penulisan teknis normal seperti sesi anonim; ini bukan jaminan database sama sekali tidak menerima penulisan.

| Agregat production | Awal | Snapshot akhir |
| --- | ---: | ---: |
| Tiket | 37 | 37 |
| Reservasi | 75 | 79 |
| Pengajuan | 75 | 79 |
| Batch | 2 | 2 |
| Alokasi | 4 | 4 |

Production tetap melayani aktivitas nyata selama pengujian. Empat reservasi/pengajuan baru tidak berasal dari transaksi uji ke production. Tidak dilakukan pemulihan snapshot yang dapat menimpa aktivitas tersebut. Pemeriksaan agregat tidak membuktikan kesamaan setiap baris sebelum/sesudah; yang dipastikan adalah tidak ada operasi perubahan peserta production dari pengujian ini.

## 2. Metode dan alat

- **PHPUnit/Artisan:** seluruh suite backend pada PostgreSQL lokal khusus `hakordia_test`, setelah verifikasi host dan nama database.
- **Pengujian frontend, TypeScript dan Vite:** seluruh suite frontend serta build produksi.
- **k6 v2.3.0:** beban HTTPS baca production bertahap dan alur HTTP pendaftaran sintetis di stack VPS terpisah.
- **Pemantauan VPS:** `/proc/stat`, memori tersedia, Docker, log PHP-FPM, statistik PostgreSQL dan probe `/up` setiap sekitar lima detik.
- **Chrome headless/Playwright:** pemeriksaan singkat beranda production pada desktop dan emulasi mobile.
- **Pemeriksaan end-to-end sintetis:** validasi admin, idempotensi, tiket/QR, unduhan PNG, race pack, photobooth, dan ekspor Excel.

Ambang beban baca: p95 di bawah 1 detik, kegagalan di bawah 1%, konten valid di atas 99%, dan tidak ada iterasi yang gagal dimulai. Penghentian dini diaktifkan ketika latensi/kegagalan memburuk atau pemantauan tidak tersedia. `p95` adalah waktu yang mencakup 95% permintaan; bukan waktu semua pengguna. `Dropped iterations` berarti generator tidak sempat memulai sebagian beban terjadwal, bukan jumlah tiket atau data yang hilang.

## 3. Hasil seluruh suite aplikasi

| Pemeriksaan | Hasil |
| --- | --- |
| Frontend | **166/166 lulus** |
| TypeScript | Lulus |
| Build frontend produksi | Lulus |
| Backend pada PostgreSQL nyata | **262/262 lulus, 5.569 assertion**, sekitar 261 detik |

Suite backend mencakup perebutan kuota, NIK/BIB unik, nomor khusus dan otomatis, pasangan utama/pendamping, retry, kedaluwarsa, validasi admin, race pack, serta lampiran wali. Hasil ini membuktikan skenario yang diuji, bukan kapasitas ribuan pengguna production.

## 4. Beban baca website production

Setiap iterasi hanya satu GET dinamis. Skenario campuran berisi sekitar 70% beranda, 20% `/daftar`, 10% `/cek-tiket`. Skenario status menggunakan partial request Inertia untuk opsi/waktu server beranda. Aset, video dan transaksi POST tidak disertakan dalam angka ini. Generator berada di laptop melalui satu IP publik.

| Skenario | Target request/detik | Request tercatat | p95 | Kegagalan HTTP | Iterasi tidak dimulai | Hasil |
| --- | ---: | ---: | ---: | ---: | ---: | --- |
| Campuran | 1 | 31 | 337 ms | 0% | 0 | Lulus |
| Campuran | 5 | 150 | 320 ms | 0% | 0 | Lulus |
| Campuran | 10 | 300 | 314 ms | 0% | 0 | Lulus |
| Campuran | 20 | 601 | 316 ms | 0% | 0 | Lulus |
| Campuran | 30 | 587 | **3.011 ms** | 0% | **21** | Gagal latensi/beban |
| Status | 1 | 31 | 282 ms | 0% | 0 | Lulus |
| Status | 10 | 301 | 384 ms | 0% | 0 | Lulus |
| Status | 25 | 751 | 294 ms | 0% | 0 | Lulus |
| Status | 50 | 179 | **5.731 ms** | **60,34% (108/179)** | **224** | Dihentikan |

Tahap normal berlangsung sekitar 30 detik. Campuran 30 dihentikan lebih awal setelah sekitar 22 detik. Status 50 dihentikan setelah sekitar 11 detik; throughput tercatat sekitar 16,2 request/detik, bukan target 50.

Pada status 50 terdapat 108 pesan kegagalan timeout pada log k6; batas timeout klien enam detik. Probe `/up` juga pernah timeout pada batas empat detik. Penghentian guard tercatat sebagai “Monitoring tidak tersedia”: satu baris stderr timeout membuat pembaca telemetry awal gagal membaca JSON terakhir. Pembaca diperbaiki untuk pemeriksaan berikutnya. Karena itu, angka tahap ini adalah **pengukuran singkat yang terpotong**, dengan timeout nyata teramati; bukan pengukuran kapasitas stabil pada 50 request/detik.

Tahap beban lebih tinggi serta simulasi langsung 4.000 virtual user **tidak dijalankan** setelah batas aman terlampaui. Sebagai ilustrasi saja, 4.000 orang yang membuka satu halaman dalam 30 detik sudah berarti sekitar 133 request halaman/detik sebelum aset, polling dan formulir. Angka pengguna tidak bisa disetarakan langsung dengan request/detik.

## 5. Kondisi server dan temuan penting

### A. Proxy aplikasi belum masuk daftar trusted proxy — prioritas pertama

Konfigurasi yang ditemukan:

```dotenv
TRUSTED_PROXIES=10.0.2.3,10.0.4.3,10.0.1.8,10.0.5.5
```

Pada network aplikasi saat pengujian, `coolify-proxy` menggunakan **10.0.7.2**, sedangkan web menggunakan 10.0.7.6. Nginx meneruskan `REMOTE_ADDR` dari `$remote_addr` tanpa aturan real-IP tambahan. IP proxy 10.0.7.2 belum ada pada daftar di atas.

Pemeriksaan framework dengan konfigurasi production dan request sintetis beralamat proxy 10.0.7.2 menunjukkan:

| Konfigurasi | IP pengunjung yang dibaca | HTTPS dikenali dari forwarded header |
| --- | --- | --- |
| Daftar saat ini | 10.0.7.2 | Tidak |
| Daftar ditambah 10.0.7.2 | IP pengunjung dari X-Forwarded-For | Ya |

Ini adalah bukti topologi dan perilaku framework, bukan pengukuran langsung IP setiap request peserta nyata. Risiko operasionalnya besar: banyak pengunjung dapat dianggap satu IP proxy dan berbagi pembatasan request. Endpoint konfirmasi memiliki batas **60/menit/IP**; endpoint reservasi memiliki batas 600/menit/IP. Perbaikan HTTPS URL yang sudah ada tidak otomatis memperbaiki pengenalan IP pengunjung.

Usulan minimum berdasarkan topologi saat pengujian:

```dotenv
TRUSTED_PROXIES=10.0.2.3,10.0.4.3,10.0.1.8,10.0.5.5,10.0.7.2
```

Terapkan secara persisten melalui environment Coolify setelah memeriksa kembali IP/network aktual. IP dapat berubah setelah rekreasi network. Jangan memakai kepercayaan global tanpa memeriksa batas akses jaringan. **Pada penutupan pengujian awal production belum diubah; persetujuan dan penerapan berikutnya tercatat pada bagian 10.** Pertahankan APP_KEY, NIK_HMAC_KEY serta volume database dan upload.

### B. CPU steal tinggi dan batas worker tercapai

| Pengamatan | Hasil |
| --- | --- |
| VPS | 4 vCPU, sekitar 16 GB RAM; berbagi host dengan aplikasi lain |
| Puncak CPU steal teramati | **82,91%** |
| Memori tersedia terendah | **12,41 GiB** |
| PHP-FPM | `pm.max_children=12`; dua peringatan batas worker pada jendela log yang diperiksa |
| Koneksi PostgreSQL maksimum tersampel | 11 |
| Penunggu lock PostgreSQL production maksimum tersampel | 0 pada pengujian baca |
| Deadlock PostgreSQL pada snapshot | 0 |
| App/web/PostgreSQL/Redis | Tetap berjalan, restart 0, OOM false pada snapshot awal/akhir |

CPU steal tinggi berarti waktu CPU virtual tidak tersedia bagi guest pada interval tersebut. Penyebab spesifiknya belum dibuktikan; perlu pemeriksaan Hostinger dan beban bersama. Data tidak menunjukkan kehabisan RAM. Menaikkan worker saja belum tentu membantu saat CPU sudah tertahan. Tidak adanya lock wait pada beban baca tidak membuktikan kapasitas transaksi tulis.

Redis aktif untuk cache, session memakai database, config/route cache belum aktif. Halaman dinamis yang diperiksa memakai `no-store, private`; aset memiliki cache statis. Jangan menyelesaikan masalah ini dengan cache publik pada tiket, lookup NIK atau data admin.

## 6. Transaksi sintetis pada VPS terisolasi

Stack memakai database `hakordia_war_20261113`, kredensial baru, volume/network terpisah dan port web hanya di loopback melalui SSH. App dibatasi 1 CPU/1 GiB, PostgreSQL 0,5 CPU/512 MiB, web dan Redis masing-masing 0,1 CPU/128 MiB untuk membatasi gangguan host. Karena batas ini, angka latensi berikut **tidak dapat dianggap kapasitas langsung production**.

Turnstile dilewati **hanya di stack uji**; bypass production tetap false. Data wilayah uji EMSIFA dipanaskan sekali pada Redis uji agar tidak membebani penyedia wilayah. IP virtual berbeda dimodelkan melalui forwarded header yang hanya dipercaya dalam network uji privat.

| Skenario | Hasil bisnis | p95 request | Hasil performa |
| --- | --- | ---: | --- |
| Umum 1 alur/detik, 30 detik | 30 pengajuan; retry seluruhnya idempoten | 756 ms | Lulus |
| Umum 2 alur/detik, 30 detik | 55 pengajuan; retry seluruhnya idempoten | 2.663 ms | Gagal target 2 detik; 6 iterasi tidak dimulai |
| 20 sesi berebut satu slot | **1 berhasil, 19 ditolak sesuai aturan** | 2.239 ms | Integritas lulus; latensi gagal target |
| 20 sesi dengan NIK sama | **1 berhasil, 19 ditolak sesuai aturan** | 2.464 ms | Integritas lulus; latensi gagal target |
| Undangan 1 alur/detik, sekitar 5 detik | 6 pengajuan; retry idempoten | 386 ms | Lulus |
| Banyak sesi satu IP, 2 alur/detik, 50 detik | 93 reservasi, 60 pengajuan, **33 dibatasi 429** | 2.669 ms | Pembatasan bekerja; 7 iterasi tidak dimulai |
| Pengisian kuota, 1 alur/detik, 4 menit | 215 pengajuan tambahan, 22 ditolak kuota penuh | 1.422 ms | Integritas lulus; 4 iterasi tidak dimulai |

Alur Umum meliputi formulir/CSRF, reservasi, halaman reservasi, pengiriman akhir dan retry. Seluruh hasil bisnis pada tahap terkalibrasi dikenali sesuai ekspektasi, tanpa kegagalan server pada skenario transaksi tersebut. Penolakan kuota/NIK dan 429 yang disengaja tidak diklasifikasikan sebagai kerusakan aplikasi.

Total alokasi utama mencapai **300 peserta tepat**, lalu menolak tambahan. Setelah dua persetujuan admin: **2 tiket terbit + 298 pengajuan menunggu + 0 hold = 300**. Tidak ditemukan overselling. Semua alokasi memenuhi `issued + held + pending <= quota`. Reservasi yang tidak dikonfirmasi kembali tersedia setelah kedaluwarsa.

Kalibrasi awal stack uji memperlihatkan konfigurasi `TRUSTED_PROXIES='*'` dibaca sebagai elemen array oleh bootstrap proyek dan tidak memberi hasil kepercayaan IP yang diharapkan. Kalibrasi tersebut dikeluarkan dari tabel hasil; hanya stack uji diubah ke subnet eksplisit lalu databasenya direset sebelum pengukuran final. **Database production tidak ikut direset.** Tahap 5 alur/detik tidak dilanjutkan setelah tahap 2 alur/detik gagal target performa.

## 7. Pemeriksaan end-to-end dan browser

Pada stack sintetis:

- Dua persetujuan admin menghasilkan dua tiket, dua BIB unik dan dua token QR unik. Retry persetujuan tidak menerbitkan tiket tambahan.
- Endpoint petugas tanpa autentikasi menolak dengan 401.
- QR SVG dapat dimuat; QR pada PNG tiket 1.000 × 1.501 piksel berhasil didekode dan cocok dengan token yang diharapkan.
- Respons PNG unduhan identik byte demi byte dengan gambar tiket server.
- Konfirmasi race pack dua kali menghasilkan **satu** pengambilan.
- Retry photobooth dengan identitas operasi sama menghasilkan **satu** entri.
- Ekspor Excel dapat dibuka sebagai XLSX dan berisi **satu Sheet1**.
- Dataset akhir sintetis: 401 reservasi, 366 pengajuan, 2 tiket, 1 pengambilan, 1 entri photobooth. Dataset ini terpisah dari peserta asli.

Pemeriksaan singkat beranda production, tanpa pembatasan jaringan:

| Ukuran emulasi | HTTP | TTFB | LCP teramati | Error JavaScript | Overflow horizontal |
| --- | ---: | ---: | ---: | --- | --- |
| Desktop 1.440 × 900 | 200 | 138 ms | 1.084 ms | Tidak ada | Tidak ada |
| Mobile 390 × 844 | 200 | 276 ms | 996 ms | Tidak ada | Tidak ada |

Masing-masing mencatat 17 resource selesai, sekitar 558 KB pada jendela observasi. Angka ini **bukan total berat halaman**, karena tidak mencakup seluruh video/lazy asset. Video hero sendiri berukuran sekitar 5,79 MB dari header server. Browser berasal dari satu laptop; bukan pengujian HP fisik/jaringan seluler atau ribuan browser. Penantian `networkidle` awal timeout karena halaman tetap memiliki aktivitas jaringan, sehingga pemeriksaan dilanjutkan dengan DOM/hero dan jendela observasi terbatas.

## 8. Pembersihan dan keadaan akhir

Seluruh container, dua volume, dua network dan direktori kredensial sementara VPS berawalan `hbr-war-20261113`/direktori uji yang tepat telah dihapus setelah memeriksa identitas resource. Monitor dan SSH port forwarding pengujian dihentikan. Verifikasi ulang menunjukkan tidak ada container/volume/network uji tersisa. Resource production tidak dihapus atau direstart.

Sesi SSH dan ControlMaster yang dibuat untuk pengujian telah ditutup. Pengguna dapat mengganti password VPS setelah pekerjaan ini.

Beranda production merespons HTTP 200 setelah pembersihan. Ini membuktikan ketersediaan saat pemeriksaan akhir, bukan jaminan kestabilan saat pembukaan besok. Bukti mentah/screenshot tersimpan lokal di direktori `tmp/load-test-2026-11-13/` yang diabaikan Git. Beberapa fixture memuat identitas dan token sintetis; jangan mempublikasikan direktori mentah sebagai lampiran.

## 9. Tindakan sebelum pembukaan

1. **Perbaiki trusted proxy persisten di Coolify**, lalu verifikasi IP pengunjung/HTTPS dan pembatasan per pengunjung. Jangan mengubah kunci enkripsi atau volume.
2. **Investigasi CPU steal bersama Hostinger** dan evaluasi beban aplikasi lain pada VPS. Retest saat kondisi host membaik; belum ada bukti bahwa tambah RAM menyelesaikan masalah.
3. Evaluasi config/route cache, interval polling dengan jitter/backoff, cache singkat data publik yang sesuai, serta penyajian aset/video melalui cache yang benar. Kuota final tetap diputuskan atomik PostgreSQL.
4. Pertimbangkan waiting room/admission control bila target beban belum tercapai. Jangan membuka beban tanpa batas berdasarkan keberhasilan suite fungsional saja.
5. Setelah perubahan, ulangi beban bertahap, pengukuran dari beberapa sumber dan uji berkelanjutan 30–60 menit pada lingkungan representatif. Naikkan menuju target ribuan hanya setelah tahap sebelumnya lulus.

**Batas akhir pengujian awal:** integritas skenario yang diuji lulus; kesiapan kapasitas ribuan pengguna belum lulus. Tidak ada tuning, deploy atau perubahan environment production dalam tahap pengujian awal. Turnstile nyata pada transaksi berbeban, HP/kamera/scanner fisik dan 4.000 pengguna serentak belum diuji.

## 10. Penerapan perbaikan proxy setelah persetujuan pengguna

Pengguna menyetujui perubahan environment/reload production setelah menerima hasil pengujian. Penerapan selesai 13 November 2026 sekitar **17.52 WIB**.

- Periksa ulang network aktual: proxy aplikasi tetap 10.0.7.2. Tambahkan hanya IP tersebut ke nilai TRUSTED_PROXIES yang sudah ada.
- Simpan nilai production secara persisten melalui model environment milik instalasi Coolify, lalu perbarui berkas environment Compose runtime pada resource aplikasi yang sama. Perubahan tetap tersedia untuk deployment berikutnya.
- Sebelum penerapan, simpan salinan konfigurasi lama pada direktori root privat `/root/hakordia-proxy-fix-20261113` dengan direktori mode 700/berkas mode 600. Cadangan ini memuat environment rahasia; bukan lampiran publik dan bukan backup database.
- Validasi konfigurasi Compose lama/pengganti: perbedaan hanya TRUSTED_PROXIES. Pastikan tag image masih menunjuk image container yang sedang berjalan dan perintah startup bukan migration/reset.
- Versi Coolify terpasang memperlakukan Restart pada build pack Docker Compose sebagai deployment reguler. Untuk menghindari pengambilan source/build baru, gunakan Compose resource yang sudah tersimpan dengan `up -d --no-deps --no-build --pull never app worker scheduler`, lalu periksa konfigurasi Nginx dan lakukan reload agar upstream diresolusikan kembali.
- Verifikasi container app, worker dan scheduler memakai nilai baru. Seluruh enam service mempertahankan image, mount, dan fingerprint environment selain TRUSTED_PROXIES. Container PostgreSQL, Redis dan web mempertahankan ID serta waktu mulai yang sama; database/Redis tidak direstart. Tidak menjalankan migration, reset, restore atau operasi perubahan peserta.
- Pemeriksaan framework pada container baru: dua IP pengunjung sintetis melalui proxy tepercaya terbaca berbeda dan secure=true; forwarded header dari peer yang tidak dipercaya diabaikan. Pemeriksaan ini bukan instrumentasi IP request peserta nyata.
- Beranda, `/daftar`, `/cek-tiket`, `/masuk` dan `/up` melalui domain HTTPS merespons **200** setelah penerapan. App/web/PostgreSQL/Redis healthy; worker/scheduler berjalan. Nilai persisten Coolify dibaca ulang dan cocok.
- Percobaan probe CLI pertama belum memasang objek request sebelum bootstrap HTTP sehingga menghasilkan error diagnostik pada log. Probe diperbaiki dan lulus; bukan kegagalan request halaman publik. Tidak membuat endpoint diagnostik publik atau mengubah source aplikasi.

Perbaikan ini menyelesaikan konfigurasi kepercayaan proxy yang ditemukan. **CPU steal, kapasitas ribuan pengunjung, serta throughput setelah perbaikan belum diverifikasi ulang.** IP proxy perlu diperiksa lagi jika network direkreasikan. Source aplikasi tidak diubah dan tidak ada commit/push pada pekerjaan ini.

## Referensi metode

- [k6 — thresholds dan penghentian berdasarkan ambang](https://grafana.com/docs/k6/latest/using-k6/thresholds/)
- [k6 — pengelolaan cookie virtual user](https://grafana.com/docs/k6/latest/using-k6/cookies/)
- [Cloudflare — pengujian Turnstile](https://developers.cloudflare.com/turnstile/troubleshooting/testing/)
