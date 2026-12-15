# Kesiapan war 19 November 2026 pukul 19.30 WIB

Pengujian pada **18 November 2026**, pemeriksaan data production **19.48–20.08 WIB**. Domain: https://hakordiabedasrun.bandungkab.go.id/.

**Alur aplikasi dan antrean lulus untuk 7.000 sesi pada salinan terisolasi. Kestabilan lonjakan koneksi HTTPS baru ke domain publik belum lulus.** Jangan memakai keberhasilan alur aplikasi sebagai jaminan website tidak akan down besok.

## Perlindungan production dan metode

Generator berjalan di laptop macOS, bukan VPS. Seluruh POST pendaftaran, retry dan upload masuk ke lima container sementara dengan PostgreSQL, Redis, dua jaringan, tiga volume terdaftar, serta kunci baru. Mount/jaringan diperiksa tidak berbagi dengan aplikasi production. Port uji hanya loopback dan diakses melalui tunnel SSH. Tidak menyalin peserta atau kredensial production. Bypass Turnstile terbatas pada salinan dengan guard nama dan host database sintetis.

Source mengikuti runtime terbaru: maksimal **40 izin formulir**, pengisian otomatis seluruh tempat kosong, publisher setiap lima detik, polling antrean 15–20 detik, dan percobaan dari landing 45–60 detik. Izin tahap awal termasuk dalam batas 40. Fixture berkuota 250, seperti kuota Batch 3 saat pemeriksaan.

Salinan dibatasi: app 1,5 CPU/1.536 MiB, PostgreSQL 1 CPU/512 MiB, Redis 0,2 CPU/192 MiB, web 0,2 CPU/128 MiB, publisher 0,3 CPU/256 MiB. Ini salinan database fresh dengan pembatasan resource, bukan reproduksi persis ukuran/resource seluruh production. Wilayah pada simulasi memakai cache sintetis; empat endpoint wilayah nyata diperiksa terpisah dengan GET ringan.

Penghentian otomatis: dua sampel CPU sibuk >85% atau CPU steal >45%, memori tersedia <3.500 MiB, kegagalan publisher/monitor, serta probe website utama gagal atau lambat berulang. Profil HTTPS publik berhenti pada kesalahan HTTP/transport. Tidak menaikkan limit atau mengubah konfigurasi production untuk memperoleh hasil lulus.

## Hasil alur pendaftaran dan antrean

Pilot 10 peserta menghasilkan 10 pengajuan dan 10 retry identik, tanpa error. Pilot memakai kuota sintetis yang sama, sehingga tersisa 240 untuk skenario utama.

| Metrik skenario utama | Hasil |
| --- | ---: |
| Sesi berbeda mendapat respons | 7.000 / 7.000 |
| Penyebaran kedatangan yang direncanakan | 30 detik |
| Respons awal terakhir diterima | 47,68 detik |
| Durasi arus / termasuk penyelesaian formulir | 300 / 320 detik |
| Request Umum | 53.674 |
| HTTP 200 / 302 | 52.954 / 720 |
| 5xx / kegagalan transport / respons tak terduga | 0 / 0 / 0 |
| Pengajuan Umum skenario utama / retry identik | 240 / 240 |
| Maksimum formulir aktif / menunggu yang tersampel | 40 / 200 |
| CPU sibuk maksimum saat skenario utama | 65,70% |
| CPU steal maksimum saat skenario utama | 43,85% |
| Memori tersedia minimum saat skenario utama | 12.454 MiB |

Generator membatasi **80 request sedang berlangsung** dan memprioritaskan peserta yang sedang mengisi. Angka 7.000 adalah sesi berbeda, bukan 7.000 koneksi TCP atau POST yang berlangsung sekaligus. Latensi HTTP di bawah tidak menghitung waktu menunggu di antrean kerja generator.

| Operasi Umum | P95 | Maksimum |
| --- | ---: | ---: |
| Status antrean | 400.10 ms | 896.25 ms |
| Percobaan dari landing | 444.89 ms | 1890.57 ms |
| Beranda salinan | 433.18 ms | 1129.90 ms |
| Buka formulir | 776.48 ms | 1006.15 ms |
| Reservasi | 1793.59 ms | 2533.13 ms |
| Refresh hold | 1652.79 ms | 2081.38 ms |
| Wilayah sintetis | 1153.50 ms | 2533.98 ms |
| Kirim pengajuan | 628.71 ms | 1937.35 ms |
| Retry pengajuan | 532.88 ms | 2108.76 ms |

Semua P95 operasi Umum pada skenario ini di bawah dua detik. Pada akhir simulasi, 240 peserta utama selesai dan 6.760 berada pada fase di luar antrean; generator berhenti mencoba masuk setelah batas waktu, sehingga tidak semua pengunjung luar mengamati status akhir sold_out. Seluruh kuota 250 sudah menjadi pengajuan pending dan tidak ada hold database aktif. Antrean bukan jaminan tiket.

Secara bersamaan, **18 pengajuan Undangan dewasa** dan retry berhasil. Dua peserta di bawah 17 tahun juga berhasil mengunggah PDF **1 MiB dan 5 MiB**, masing-masing di-retry ke bukti kirim yang sama. Waktu kirim sekitar **3,80 dan 5,66 detik**, sehingga unggahan besar tidak memenuhi target dua detik. Pemeriksaan penyimpanan memastikan tepat dua berkas terenkripsi, hasil dekripsi utuh sesuai checksum, tanpa berkas retry ganda.

Verifikasi database sintetis: **270 pengajuan, 270 identitas pengajuan unik, 270 reservasi pengajuan unik, 270 klaim BIB**, tanpa overselling, BIB orphan atau hold aktif. Rinciannya 250 Umum (10 pilot + 240 utama) dan 20 Undangan. Tiket/QR sintetis masih nol karena validasi admin massal tidak dijalankan; pengajuan tidak otomatis menerbitkan tiket.

## HTTPS domain production: temuan yang belum lulus

Setelah stack sintetis dihapus, generator laptop mengakses GET beranda melalui DNS/TLS/proxy production nyata. Profil awal membuka satu koneksi HTTPS baru per request, maksimum 80 berlangsung.

| Profil target | Selesai / target | Respons | Durasi aktual | P95 | Hasil |
| --- | ---: | --- | ---: | ---: | --- |
| 50 koneksi baru/detik | 500 / 500 | 500 × 200 | 10,44 dtk | 1.286,63 ms | Lulus profil ini |
| 100 koneksi baru/detik | 300 / 1.500 | 255 × 200; 45 gagal mendapat respons HTTP | 9,62 dtk | 6.537,26 ms | Dihentikan otomatis |
| 7.000 request, target sekitar 233/detik | Tidak dijalankan | — | — | — | Tahap sebelumnya gagal |

Profil awal mencatat status 0 untuk exception transport; jenis exception tidak disimpan per request. Karena itu jangan menyebut seluruhnya sebagai HTTP 502/5xx atau menganggap titik kegagalan TLS sudah terbukti. Kesalahan terjadi pada profil koneksi baru; kesimpulan penyebab memerlukan diagnosis tambahan. Website kembali merespons health check 200 sekitar 0,195 detik setelah beban dihentikan.

Collector mencatat **CPU steal 71,33% pada 20.00.04 WIB** dan **64,81% pada 20.00.09 WIB**; ambang keselamatan terpicu. Pada kedua sampel itu CPU sibuk masing-masing 20,44% dan 23,24%, dengan memori tersedia lebih dari 12.600 MiB. Lonjakan terjadi sekitar kegagalan ingress, tetapi belum membuktikan penyebab tunggal. Pemeriksaan layanan setelahnya tidak menunjukkan memori habis atau gangguan yang menetap.

## Diagnosis tambahan dengan beban lebih kecil

Setelah baseline kembali rendah, empat profil terpisah dijalankan dengan pencatatan waktu koneksi dan respons. Maksimum 80 request berlangsung dan penghentian ambang tetap aktif.

| Profil target | Hasil | Durasi aktual | P95 total |
| --- | --- | ---: | ---: |
| new-tls-10rps | 200 × HTTP 200 | 20.23 dtk | 429.33 ms |
| keepalive-50rps | 500 × HTTP 200 | 10.21 dtk | 228.54 ms |
| new-tls-50rps | 500 × HTTP 200 | 10.76 dtk | 668.63 ms |
| keepalive-100rps | 1500 × HTTP 200 | 16.52 dtk | 1451.68 ms |

Tidak ada error pada profil diagnosis tersebut. Target 100 request/detik dengan koneksi dipakai ulang berhasil menyelesaikan 1.500 request dalam 16,52 detik; ini tidak membatalkan kegagalan profil koneksi baru sebelumnya. TCP ListenDrops/ListenOverflows/SynRetrans tidak bertambah selama diagnosis yang lebih kecil, bukan bukti bahwa tidak ada gangguan pada profil gagal. CPU steal diagnosis mencapai 37,93%. Penyebab pasti—termasuk pengaruh node VPS, proxy dan jalur laptop—belum dipisahkan sepenuhnya. Belum ada dasar menentukan “maksimum pengunjung” dari angka request/detik ini.

## Pemeriksaan akhir dan integritas

- 107 checksum source/config runtime cocok dengan baseline awal. Cache konfigurasi efektif tetap sama. Fingerprint 12 tabel bisnis yang dibandingkan identik, termasuk identitas, reservasi, pengajuan, tiket, kuota dan batch.
- Production tetap publik, batas formulir tetap 40, dan jadwal Batch 3 tetap **19 November pukul 19.30 WIB**. Saat pemeriksaan akhir, Batch 3 masih **250 tersedia, nol pengajuan, nol hold aktif**.
- Beranda, health check, status antrean dan empat endpoint wilayah nyata merespons 200; formulir tanpa izin merespons 302 ke ruang tunggu. Status antrean production scheduled sesuai jadwal besok.
- CSS/JavaScript, poster dan kedua logo yang diperiksa merespons 200. Gzip aktif; aset build memakai cache immutable satu tahun, gambar yang diperiksa tujuh hari. Tidak ditemukan referensi aset domain sendiri dengan HTTP pada beranda HTTPS. Video hero production nonaktif.
- Lima container uji final, dua jaringan dan tiga volume yang dicatat metadata dihapus spesifik. Tidak melakukan prune global. Collector serta tunnel milik tugas dihentikan; kredensial sintetis tidak dipertahankan. Tidak merestart layanan production/proxy, menjalankan migrasi production, reset/restore data atau flush Redis/sesi.

Setup pertama sempat terhenti karena konfigurasi FPM runtime tidak ada pada source arsip awal; container uji awal dan resource bernama terkait dibersihkan sebelum pengujian. Volume anonim tak terikat dari percobaan awal tidak diaudit menyeluruh. Dua kesalahan helper akhir—decoding gzip dan alias checksum lokal—diperbaiki; baseline pembanding diturunkan dari arsip sebelum tes yang asli, bukan dari kondisi sesudah tes. Tidak ada perubahan aplikasi production untuk menyesuaikan hasil.

## Keputusan kesiapan dan tindakan sebelum war

**Alur aplikasi/kuota lulus, tetapi kesiapan lonjakan akses publik masih bersyarat.** Prioritaskan pemeriksaan Hostinger untuk interval **18 November 2026 sekitar 19.59–20.01 WIB**, dengan lampiran sampel CPU steal dan kegagalan koneksi di atas. Minta pemeriksaan kondisi node/jatah CPU saat interval tersebut; jangan menganggap penggunaan memori rendah atau snapshot normal sesudah kejadian membuktikan lonjakan tidak terjadi.

Pertahankan batas 40. Selesaikan pemeriksaan kestabilan ingress lalu uji ulang terkontrol sebelum menyatakan siap menghadapi burst besar. Pengurangan koneksi yang mencapai origin melalui lapisan depan dapat dipertimbangkan sebagai pekerjaan terpisah, bukan perubahan yang sudah dilakukan pada tes ini. Hotfix aplikasi sebelumnya belum dipush; jangan menimpa runtime dengan image lama saat redeploy.

Belum diuji: 7.000 TCP/POST serentak pada satu detik, seluruh aset dari 7.000 browser, Turnstile manusia nyata, wilayah dingin secara massal, 40 upload besar serentak, penerbitan tiket/QR massal, ekspor/admin berat bersamaan, serta beban berjam-jam. Regresi source sebelumnya telah lulus 307 tes backend/6.545 assertion dan 181 frontend sebelum uji beban ini; tidak diulang karena tugas ini tidak mengubah source bisnis.

Bukti rinci privat di luar pelacakan Git: `tmp/war-readiness-20261118/`. Laporan tidak memuat NIK, data peserta asli, password atau token undangan.
