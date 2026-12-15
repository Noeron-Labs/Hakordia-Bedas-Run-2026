# Uji war dari laptop — 17 November 2026

Pemeriksaan sekitar **02.54–03.18 WIB**, untuk jadwal war **17 November 2026 pukul 12.30 WIB**.

**Alur aplikasi/antrean lulus untuk 7.000 sesi pada skenario yang diuji. Profil lonjakan 233 koneksi HTTPS baru/detik melalui domain publik belum lulus.** Empat timeout membuat generator menghentikan profil tersebut. Situs tetap merespons setelah beban berhenti; hasil ini tidak membuktikan kesiapan 7.000 koneksi serentak dalam satu detik.

## Cara dan perlindungan data

Semua generator VU dan pengiriman HTTP berjalan pada **laptop macOS/Darwin**, bukan VPS. Generator memakai Python dengan cookie terpisah per sesi dan maksimal **80 request sedang berlangsung**. VPS hanya menjalankan aplikasi, database, cache, publisher dan collector metrik. Collector tidak menjadi generator pengunjung.

Alur pengiriman formulir memakai source runtime terbaru pada salinan sementara di VPS, diakses dari laptop melalui SSH terkompresi. PostgreSQL/Redis, kunci enkripsi/HMAC, dua jaringan dan volume uji terpisah dari seluruh aplikasi production. Port hanya terikat loopback. Tidak mengirim NIK, reservasi, konfirmasi, login atau pendaftaran palsu ke production. Turnstile hanya dibypass pada salinan dengan guard host/database uji yang eksplisit; production tidak dipasang bypass. Wilayah disediakan dari cache sintetis.

Production tetap publik. Saat pemeriksaan awal dan akhir: Batch 2 berjadwal 12.30 WIB, kuota **211**, tiket terbit **24**, sisa **187**, tanpa hold aktif atau pending jalur tersebut. Fixture uji memakai kapasitas **187** untuk menyerupai sisa tempat, bukan menyalin peserta asli. Batas akses tetap **40 formulir aktif / 1 izin baru per detik**.

Resource salinan: app 1,5 CPU/1.536 MiB; PostgreSQL 1 CPU/512 MiB; publisher terpisah 0,3 CPU/256 MiB; Redis 0,2 CPU/192 MiB; Nginx 0,2 CPU/128 MiB. Batas ini hanya pada salinan, bukan perubahan production. Hasil salinan bukan pengukuran persis seluruh resource/databasenya production.

Penghentian: dua sampel CPU sibuk >85% atau steal >45%, memori tersedia <3.500 MiB, probe production gagal/lambat berulang, publisher/monitor gagal, atau kesalahan HTTP pada tahap lonjakan domain publik. Empat timeout termasuk request yang sudah berlangsung ketika penghentian terpicu.

## Simulasi antrean dan pengiriman

Pilot **500 sesi**: 1,627 request, 15 pengajuan serta retry identik, tanpa error. Fixture pilot dibersihkan hanya pada database/Redis uji sebelum skenario utama.

| Metrik utama | Hasil |
| --- | ---: |
| Sesi berbeda benar-benar terjangkau | **7,000 dari 7,000** |
| Kedatangan direncanakan / respons awal terakhir | 30 / **43.31 detik** |
| Fase antrean / waktu total termasuk penyelesaian formulir | 240 / **294.2 detik** |
| Request Umum | **48,624** |
| HTTP 200 / 302 | 48,237 / 387 |
| 5xx / timeout / respons tak terduga | **0 / 0 / 0** |
| Pengajuan Umum berhasil / retry identik | **129 / 129** |
| Pengajuan Undangan bersamaan / retry identik | **18 / 18** |
| Formulir aktif maksimum sampel | **40** |
| Menunggu maksimum sampel | 185 |
| CPU sibuk maksimum sampel seluruh VPS | 49.76% |
| CPU steal maksimum sampel | 34.71% |
| Memori tersedia minimum | 12,652 MiB |

Tidak ada penghentian ambang pada simulasi utama. Angka maksimum berbeda dapat terjadi pada waktu berbeda. Di akhir generator: **6.813 di luar antrean**, 58 masih berstatus menunggu dan 129 selesai. Seluruh 7.000 sesi tidak sedang mengirim request atau memegang formulir secara bersamaan. Nomor antrean tidak ditawarkan kepada seluruh pengunjung.

| Operasi | P95 | Maksimum |
| --- | ---: | ---: |
| Status antrean | 553.99 ms | 1264.33 ms |
| Percobaan ulang dari landing | 240.47 ms | 1110.76 ms |
| Beranda | 263.69 ms | 1215.19 ms |
| Formulir | 335.63 ms | 1579.01 ms |
| Reservasi | 317.08 ms | 1109.82 ms |
| Refresh formulir | 217.38 ms | 806.12 ms |
| Wilayah/cache sintetis | 298.01 ms | 1260.76 ms |
| Kirim pendaftaran | 541.77 ms | 1421.26 ms |
| Retry pendaftaran | 353.40 ms | 998.61 ms |

Seluruh P95 operasi Umum pada skenario ini di bawah dua detik. Pada 18 pengiriman Undangan, maksimum waktu kirim **1692.30 ms**. Hasil ini dipengaruhi kondisi node, transport dan fixture; tidak membuktikan peningkatan tetap dibanding pengujian sebelumnya.

Verifikasi PostgreSQL uji: **147 pengajuan**, 147 identitas pengajuan unik, 147 reservasi pengajuan unik, 147 klaim BIB, nol overselling, nol klaim BIB orphan dan nol hold database aktif. Terdiri dari 129 Umum dan 18 Undangan. Retry mengembalikan halaman pengajuan yang sama dan tidak menambah baris.

Tiket sintetis masih nol karena pengiriman menunggu keputusan admin. Penerbitan QR/validasi massal tidak diuji pada beban kali ini. Sisa kapasitas uji 58; ini bukan uji yang menghabiskan seluruh stok 187 pada skenario utama.

## HTTPS domain publik dari laptop

Salinan uji telah dibersihkan sebelum tahap ini agar tidak membagi resource dengan pengujian domain. Request hanya GET beranda melalui **DNS, TLS dan proxy production nyata**, tanpa cookie peserta atau penulisan pendaftaran.

Profil awal memakai satu koneksi HTTPS baru per request, maksimum 80 sedang berlangsung:

| Profil | Selesai/target | Waktu aktual | P95 | Hasil |
| --- | ---: | ---: | ---: | --- |
| warmup-50rps | 500/500 | 10.08 dtk | 124.32 ms | Lulus profil ini |
| warmup-100rps | 1,500/1,500 | 15.08 dtk | 177.09 ms | Lulus profil ini |
| public-7000 | 5,765/7,000 | 41.34 dtk | 2126.06 ms | Tidak lulus: dihentikan |

Profil utama yang direncanakan 7.000 dalam 30 detik hanya menyelesaikan **5.765** request: **5.761 HTTP 200 dan 4 timeout lima detik**. Tidak ada respons HTTP 502/503/504 yang diterima; timeout tanpa respons tetap dihitung gagal. P99 **3.233,87 ms**. Setelah timeout pertama, request baru dihentikan dan request yang sudah berjalan diselesaikan. Angka ini **tidak boleh disebut 7.000 lulus**.

Pada sampel tahap tersebut CPU sibuk maksimum **64.18%**, steal maksimum **28.85%**. Ini tidak menunjukkan seluruh CPU selalu penuh. Probe health tambahan dari laptop semuanya 200, tetapi hanya mencakup bagian akhir tahap dan pemulihan, bukan seluruh permintaan pengguna.

## Uji pembanding pembentukan koneksi

Untuk membedakan waktu pembentukan koneksi dari waktu respons HTTP, jalankan profil baru yang mengukur connect terpisah. Connect mencakup DNS/TCP/TLS; ketiganya belum dipisahkan. Semua tetap dijalankan dari laptop dengan batas 80 request sedang berlangsung.

| Profil | Request selesai | Waktu | P95 total | P95 koneksi baru | P95 respons HTTP | Error |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| new-tls-150rps | 7,000 | 49.41 dtk | 2144.87 ms | 1657.47 ms | 276.59 ms | 0 |
| keepalive-233rps | 7,000 | 30.10 dtk | 210.31 ms | 895.23 ms | 168.18 ms | 0 |

- Profil koneksi baru sekitar 150/detik menjangkau seluruh 7.000 tanpa error, tetapi **P95 total 2.144,87 ms melewati target dua detik**. P95 connect 1.657,47 ms, sementara P95 respons setelah connect 276,59 ms.
- Profil koneksi dipakai ulang sekitar 233 request/detik menjangkau seluruh 7.000 tanpa error, P95 **210,31 ms**. Ini membuktikan profil request tersebut, bukan pembukaan 7.000 koneksi baru sekaligus.
- Pengukuran cgroup menunjukkan proxy sempat sekitar **204,46% CPU satu core** pada profil koneksi baru, kira-kira dua core. Proxy melayani seluruh website VPS; angka bukan atribusi eksklusif HAKORDIA. Tidak ada kenaikan ListenOverflows, ListenDrops atau TCPSynRetrans selama sampel pembanding; nilai kumulatif historis tidak dianggap kejadian baru.

**Inferensi terbatas:** pembentukan koneksi baru lebih mahal pada rangkaian ini dibanding request di atas koneksi yang sudah terhubung. Ini belum menetapkan penyebab pasti empat timeout sebelumnya; efek laptop/resolver/jaringan, TLS/proxy dan kondisi node belum sepenuhnya dipisahkan. Jangan menyebut seluruh timeout sebagai kesalahan Laravel atau menyimpulkan server selalu aman dari hasil keepalive.

## Penerapan, integritas dan cleanup

Tidak ada patch, deployment, migration, reset/restore database, perubahan environment production, pembukaan batch lebih awal, flush Redis/sesi atau perubahan batas akses production selama tugas ini.

- **104 checksum source/config runtime** production cocok sebelum–sesudah. Hash cache konfigurasi efektif sama.
- Jumlah dan fingerprint seluruh baris pada **12 tabel bisnis/konfigurasi production identik** sebelum–sesudah.
- Pengaturan akses tetap publik, batas 40/1 serta jadwal 12.30 WIB dipertahankan.
- Lima container, dua jaringan dan **tiga volume** uji terakhir dihapus spesifik, termasuk volume Redis anonim milik container uji. Tidak menjalankan prune global. Generator laptop berakhir, collector agen dihentikan dan kredensial test dihapus.
- Saat persiapan, percobaan setup pertama berhenti karena file pool FPM berada di konfigurasi runtime, bukan direktori source. Pemeriksaan isolasi berikutnya mendeteksi volume Redis anonim dan menghentikan pilot yang belum punya monitor. Kasus tersebut tidak dihitung lulus; salinan dibangun ulang dan isolasi volume diperiksa terhadap seluruh layanan production sebelum pilot resmi. Tidak mengubah layanan production untuk memperbaiki harness.

Bukti privat terabaikan Git: `tmp/war-external-20261117/`. Laporan tidak memuat data peserta asli, kunci atau kredensial.

## Penilaian sebelum war

**Lulus untuk alur aplikasi dan profil keepalive yang diuji; belum lulus penuh untuk profil lonjakan koneksi HTTPS baru sekitar 233/detik.** Pertahankan 40 formulir aktif/1 izin masuk per detik. Pantau error, waktu respons, CPU proxy/steal dan TTL publisher pada pembukaan. Jangan menaikkan limit berdasarkan hasil ini atau menyatakan tidak mungkin down.

Belum diuji: 7.000 koneksi/POST serentak pada satu detik, seluruh aset dari 7.000 browser, Turnstile manusia nyata, upload besar, wilayah/EMSIFA dingin, beban berjam-jam, serta operasi admin berat bersamaan. Data uji fresh dan pembatasan CPU salinan berbeda dari ukuran/resource production. Suite regresi aplikasi lengkap tidak diulang pada tugas beban ini; pemeriksaan backend 297 tes/6.402 assertion dan frontend 181 tes telah lulus sebelumnya pada 17 November.
