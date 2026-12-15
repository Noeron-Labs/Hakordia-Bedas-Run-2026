# Uji 7.000 sesi — kesiapan war 17 November 2026

**Pemeriksaan 16 November 2026, sekitar 18.45–19.16 WIB.**

**Seluruh 7.000 sesi berhasil diuji pada skenario akhir tanpa error HTTP; cadangan CPU dan target latensi masih menjadi catatan.** Ini bukan jaminan bebas downtime atau bukti 7.000 POST/koneksi aktif serentak pada satu detik.

Jadwal production tetap **17 November 2026 pukul 12.30 WIB**, kuota Batch 2 **211**. Batas tetap **40 formulir aktif / maksimum 1 izin baru per detik**. Tidak mengubah source, konfigurasi, data peserta, jadwal, kuota, BIB/QR atau kunci production.

## Metode yang digunakan

Generator dijalankan dari **laptop**, agar CPU generator tidak ikut membebani VPS seperti pada pengujian terdahulu. Alur pendaftaran memakai stack sementara di VPS dengan database PostgreSQL, Redis, volume, jaringan, dan kunci baru; hanya loopback yang dibuka melalui SSH. Tidak berbagi volume atau koneksi database production.

Source disalin dari runtime nyata. APP_ENV pada stack uji production sehingga cache landing ikut berjalan. Hanya salinan FormProtection pada stack uji diberi bypass Turnstile dengan pemeriksaan nama/host database sintetis yang eksplisit. Wilayah memakai cache sintetis. Tidak memasang bypass pada production.

Skenario akhir:

- 7.000 cookie/session logis terpisah, kedatangan direncanakan tersebar dalam 30 detik; seluruh sesi benar-benar mendapat respons awal dalam **33,95 detik**.
- Maksimal **80 request sedang berlangsung**, dengan pool koneksi persisten melalui SSH terkompresi. Ini bukan 7.000 sambungan TCP sekaligus.
- Peserta yang belum mendapat tempat membuka landing dan mengikuti cooldown server 45–60 detik; peserta di ruang tunggu memeriksa 15–20 detik. Request pengisian mendapat prioritas pada generator agar tidak tertahan backlog kedatangan awal.
- Arus antrean 180 detik, kemudian formulir yang sudah masuk diberi waktu menyelesaikan pengisian. Total generator **227,1 detik**.
- Pengisian mencakup reservasi, refresh hold, empat level wilayah, jeda pengisian 25–45 detik, pengiriman dan retry idempoten.
- Jalur Undangan diuji bersamaan, 18 peserta dengan interval lima detik.

Resource stack akhir: app 1,5 CPU/1.536 MiB; PostgreSQL **1 CPU/512 MiB**; publisher **terpisah 0,3 CPU/256 MiB**; Redis 0,2 CPU/192 MiB; Nginx 0,2 CPU/128 MiB. Publisher terpisah mengikuti pemisahan scheduler/FPM pada production. Batas resource ini hanya untuk stack uji; resource production tidak diubah.

Penghentian otomatis disiapkan untuk dua sampel CPU sibuk >85% atau steal >45%, memori tersedia <3.500 MiB, probe production gagal/lambat berulang, atau publisher uji gagal. Sampel CPU mencakup seluruh layanan pada VPS, bukan aplikasi ini saja.

## Hasil skenario akhir 7.000 sesi

| Metrik | Hasil |
| --- | ---: |
| Sesi berbeda benar-benar terjangkau | **7.000 dari 7.000** |
| Request Umum | **41.202** |
| HTTP 200 / 302 | 40.893 / 309 |
| 5xx / timeout / respons tak terduga | **0 / 0 / 0** |
| Pengajuan Umum selesai + retry identik | **103 + 103** |
| Pengajuan Undangan selesai + retry identik | **18 + 18** |
| Formulir aktif maksimum sampel | **40** |
| Menunggu maksimum sampel | **210** |
| CPU sibuk maksimum sampel | **62,29%** |
| CPU steal maksimum sesaat | **53,70%** |
| Memori tersedia minimum | **12.353 MiB** |

Request Undangan tidak termasuk jumlah request Umum di atas. Sampel steal tinggi tidak berlangsung dua kali berturut-turut; penghentian tidak terpicu pada skenario akhir.

Pada akhir arus terdapat **6.789 sesi di luar antrean**, 108 menunggu dan 103 selesai. Dengan demikian peserta tidak semuanya diberi nomor antrean ribuan. Antrean bukan jaminan tiket; PostgreSQL tetap memeriksa ketersediaan saat reservasi/pengiriman.

| Operasi Umum | P95 | Maksimum |
| --- | ---: | ---: |
| Status antrean | 467,24 ms | 1.393,66 ms |
| Landing | 282,16 ms | 1.879,44 ms |
| Percobaan masuk dari landing | 188,20 ms | 1.360,60 ms |
| Formulir | **2.022,13 ms** | 2.503,08 ms |
| Reservasi | **2.167,51 ms** | 3.268,47 ms |
| Refresh hold | 481,22 ms | 889,90 ms |
| Konfirmasi | 1.596,91 ms | 3.732,01 ms |
| Retry konfirmasi | 229,03 ms | 760,14 ms |

**Target P95 dua detik belum seluruhnya terpenuhi:** formulir dan reservasi sedikit melewatinya. Pada 18 pengiriman Undangan, maksimum sekaligus P95 sampel adalah **2.349,79 ms**. Jadi kelulusan fungsi/integritas dan nol error HTTP tidak disamakan dengan semua target performa lulus.

## Uji HTTPS melalui domain production

Setelah stack sintetis dibersihkan, generator laptop mengirim GET ke beranda melalui DNS/TLS/Traefik nyata. **Setiap request membuka koneksi HTTPS baru**, maksimum 80 sedang berlangsung. Tidak memakai cookie/NIK atau mengirim pendaftaran ke production.

| Tahap | Request | Waktu | Respons | P95 | P99 |
| --- | ---: | ---: | --- | ---: | ---: |
| Pemanasan 100 request/detik | 1.000 | 10,21 detik | 1.000 × 200 | 366,87 ms | 560,44 ms |
| 7.000, sekitar 233 request/detik | **7.000** | **30,12 detik** | **7.000 × 200** | **519,53 ms** | 1.128,65 ms |

Pada tahap utama, 6.786 request mendapat cache HIT, sekitar **96,94%**. Payload beranda total sekitar 69,2 MB; seluruh gambar, JavaScript, CSS dan video tidak diunduh ulang oleh generator.

CPU sibuk sempat **92,25%** pada satu interval lima detik, kemudian turun ke 74,50%; ambang penghentian dua sampel berturut-turut tidak terpicu. Ini menunjukkan **cadangan untuk burst yang lebih tajam masih tipis**, walaupun request tetap berhasil. Nilai CPU 100% pada sampel awal berinterval hampir nol tidak digunakan; statistik menggunakan interval lima detik selama arus HTTPS.

Semua probe beranda/health yang terekam pada monitor skenario akhir tetap 200. Ini sampel pemantauan, bukan bukti setiap endpoint/pengguna selalu bebas gangguan.

## Percobaan yang tidak dihitung sebagai lulus

Hasil sebelumnya tidak dihapus atau digabungkan dengan skenario akhir:

1. Pilot eksternal 500 sesi menyelesaikan 14 pengajuan/retry tanpa error HTTP. Koneksi SSH awal menambah latensi. Kalibrasi 100 request menunjukkan P95 SSH sekitar 950 ms dan loopback sekitar 503 ms; transport kemudian memakai pooling/kompresi. Angka latensi dari metode berbeda tidak dibandingkan sebagai peningkatan aplikasi.
2. Percobaan 7.000 pertama menjangkau semua sesi, tetapi 131 respons paused muncul setelah fixture menghapus state Redis sebelum snapshot awal diterbitkan. Ini menguji fail-closed, bukan kelulusan kesiapan. Generator juga belum memprioritaskan operasi pengisian.
3. Percobaan selanjutnya menjangkau 7.000 dalam 30,13 detik. Publisher yang dijalankan di container app berkuota CPU mengalami dua timeout enam detik; snapshot kedaluwarsa dan gerbang memberi paused. Pengujian dihentikan, dengan satu timeout HTTP dan sejumlah pengiriman belum selesai. Hasil ini **tidak lulus**.
4. Pada skenario akhir, publisher dipisahkan sebagaimana scheduler production dan batas CPU database uji dinaikkan dari 0,5 menjadi 1. Snapshot terus diperbarui dan pengiriman selesai. Tidak ada tuning/patch production untuk mendapatkan hasil ini.

Perbedaan resource/topologi dan transport berarti hasil baru tidak dapat dipakai untuk menyatakan kapasitas VPS meningkat dibanding uji 4.000/6.000 sebelumnya. Namun, pengujian ini mengurangi pengaruh generator terhadap CPU server dan mencakup ingress HTTPS nyata.

## Integritas dan pembersihan

- Seluruh stack sintetis, termasuk percobaan sebelumnya: **202 pengajuan, 202 identitas pengajuan unik, 202 reservasi pengajuan unik**, nol overselling, nol hold aktif dan nol klaim BIB orphan.
- Tiket sintetis masih nol: alur HTTP mengirim untuk menunggu validasi admin, bukan menerbitkan QR otomatis. Pengujian aturan penerbitan/QR tetap mengacu pada suite sebelumnya, bukan klaim uji penerbitan massal pada tahap ini.
- Lima container, dua jaringan dan dua volume uji dihapus secara spesifik, tanpa prune global. Monitor/tunnel SSH agen dihentikan dan kredensial uji dihapus.
- Sebanyak 47 checksum source PHP/config efektif production cocok dengan kondisi awal. Tidak ada migration, reset/restore database, flush Redis/sesi, perubahan batch/kuota atau restart layanan production.
- Pemeriksaan database production menggunakan transaksi READ ONLY. Situs tetap online; pengajuan bergerak 659 → 660 dan tiket 535 → 570 selama aktivitas production. Data baru tidak ditimpa dengan restore. Perbandingan jumlah bukan bukti semua baris identik; perlindungan utama adalah isolasi koneksi/volume dan tidak adanya operasi mutasi production dari pengujian.
- Pemeriksaan akhir: Batch 2 masih scheduled, **17 November 12.30 WIB, kuota 211**; admission tetap 40/1, state scheduled, TTL snapshot positif, tanpa antrean Umum aktif. PostgreSQL mencatat nol deadlock.
- Suite regresi sebelumnya, 291 tes backend/6.311 assertion dan 181 frontend, serta delapan tes teks/antrean terbaru tetap menjadi acuan; tidak diulang seluruhnya pada tugas beban ini karena source bisnis tidak diubah.

## Batas kesiapan

**Skenario 7.000 yang dijelaskan berhasil selesai tanpa error HTTP. Belum ada dasar untuk menjamin war 7.000 orang tidak akan down.** Latensi beberapa operasi sedikit melewati target dan CPU ingress sempat mendekati penuh.

Belum diuji: 7.000 POST/TCP aktif serentak pada satu detik, seluruh unduhan aset dari 7.000 browser, beban panjang, Turnstile manusia nyata, cache wilayah dingin/EMSIFA nyata, upload besar, dan operasi admin berat bersamaan. CPU steal serta beban layanan lain tetap dapat berubah.

Pertahankan 40 aktif/1 masuk per detik dan cache production. Pantau CPU/steal, TTL publisher dan 5xx sebelum serta selama pembukaan. Jangan menaikkan batas berdasarkan hasil ini atau redeploy image lama: hotfix runtime belum dipush.

Bukti privat yang diabaikan Git: tmp/readiness-7k-20261116/. Laporan tidak memuat data pribadi peserta asli atau kredensial.
