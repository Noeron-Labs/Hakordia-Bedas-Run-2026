# Uji 6.000 sesi antrean — 15 November 2026

**Server tidak terlihat down pada sampel uji, tetapi belum lulus target nol respons sibuk.** Percobaan selesai dengan 31,754 request, 287 HTTP 503 pada pemeriksaan antrean (0.90%), dan 56 pengajuan sintetis selesai beserta retry idempoten. Tidak ada kegagalan formulir/reservasi/konfirmasi yang tercatat pada alur peserta yang sudah masuk.

Permintaan pengguna maksimal 5 menit. Persiapan dimulai sekitar **08.26.52 WIB**; resource uji sudah dibersihkan **08.30.37 WIB**. Konfigurasi production tetap **40 aktif / 1 izin baru per detik**. Tidak mengubah jadwal, kuota, kunci, konfigurasi atau data peserta production.

## Metode

Stack PostgreSQL/Redis/jaringan/volume serta seluruh data dan kunci baru, hanya pada loopback VPS. Source dan pagar antrean sama dengan production. Resource dibatasi: app 1,5 CPU/1.536 MiB, PostgreSQL 0,5 CPU/512 MiB, Redis 0,2 CPU/192 MiB dan Nginx 0,2 CPU/128 MiB.

Generator Python berprioritas rendah pada VPS yang sama: **6.000 sesi logis**, maksimal **80 request sedang berlangsung**, kedatangan awal tersebar 0–10 detik, polling normal 15–20 detik. Retry mengikuti browser: 15–20, kemudian 30–35, hingga 45–50 detik jika terus gagal. Beban antrean berlangsung **90 detik**, lalu peserta yang sudah masuk diberi waktu menyelesaikan pengisian; total generator **159.1 detik**. Bukan 6.000 POST serentak atau benchmark bandwidth Internet.

Penghentian otomatis disiapkan untuk tekanan CPU/memori dan dua probe production gagal/lambat; tidak terpicu pada percobaan ini. Sesi memakai cookie sendiri, data identitas sintetis dan IP bersama. Wilayah di-cache sintetis dan Turnstile hanya dibypass pada lingkungan uji.

## Hasil

| Metrik | Hasil |
| --- | ---: |
| Sesi logis | 6.000 |
| Total request | 31,754 |
| HTTP 200 / 302 | 31,299 / 168 |
| HTTP 503 antrean | **287 (0.90%)** |
| Pengajuan selesai dan retry identik | **56 + 56** |
| Pengguna aktif maksimum sampel | 40 |
| Menunggu maksimum sampel | 5,971 |
| CPU sibuk maksimum host | 95.29% |
| CPU steal maksimum sampel | 44.82% |
| Memori tersedia minimum | 12,502 MiB |

P95: status antrean **215 ms**, formulir **410 ms**, reservasi **623 ms**, dan konfirmasi **290 ms**. Respons 503 tetap dihitung sebagai keterbatasan meskipun klien mengulang otomatis; bukan dianggap lulus hanya karena skrip menangani backoff.

Seluruh 6.000 klien mendapat kesempatan bergabung; pada akhir alur terdapat 5,944 klien menunggu dan 56 selesai. Total ini merupakan sesi logis, bukan 6.000 pengguna yang semuanya mengisi/POST bersamaan.

Integritas stack sintetis: 56 pengajuan, jumlah identitas/reservasi pengajuan unik cocok; tidak overselling, 0 klaim BIB orphan, dan 0 hold aktif tersisa. Tiket 0 karena skenario mengirim pengajuan menunggu admin, bukan persetujuan otomatis.

## Production dan pembersihan

32 probe HTTPS beranda selama uji semuanya HTTP 200, sekitar 12–122 ms. Ini sampel beranda, bukan bukti semua endpoint/pengguna bebas gangguan.

Empat container, dua jaringan dan dua volume uji dihapus tanpa prune global atau menghapus resource nyata. App/web/PostgreSQL/Redis HAKORDIA dan layanan lain tetap berjalan. Setelah cleanup: beranda 200, ruang tunggu 200, dan akses formulir tanpa izin 302 ke antrean. SSH agen ditutup setelah bukti disalin.

## Kesimpulan dan batas

**Pada uji singkat ini, 6.000 sesi tidak membuat website down total dan 56 peserta yang masuk berhasil menyelesaikan pengajuan, tetapi ada respons sibuk pada antrean. Jadi 6.000 belum boleh disebut batas aman tanpa gangguan.**

CPU mencakup generator pada host yang sama; stack uji juga dibatasi resource. Endpoint status mempunyai pagar sekitar 500 request/detik, sehingga respons 503 tidak otomatis berarti PHP/server mati. Tidak diukur pemisahan kontribusi limiter dan upstream.

Belum diuji: beban panjang, generator dari jaringan lain, seluruh unduhan aset/bandwidth/TLS, Turnstile nyata, unggahan besar dan semua endpoint production. Tidak mengubah konfigurasi menjelang war. Hasil 4.000, 6.000 dan [percobaan 10.000](ADMISSION_10000_TEST_2026-11-15.md) merupakan skenario berbeda, bukan tabel batas pasti sampai VPS down.

Bukti lokal privat: `tmp/admission-6k-20261115/stage-6000-8.json`, `production-monitor.json`, `integrity.json`, `cleanup.json`.
