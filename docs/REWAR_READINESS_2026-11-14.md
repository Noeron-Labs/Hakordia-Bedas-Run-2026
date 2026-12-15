3# Uji kesiapan war ulang — 14 November 2026

Target pembukaan: **19.00 WIB, 14 November 2026**. Domain: https://hakordiabedasrun.bandungkab.go.id. Pengujian dan pemantauan ditutup pukul **16.40 WIB**, jauh sebelum batas 18.30 WIB. Semua waktu dalam laporan ini menggunakan WIB.

## Penilaian

**Proteksi aplikasi dan antrean telah diperbaiki dan lulus uji bertahap. Kapasitas 4.000 orang mengirim pendaftaran serentak belum tersertifikasi.** Gunakan gerbang sekitar 8 formulir baru/detik dan ruang tunggu; jangan mengartikannya sebagai 4.000 peserta langsung diproses bersama. Uji internet menunjukkan latensi yang tidak konsisten, termasuk timeout, sedangkan CPU steal sempat mencapai 71.0%. Risiko infrastruktur ini belum dapat dihilangkan melalui perubahan aplikasi.

**Tindakan panitia sebelum war:** batch Umum masih berstatus `closed` dan waktu bukanya masih jadwal lama 12.30 WIB pada pemeriksaan 16.24 WIB. Simpan status Terjadwal dan waktu buka **14 November 2026 pukul 19.00 WIB** melalui admin. Jangan mengubah batch Undangan. Penutupan ini dipertahankan sesuai instruksi pengguna, bukan dibuka otomatis oleh pengujian.

## Perlindungan data dan lingkup

- Production hanya menerima GET diagnostik/halaman/status/aset/wilayah, tanpa POST pendaftaran, persetujuan, pembatalan, scanner atau ekspor data peserta. GET formulir/wilayah dapat membuat sesi anonim yang kedaluwarsa setelah 120 menit; tidak mengklaim slot.
- Dua pengajuan Umum yang harus dipertahankan tetap ada dan menunggu validasi. Reservasi Umum tetap dua `submitted`; sisa kuota yang ditampilkan 248. Tidak mengubah NIK, BIB, QR, jadwal, atau kuota.
- Pengajuan Undangan meningkat dari 157 pada snapshot awal menjadi 165 pada pemeriksaan penutup 16.40 WIB, saat pengujian tidak mengirim formulir production. Jalur Undangan tetap berjalan; data tersebut tidak dipulihkan ke snapshot lama.
- Seluruh pengiriman sintetis, perebutan kuota, penerbitan tiket/QR dan operasi race pack memakai PostgreSQL dan container lokal terpisah. Kunci, password, identitas dan data uji baru; tidak memakai salinan peserta production untuk simulasi pendaftaran.
- Tidak melakukan reset, migration, restore production, recreate container, restart VPS/database, atau restart proxy bersama. Perubahan source memakai backup dan pemeriksaan hash; Nginx/FPM direload graceful. File asli, volume dan kunci aplikasi dipertahankan.

## Temuan dan tindakan yang sudah aktif

1. **Worker Nginx lama masih melayani konfigurasi sebelum proteksi antrean.** Sebagian respons tidak memiliki header diagnostik konfigurasi baru dan penerimaan formulir melampaui 8/detik. Worker lama diverifikasi lalu dihentikan dengan SIGQUIT secara individual. Sesudahnya, seluruh respons diagnostik sesuai dan penerimaan kembali sekitar 248 request/30 detik. Header diagnostik sementara dihapus; hanya empat worker Nginx dari konfigurasi terbaru yang tersisa.
2. **Konfirmasi berbagi limit 60/IP/menit.** Tes 65 peserta berbeda pada IP bersama gagal sebelum perbaikan. Kini memakai limiter `confirmation`: 600/IP/menit dan 20/sesi/menit. Peserta berbeda dapat mengirim, sedangkan satu sesi tetap dibatasi meskipun mengganti ID reservasi.
3. **Daftar wilayah berbagi limit 120/IP/menit.** Kini limiter `regions`: 1.200/IP/menit dan 60/sesi/menit. Tes 65 peserta × empat daftar wilayah serta batas spam sesi lulus. Simulasi HTTP terpisah 100 peserta pada satu IP menyelesaikan 400 request tanpa 429/5xx.
4. **Cache wilayah publik dipersiapkan melalui service yang sudah ada.** Provinsi, kabupaten/kota Jawa Barat, serta daftar/detail kecamatan/kelurahan Kabupaten dan Kota Bandung: 187 data sudah tersimpan, 309 dimuat baru, 0 gagal. Store Redis, TTL mengikuti service satu hari. Tidak menyusun atau mengarang data wilayah dan tidak mengubah data peserta; wilayah lain tetap memakai mekanisme fetch/cache biasa.
5. Cache publik, jitter polling, penghentian polling selama hold, prioritas pemilik reservasi, ruang tunggu acak, serta penonaktifan video dari mitigasi sebelumnya dipertahankan. Mutasi kuota/BIB tetap melalui transaksi PostgreSQL.

Source limiter dan cache route dicocokkan pada app, worker dan scheduler. FPM aplikasi sudah direload. Tidak ada dependensi atau skema baru. Source lokal perlu disertakan pada push/rilis berikutnya; **jangan redeploy repository/image lama yang menimpa hotfix aktif**.

## Pengujian lokal terisolasi

| Pemeriksaan | Hasil |
|---|---|
| Backend PostgreSQL, termasuk concurrency slot terakhir/NIK/BIB/nomor khusus/paket/tiket/race pack | **269 tes, 6.090 assertion lulus** |
| Frontend | **175 tes lulus** |
| TypeScript, build frontend dalam image, build Docker app/web, Pint | Lulus |
| Nginx dengan FastCGI sintetis | Cache HTML/JSON/metadata terpisah, cookie/privat dikecualikan, kanonisasi, admission 302/409 dan prioritas hold lulus |
| Pendaftaran Umum | Tepat **300 pengajuan untuk 300 slot**, tidak oversell; 270 pengiriman pada retest beserta retry idempoten, ditambah 30 pengajuan kalibrasi |
| Pendaftaran Undangan | 61 pengajuan dan retry idempoten lulus |
| Jaringan bersama | 91 pengajuan HTTP dari satu IP lulus; 400 request daftar wilayah dari satu IP lulus |
| Race HTTP slot terakhir / NIK sama | Masing-masing hanya satu reservasi; sebagian pengunjung lebih dulu masuk antrean. Concurrency langsung tanpa antrean juga diuji suite PostgreSQL |
| Operasional E2E | Validasi admin/retry, dua BIB/QR unik, SVG QR, PNG unduhan identik dengan gambar tiket, race pack dan booth idempoten, ekspor satu Sheet1 lulus |
| Chrome desktop/mobile | Home HTTP 200, 17 request awal sekitar 558 KB, tidak ada error JS/request gagal/overflow pada sampel. Bukan audit Lighthouse atau uji perangkat fisik |

Pengujian sintetis memakai mock Turnstile hanya di container uji dengan guard database khusus dan fixture wilayah sintetis. Production tidak memiliki bypass tersebut. Konfigurasi Turnstile production terisi dan hostname sesuai; kapasitas/latensi layanan Turnstile tidak diuji beban. Sesi formulir dari internet teramati memiliki IP publik, sehingga proxy tidak menyatukan semua pengunjung menjadi satu IP internal.

## Uji production melalui origin

Generator k6 Linux resmi dengan checksum cocok, dijalankan dalam container sementara **maksimal 1 vCPU/1 GiB**, tanpa port publik. HTTPS tetap diverifikasi; hostname diarahkan ke loopback VPS untuk melewati jalur internet penguji. Beban generator ikut memakai CPU VPS, sehingga hasil bukan pengukuran dari mesin beban independen.

Skenario `status`: metadata publik. `mixed`: 70% Home, 20% metadata, 8% ruang tunggu, 2% formulir baru. Masing-masing sekitar 30 detik, bertahap, dengan jeda. Tabel ini merupakan retest sesudah worker lama dihentikan.

| Skenario | Request selesai | p95 | 5xx/timeout | Iterasi terlewat | Hasil |
|---|---:|---:|---:|---:|---|
| status-134 | 4,021 | 6.8 ms | 0 | 0 | Lulus |
| status-200 | 6,001 | 24.0 ms | 0 | 0 | Lulus |
| mixed-150 | 4,500 | 60.1 ms | 0 | 0 | Lulus |
| mixed-200 | 6,001 | 106.4 ms | 0 | 0 | Lulus |


### Antrean formulir

Campuran navigasi HTML dan Inertia; HTTP 302/409 ke ruang tunggu adalah hasil yang diharapkan dan dihitung terpisah, bukan disamarkan sebagai formulir berhasil. Tidak mengikuti redirect atau mengirim data pendaftaran.

| Skenario | Request selesai | p95 | 5xx/timeout | Iterasi terlewat | Hasil |
|---|---:|---:|---:|---:|---|
| admission-25 | 751 | 73.4 ms | 0 | 0 | Lulus |
| admission-100 | 3,000 | 53.3 ms | 0 | 0 | Lulus |
| admission-134 | 4,020 | 66.7 ms | 0 | 0 | Lulus |
| admission-200 | 6,001 | 283.1 ms | 0 | 0 | Lulus |
| admission-333 | 9,991 | 418.3 ms | 0 | 0 | Lulus |


Pada **4.020 kunjungan/30 detik**, 248 mendapat formulir dan 3.772 masuk ruang tunggu. Pada **9.991 kunjungan/30 detik**, 248 mendapat formulir dan 9.743 masuk ruang tunggu (4.874 HTTP 302 dan 4.869 HTTP 409). Ini menguji arus kedatangan/retry, **bukan 4.000 VU atau 4.000 POST serentak**, dan bukan antrean FIFO/jaminan slot.

### Batas yang tidak lulus

- Sebelum worker lama dihentikan, campuran target 200 request/detik melewatkan 46 iterasi dan p95 sekitar 1,7 detik; sesudah perbaikan, retest 200/detik lulus tanpa iterasi terlewat.
- Uji internet awal status target 150/detik mengalami 305 timeout/error dari 1.208 request dan dihentikan otomatis. Uji internet ulang target 50/detik menghasilkan 961 respons valid tanpa 5xx, tetapi p95 sekitar 3,48 detik serta 34 iterasi terlewat. Jadi kapasitas internet stabil belum terbukti.
- Burst pendek origin target 300/detik selama lima detik menyelesaikan 1.490 request valid tanpa 5xx, tetapi melewatkan 11 iterasi. Target burst 500/800 tidak dilanjutkan. Ini tidak boleh dipakai untuk mengklaim 4.000 pengunjung dalam lima detik lulus.
- Kalibrasi awal juga memperbaiki jumlah VU generator, penanda JavaScript ruang tunggu, dan konfigurasi proxy wildcard pada lingkungan uji. Hasil kalibrasi gagal tidak dihitung sebagai kelulusan. Satu probe CLI awal salah asumsi relasi model dan diperbaiki menjadi query baca; tidak menulis data peserta.

## Kondisi server dan risiko

RAM tersedia paling rendah sekitar 12.21 GiB pada sampel. Container web tetap healthy. Terdapat **satu probe `/up` timeout pada batas tiga detik**, sekitar 16.00 WIB; CPU steal pada sampel berikutnya mencapai 71%, lalu respons kembali pulih. Fase tersebut merupakan uji WAN tanpa generator beban di VPS. Fluktuasi ini tidak boleh dihapus dari hasil hanya karena pemeriksaan berikutnya sehat.

Pemeriksaan datastore penutup: PostgreSQL memakai satu dari 100 koneksi, tidak ada lock menunggu atau deadlock kumulatif; Redis tidak mencatat eviction, AOF aktif dan status snapshot terakhir ok. Disk masih tersedia sekitar 170 GiB, pemakaian 12% dan inode 3%. Ini merupakan snapshot, bukan jaminan saat trafik puncak.

Monitoring sempat terputus pada 16.11.14–16.18.10 WIB (416 detik), ketika koneksi SSH perlu disambungkan kembali, di luar fase beban. Tidak ada klaim pemantauan uptime tanpa putus.

Pengguna menyatakan hPanel tidak menampilkan peringatan pembatasan CPU. Data terminal belum membuktikan adanya throttling Hostinger; CPU steal menunjukkan waktu CPU guest tidak tersedia, sementara penyebab penjadwalan/hypervisor perlu dikonfirmasi penyedia. Jangan menaikkan FPM tanpa pengukuran atau menganggap RAM longgar berarti CPU aman.

Ruang tunggu lokal bukan perlindungan DDoS, bukan FIFO, dan cookie prioritas bukan otorisasi. Edge/CDN/waiting room terkelola serta kapasitas host independen belum dikonfigurasi atau dibuktikan pada pengujian ini. Jangan mengaktifkan cache bersama untuk tiket, admin, Undangan atau halaman privat.

## Backup dan pemulihan

Backup akhir dibuat **16.29 WIB**: database, unggahan privat terenkripsi, konfigurasi aplikasi dan metadata container. Arsip privat tersimpan pada VPS dan laptop di luar Git. SHA-256 arsip: `1d739eb5343bb8416c3eeedfbd18ea56ea71b12b75675eda0559a87a4323e253`. SHA-256 dump: `777a155c4464545bd0e25607de9785f4f538ffc01efde12e0ff65f57151bcbcd`. Transfer dan checksum keempat berkas internal diverifikasi.

Dump sebelum perubahan sudah benar-benar direstore ke PostgreSQL baru, tanpa jaringan/port publik, berisi dua pengajuan Umum yang dipertahankan dan tidak memiliki foreign key tidak tervalidasi. Backup akhir juga benar-benar direstore lagi ke PostgreSQL terpisah: dua pengajuan Umum yang dipertahankan ada, dan tidak ada foreign key yang tidak tervalidasi. Tidak pernah diarahkan ke database production. Pemulihan seluruh aplikasi/unggahan dan dekripsi setiap lampiran belum diuji sebagai satu latihan disaster recovery.

## Pemeriksaan sebelum 19.00 WIB

1. Simpan jadwal baru Umum dan status Terjadwal; cek countdown dari perangkat peserta. Dua pengajuan lama tetap diperhitungkan. Undangan tetap berjalan.
2. Hindari redeploy, restart, clear cache/sesi, reset atau uji beban dekat pembukaan. Jika perlu rilis, gunakan source hotfix terbaru dan volume/kunci yang sama, lalu lakukan pemeriksaan ringan sebelum 18.30 WIB.
3. Pantau `vmstat 1` (terutama `st`, `id`, `wa`), kesehatan app/web/PostgreSQL/Redis dan latensi dari jaringan lain. Mintakan pemeriksaan Hostinger atas CPU steal pada sekitar **16.00 WIB**, tanpa menyimpulkan penyebab pasti.
4. Bila akses memburuk, batasi penerimaan baru jalur Umum secara terkontrol sambil mempertahankan Undangan/hold yang sudah berjalan. Jangan melakukan reset atau restore snapshot lama untuk mengatasi overload, karena akan membuang pendaftaran Undangan yang masuk setelah backup.

Raw hasil dan fixture disimpan di direktori uji privat/diabaikan Git. Laporan ini sengaja tidak memuat NIK, kontak, jawaban privat, token tiket/Undangan, password, APP_KEY atau dump.

## Penutupan 16.40 WIB

App, web, PostgreSQL dan Redis healthy; worker dan scheduler running (tidak memiliki healthcheck khusus). Empat worker Nginx memakai konfigurasi terkini; header diagnostik sementara sudah dilepas. Generator/monitor uji dihentikan dan koneksi SSH milik agen ditutup. Empat container, dua jaringan dan dua volume sintetis lokal sudah dihapus; container development pengguna dipertahankan. Backup/hasil audit tetap privat dan tidak masuk Git.

Pemeriksaan HTTP terakhir: 21/21 HTTP 200, median 0,31 detik dan maksimum 0,46 detik. Ini sampel ringan setelah beban berakhir; tidak membatalkan hasil WAN yang gagal memenuhi ambang atau fluktuasi CPU sebelumnya. Jadwal Umum pada pemeriksaan penutup masih closed dengan waktu lama 12.30 WIB dan harus diubah pengguna untuk war pukul 19.00 WIB.
