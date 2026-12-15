# Kesiapan war — 17 November 2026, 12.30 WIB

Pembaruan 16 November sekitar 19.16 WIB: tersedia [uji lanjutan 7.000 sesi dengan generator di luar VPS](ADMISSION_7000_TEST_2026-11-16.md). Skenario akhir selesai tanpa error HTTP, dengan catatan target latensi dan CPU ingress. Metode/resource berbeda; laporan historis di bawah tetap dipertahankan, bukan diubah menjadi kelulusan 6.000.

**Diuji 16 November 2026; pemeriksaan production 17.34–17.57 WIB.**

**Lulus skenario 4.000 sesi terkontrol; skenario 6.000 belum lulus.** Website asli tidak terlihat down pada sampel pemantauan. Hasil ini bukan jaminan bebas downtime atau bukti ribuan POST serentak.

## Jadwal dan konfigurasi nyata

- Domain: https://hakordiabedasrun.bandungkab.go.id
- Pendaftaran Batch 2: scheduled, **17 November 2026 pukul 12.30–23.59 WIB**, kuota **211**. Jadwal dan kuota tidak diubah.
- Izin formulir Umum tetap **40 aktif**, maksimum **1 izin baru/detik**. Antrean eligible mengikuti ketersediaan; pengunjung di luar mencoba kembali 45–60 detik, ruang tunggu 15–20 detik. Posisi bukan jaminan tiket.
- Publisher kapasitas otomatis berjalan. Pemeriksaan akhir: snapshot scheduled, TTL positif, tanpa peserta Umum aktif/mengantre.
- APP_ENV production, debug mati, Turnstile memakai kunci non-uji/hostname sesuai, tanpa bypass lokal efektif. Proxy pada jaringan HAKORDIA, 10.0.7.2, termasuk trusted proxies.
- PostgreSQL tidak mencatat deadlock; layanan inti sehat. Restart worker berkala sesuai opsi max-time 3.600 detik, bukan bukti crash dari jumlah restart saja.
- TLS tervalidasi; sertifikat berakhir 7 Februari 2027. Aset build memiliki cache immutable satu tahun; tidak ditemukan referensi build HTTP pada HTML HTTPS.

## Perlindungan data dan metode

Transaksi production untuk pemeriksaan database menggunakan **READ ONLY**. Tidak menjalankan reset/migration, mengubah peserta, batch, kuota, BIB/QR, konfigurasi atau source production. Pengujian HTTP nyata hanya GET publik tanpa mengirim NIK/peserta.

Alur reservasi/pengiriman memakai stack khusus di VPS: PostgreSQL, Redis, jaringan, volume privat, database dan kunci baru, hanya loopback. Tidak berbagi volume atau koneksi database dengan production. Source berasal dari runtime nyata; Turnstile dan wilayah memakai fixture sintetis. Resource dibatasi: app 1,5 CPU/1.536 MiB, PostgreSQL 0,5 CPU/512 MiB, Redis 0,2 CPU/192 MiB, Nginx 0,2 CPU/128 MiB.

Generator antrean berada di VPS yang sama, prioritas rendah, maksimal **80 request sedang berlangsung**. Sebanyak 4.000/6.000 sesi datang tersebar dalam **30 detik**, lalu mengikuti polling, cooldown dan waktu pengisian. Arus antrean 90/120 detik dengan waktu tambahan bagi formulir yang sudah masuk. Ini bukan ribuan pengiriman formulir pada detik yang sama.

Pilot awal memakai APP_ENV lokal sehingga cache landing production tidak aktif; hasilnya 430 timeout landing. Hasil tersebut tidak dipakai sebagai kelulusan. Fixture disesuaikan **hanya pada salinan uji** agar menjalankan jalur cache production, dengan bukti MISS → HIT, kemudian pilot diulang. Production tidak diubah. Cache production wajib tetap aktif.

## Hasil beban antrean

| Skenario | Waktu generator | Request Umum | 5xx/timeout | Pengajuan selesai + retry identik | Hasil |
| --- | ---: | ---: | ---: | ---: | --- |
| Pilot 500 | 78,6 detik | 1.943 | 0 | 15 + 15 | Lulus |
| 4.000 sesi | 139,2 detik | 16.675 | 0 | 45 + 45 | Lulus |
| 6.000 sesi | 40,4 detik | 18.009 | 0 | Belum selesai | Dihentikan otomatis; belum lulus |

Pada tahap 4.000 sesi, **18 pengajuan Undangan + 18 retry identik** juga berhasil bersamaan, tanpa masuk antrean Umum. Waktu pengiriman Undangan teramati 172,52–674,53 ms. Request Undangan tersebut terpisah dari jumlah request Umum pada tabel.

**Tahap 6.000 dihentikan setelah 40,4 detik**: dua sampel CPU sibuk berturut-turut 89,69% dan 87,33% melewati ambang 85%. Tidak tercatat error HTTP sebelum penghentian, tetapi pengiriman belum selesai sehingga tahap ini tetap **belum lulus**. Jangan menyimpulkan 6.000 aman hanya dari respons 200 sebelum pengujian dihentikan.

Latensi tahap 4.000:

| Operasi | P95 | Maksimum |
| --- | ---: | ---: |
| Status antrean | 401,48 ms | 1.038,52 ms |
| Percobaan masuk dari landing | 348,71 ms | 1.031,49 ms |
| Landing | 671,70 ms | 1.298,56 ms |
| Formulir | 492,24 ms | 816,57 ms |
| Reservasi | 420,43 ms | 609,87 ms |
| Konfirmasi | 658,28 ms | 959,87 ms |
| Retry konfirmasi | 236,36 ms | 267,24 ms |

Pengguna aktif teramati maksimum **35**, di bawah batas 40; antrean menunggu maksimum **209**, bukan ribuan nomor. Akhir arus: 3.789 di luar antrean, 166 menunggu dan 45 selesai. Peserta di luar tetap memiliki kesempatan mencoba saat tempat tersedia.

CPU sibuk maksimum sampel tahap 4.000 **58,17%**, CPU steal maksimum sesaat **51,25%**, memori tersedia minimum **12.441 MiB**. Setelah pengujian: CPU sibuk 11,7%, steal 4,5%. Angka mencakup generator dan layanan lain; belum diisolasi kontribusi setiap proses ketika puncak 6.000 terjadi.

## HTTPS production dari luar VPS

Setelah stack uji dibersihkan, generator laptop melakukan GET melalui domain/TLS/Traefik nyata: landing, ruang tunggu dan resume tanpa intent, yang mengembalikan idle tanpa membuat nomor antrean. Maksimum 32 request sedang berlangsung, tiap tahap sekitar sepuluh detik.

| Target | Request | P95 | Respons |
| --- | ---: | ---: | --- |
| 20 request/detik | 200 | 211,24 ms | Seluruhnya 200 |
| 50 request/detik | 500 | 162,13 ms | Seluruhnya 200 |
| 100 request/detik | 1.000 | 145,80 ms | Seluruhnya 200 |

Total **1.700 request**, tanpa 5xx/timeout. Ini bukti beban baca publik pada rentang tersebut, bukan uji POST pendaftaran nyata. Selama tiga tahap antrean final, **45 probe production** seluruhnya HTTP 200, maksimum 308,62 ms.

## Integritas dan regresi

- **291 tes backend PostgreSQL/6.311 assertion**, **181 tes frontend**, TypeScript, build produksi dan integrasi Nginx lulus. Mencakup concurrency slot terakhir, NIK, BIB, retry, pasangan Undangan, persetujuan/QR dan pengambilan race pack.
- Pada stack sintetis: **91 pengajuan, 91 identitas pengajuan unik, 91 reservasi pengajuan unik**, nol overselling, nol hold aktif dan nol klaim BIB orphan. Tiket masih nol karena alur HTTP mengirim untuk validasi, bukan menerbitkan tiket otomatis.
- Kondisi pending memenuhi kuota menghasilkan **sold_out**. Pergantian jadwal sintetis scheduled → dibuka terverifikasi; sebelum pembukaan formulir tertahan. Resume tanpa intent tetap idle.
- Seluruh empat container, dua jaringan dan dua volume uji dihapus secara spesifik; tanpa prune global. Source/konfigurasi production diperiksa tetap sama.
- Jumlah pengajuan production 658 → 659 dan tiket 535 → 535 selama situs tetap online. Tidak dilakukan restore yang menimpa data baru. Tidak menyatakan semua baris identik dari perbandingan jumlah saja; pengujian tidak menjalankan mutasi tabel production.

## Keputusan operasional dan batas

**Konfigurasi sekarang lulus skenario 4.000 sesi yang diuji. Tidak dapat menjamin aman pada 6.000+, trafik lebih tajam, atau tidak akan down besok.** Pertahankan 40 aktif/1 masuk per detik serta cache production; belum ada bukti untuk menaikkan batas itu.

Sebelum 12.30 WIB, periksa kesehatan app/web/PostgreSQL/Redis, TTL publisher, CPU/steal dan respons 5xx. Pantau selama pembukaan. Jangan melakukan reset/flush Redis, mengganti kunci, atau redeploy image lama; hotfix runtime belum dipush dan dapat hilang jika image lama dibuat ulang.

Belum diuji: beban panjang, ribuan koneksi TLS/POST serentak dari Internet, Turnstile manusia nyata di bawah beban, unggahan wali besar, cache wilayah dingin/layanan EMSIFA nyata di bawah beban, atau HP fisik. Untuk menyatakan 6.000 siap, diperlukan pengujian lanjutan dengan generator terpisah dari VPS dan pemantauan host.

Bukti teknis privat yang diabaikan Git: tmp/war-readiness-20261116/. Tidak memuat data peserta asli dalam laporan ini.
