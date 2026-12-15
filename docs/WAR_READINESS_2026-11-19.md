# Uji kesiapan war — 19 November 2026 pukul 19.30 WIB

Pemeriksaan production: **2026-11-19 03:20:14–2026-11-19 03:42:23 WIB**, domain [hakordiabedasrun.bandungkab.go.id](https://hakordiabedasrun.bandungkab.go.id/).

**Alur pendaftaran/kuota lulus; kesiapan lonjakan koneksi HTTPS belum lulus sepenuhnya.** Satu koneksi mengalami timeout saat TLS handshake pada profil panjang. Pengujian dihentikan; tiga pemeriksaan berikutnya seluruhnya HTTP 200, sekitar 83–136 ms. Tidak ada perubahan data peserta production.

## Perlindungan data dan metode

Generator berjalan di laptop. Seluruh POST, unggahan dan transaksi manual memakai lima container sementara dengan PostgreSQL/Redis, dua jaringan, tiga volume dan kunci sintetis terpisah. Tidak menyalin peserta, APP_KEY, atau kunci HMAC production ke fixture. Guard bypass Turnstile hanya ada pada salinan dan memeriksa nama serta host database uji. Port uji hanya loopback melalui SSH.

Salinan memakai runtime terbaru, batas 40 izin formulir, total kuota 250, 236 slot publik dan 14 cadangan manual. Limit CPU salinan: app 1,5; PostgreSQL 1; Redis 0,2; web 0,2; publisher 0,3. Database salinan fresh; ukuran data dan resource tidak persis sama dengan production. Wilayah simulasi memakai cache sintetis; endpoint wilayah nyata diperiksa dengan GET ringan.

Penghentian otomatis: dua sampel CPU sibuk >85% atau steal >45%, memori tersedia <3.500 MiB, publisher/collector gagal, atau probe production lambat/gagal berulang. Tahap HTTPS juga berhenti pada error, batas waktu, atau P95 di atas dua detik. Tidak menaikkan batas formulir production.

## Antrean dan pengiriman pendaftaran

| Hasil | Nilai |
| --- | ---: |
| Sesi berbeda pada skenario utama | 7.000 / 7.000 |
| Kedatangan direncanakan / respons awal terakhir | 30 / 48,81 detik |
| Durasi skenario utama termasuk penyelesaian | 278,50 detik |
| HTTP Umum, termasuk pilot dan uji lanjutan | 47.328 |
| HTTP 200 / 302 | 46.620 / 708 |
| Error transport, 5xx, respons tak terduga pada simulasi Umum | 0 |
| Maksimum izin formulir / antrean menunggu | 40 / 186 |
| Pengajuan publik / manual sintetis | 236 / 14 |
| Undangan, termasuk dua surat wali | 20 |
| CPU sibuk maksimum / steal maksimum, seluruh fase aplikasi | 73,28% / 38,57% |
| Memori tersedia minimum | 12.500 MiB |

Angka 7.000 adalah **sesi logis**, dengan maksimum **80 request berlangsung** pada generator utama. Generator Undangan/unggahan berjalan tambahan secara bersamaan. Ini tidak membuktikan 7.000 koneksi atau POST serentak pada satu detik. Waktu tunggu dalam penjadwal generator tidak ikut latensi HTTP.

Pilot sepuluh peserta selesai lebih dulu. Skenario utama menghasilkan 206 pengajuan; batas 240 detik pada generator menyisakan 20 sesi yang berhenti memeriksa antrean. Tanpa mengubah TTL/reset antrean, uji lanjutan 60 sesi selama 180 detik menghasilkan 20 pengajuan terakhir setelah izin yang ditinggalkan tersedia lagi. Empat puluh sesi lainnya menerima sold_out. Total publik tepat 236; maksimum antrean 186 pada skenario utama sesuai sisa 226 slot setelah pilot dikurangi 40 izin aktif.

| Operasi Umum, skenario utama | P95 | Maksimum |
| --- | ---: | ---: |
| Status antrean | 472,52 ms | 3.210,73 ms |
| Percobaan dari landing | 333,79 ms | 1.319,67 ms |
| Buka formulir | 840,61 ms | 966,44 ms |
| Reservasi | 1.698,82 ms | 3.541,63 ms |
| Refresh hold | 1.749,30 ms | 2.020,02 ms |
| Kirim pengajuan | 579,21 ms | 1.305,24 ms |
| Kirim ulang | 367,49 ms | 1.312,59 ms |

Ke-14 transaksi manual sintetis berjalan bertahap selama beban, di bawah lock kapasitas yang sama. Seluruh retry kembali ke pengajuan yang sama; waktu transaksi maksimum **585,69 ms**. Cadangan dikonsumsi bersamaan dengan pengajuan, sehingga tidak mengurangi jatah 236 publik. Ini menunjukkan skenario tersebut berhasil, bukan pengukuran terkontrol bahwa dampak latensinya selalu nol.

Surat wali 1 MiB/5 MiB dikirim sekitar **4,53 / 11,47 detik** melalui tunnel yang sama. Retry sekitar 3,35 / 5,61 detik. Tepat dua file terenkripsi, isi/checksum dekripsi sesuai, tanpa file ganda. Belum diuji 40 unggahan besar bersamaan.

Verifikasi database sintetis: **270 pengajuan, 270 identitas pengajuan unik, 270 reservasi pengajuan unik dan 270 klaim BIB**, nol BIB orphan dan nol hold aktif. Pengajuan masih pending; tidak otomatis menerbitkan tiket/QR. Lima container, dua jaringan dan tiga volume uji dihapus secara spesifik, tanpa prune global.

## HTTPS publik melalui origin sebenarnya

Jalur diperiksa menuju IP VPS langsung, tanpa Cloudflare proxy pada pemeriksaan ini. Setelah salinan uji dihapus, setiap GET membuka koneksi HTTPS baru; maksimum 80 berlangsung. Seluruh HTTP yang diterima adalah 200. Status 0 di bawah berarti tidak memperoleh respons HTTP.

| Profil target | Selesai / target request | Hasil | Durasi aktual | P95 total |
| --- | ---: | --- | ---: | ---: |
| 10/detik | 100 / 100 | 100 × 200 | 9,97 dtk | 436,01 ms |
| 25/detik | 250 / 250 | 250 × 200 | 10,08 dtk | 1.091,64 ms |
| 50/detik | 500 / 500 | 500 × 200 | 10,73 dtk | 431,33 ms |
| 100/detik, 15 detik | 1.500 / 1.500 | 1.500 × 200 | 15,10 dtk | 940,72 ms |
| 7.000 dalam 30 detik | 5.966 / 7.000 | 5.966 × 200; batas durasi | 50,41 dtk | 1.055,51 ms |
| 100/detik, rencana 70 detik | 6.648 / 7.000 | 6.647 × 200; 1 timeout transport | 74,14 dtk | 1.080,99 ms |

Burst terpadat berhenti pada batas durasi: **5.966/7.000** request selesai dalam 50,41 detik, sekitar 118,35 request/detik aktual. Semuanya 200, tetapi target kedatangan 7.000 dalam 30 detik belum tercapai. Backpressure maksimum 80 request dan latensi jalur membatasi penjadwalan; belum dipisahkan berapa kontribusi generator, jaringan, proxy atau server. Jangan menafsirkan angka ini sebagai maksimum pengguna VPS.

Profil panjang berhenti setelah **6.648/7.000** percobaan: **6.647 HTTP 200 dan satu TLS handshake timeout**, sekitar 0,015% percobaan profil itu. Request tersebut mulai **03.40.20,786 WIB** dan gagal sekitar **03.40.25,921 WIB**, durasi 5,135 detik. Pesan asli:

```text
connect:TimeoutError('_ssl.c:1064: The handshake operation timed out')
```

Ini timeout koneksi sebelum respons HTTP, sehingga jangan menyebutnya HTTP 502. Field dns_tcp_tls_ms=0 pada baris gagal berarti pengukuran connect belum selesai, bukan koneksi nol milidetik. Pada request berhasil, metrik connect mencakup DNS+TCP+TLS.

Sekitar kegagalan: sampel 03.40.19 CPU sibuk 40,46%, steal 3,23%; 03.40.24 sibuk 32,95%, steal 4,84%. ListenDrops, ListenOverflows dan TCPSynRetrans yang dipantau tidak bertambah. Steal sempat mencapai 48,80% pada fase panjang, tetapi bukan pada sampel sekitar timeout ini. Bukti ini belum membuktikan penyebab tunggal atau memastikan gangguan physical node sudah selesai. Perlu pengujian dari jalur independen bila ingin membedakan sumber jaringan/generator dari proxy/origin.

## Production setelah pengujian

- **108 checksum source/config** cocok dengan baseline. Konfigurasi efektif dan batas 40 tetap.
- Fingerprint **12 tabel bisnis identik** sebelum/sesudah, termasuk peserta, reservasi, pengajuan, tiket, kuota dan batch. Tidak ada migration/reset/restore database atau flush sesi/antrean production.
- Batch 3 tetap membuka **19 November pukul 19.30 WIB**, kuota total 250, tersedia publik 236 dan cadangan manual 14. Ke-14 peserta asli belum dimasukkan.
- HTTP beranda, health, aset kritis dan endpoint wilayah yang diperiksa berhasil. Sesudah penghentian beban, tiga GET tunggal seluruhnya 200, sekitar 83–136 ms.
- Tidak ada generator/collector tugas yang tertinggal. Container/jaringan/volume sintetis serta file environment sintetis dibersihkan. Tidak merestart VPS/layanan production atau mengubah batas operasional.

## Keputusan kesiapan dan batas verifikasi

Pertahankan **40 izin formulir**. Pengiriman publik, 14 transaksi manual, Undangan, retry, kuota dan pelepasan izin yang ditinggalkan berhasil pada skenario uji. Untuk operasi asli, pengisian manual tetap lebih baik setelah puncak awal mereda.

**Belum ada dasar menjamin website bebas gangguan saat war.** Empat profil HTTPS pendek lulus, burst terpadat belum memenuhi target, dan profil panjang masih menyisakan satu timeout. Catat temuan TLS tersebut untuk pemeriksaan jalur ingress; pantau ulang kesehatan server menjelang pembukaan. Hasil pagi ini tidak memastikan kondisi node/jaringan pukul 19.30 akan identik.

Belum diuji: 7.000 TCP/POST serentak, seluruh aset dari 7.000 browser nyata/HTTP2, Turnstile manusia, wilayah dingin massal, 40 unggahan 5 MB serentak, validasi/QR massal, aktivitas admin berat bersamaan, atau beban berjam-jam. Database salinan fresh dan HTTP-nya melewati tunnel, sedangkan pengujian TLS ke domain publik melewati jalur sebenarnya. Tidak mengulang suite regresi/backend karena source bisnis tidak berubah pada tugas ini.

Hotfix runtime sebelumnya belum dipush. Hindari redeploy image lama yang belum memuat antrean, batas publik dan revisi lain. Bukti privat tersimpan di tmp/war-readiness-20261119, diabaikan Git/build; laporan ini tidak memuat data peserta asli, password, kunci aplikasi atau IP generator.
