# Bukti lanjutan untuk Hostinger — 18 November 2026

Bukti yang diminta spesialis berhasil dikumpulkan dari VPS tanpa instalasi paket, restart, perubahan firewall atau perubahan data peserta. Rekaman berlangsung **21.13.03–21.16.04 WIB**. `sar` sudah terpasang sebelum tugas ini. Berkas dukungan privat berada di `tmp/hostinger-evidence-20261118/BUKTI_HOSTINGER_VPS1241688_2026-11-18.zip`; IP generator hanya dicantumkan di dalam paket privat.

## Temuan

- Pengiriman GET HTTPS dari laptop dimulai **21.14.48,777**, selesai **21.15.10,714 WIB**. Baru tahap target **10 koneksi baru/detik** yang berjalan; 50/100 tidak diteruskan karena ambang CPU steal tercapai.
- **141 request selesai, semuanya HTTP 200**. P95 total **4.544,602 ms**; P95 pembukaan koneksi (DNS/TCP/TLS) **2.773,116 ms**. Tidak ada request gagal pada uji ulang ini. Bukti kegagalan lama pukul 20.00 tetap disertakan sebagai hasil agregat, tanpa merekonstruksi timestamp/jenis exception yang tidak direkam.
- **21.15.04:** `vmstat` st **67** dan `sar` all %steal **67,00**. `top` CPU 0–3 mencatat **69,4 / 66,4 / 64,5 / 67,6 st**. Sar pada sampel yang sama mencatat usr 19,75%, sys 10,25%, soft 0,50%.
- Collector `/proc/stat` mencatat agregat **68,15% steal / 19,60% busy** pada 21.15.03,815; perbedaan kecil sesuai offset jendela sampling. Jiffies asli per vCPU tersimpan untuk perhitungan ulang.
- Sebelum beban terkirim, terjadi **54,79% steal pada 21.14.02**. Setelah beban berhenti, tercatat **46,14% pada 21.16.01**. Ini memperluas bukti waktu yang perlu diperiksa spesialis; belum membuktikan penyebab tunggal.
- IP sumber diamati pada SSH ke VPS dan cocok dengan koneksi HTTPS pada satu health probe setelah beban berhenti, melalui `ss` dalam namespace reverse proxy. IP historis pengujian pukul 20.00 belum dikonfirmasi. Pemeriksaan IP pihak ketiga tidak dijalankan setelah ditolak peninjauan otomatis; dipakai pembacaan pada VPS yang sudah diotorisasi.
- Log proxy/web tersaring tidak memiliki baris handshake/TLS/timeout/reset yang cocok pada level logging aktif. Tidak mengubah konfigurasi logging; tidak menganggap log kosong sebagai bukti tidak ada perlambatan.

## Isi paket dan verifikasi

Paket menyertakan output SSH asli lengkap `top`, `vmstat`, `sar`, cuplikan teks puncak, counter `ss -s`/`nstat -az`/`netstat -s`, raw `/proc/stat` per detik, metrik CPU per container, log seluruh request beserta timestamp, serta bukti kejadian lama. ZIP dan checksum SHA-256 seluruh berkas diperiksa. Tidak memuat password, kunci aplikasi, NIK, token tiket atau isi database.

Ketiga alat selesai normal (exit 0), dan seluruh generator/recorder selesai. Fingerprint 12 tabel bisnis dan hash konfigurasi sebelum/sesudah identik; batas formulir tetap 40, production tetap publik. Tidak ada POST peserta atau pengambilan kuota. Diagnosis hanya GET dan pembacaan metrik.

## Batas

Tangkapan layar native Terminal tidak tersedia karena akses aplikasi tersebut dibatasi alat. Paket memakai log teks asli, bukan gambar terminal buatan. Tidak ada bukti error TLS baru karena beban dihentikan oleh ambang CPU lebih dahulu. Belum menetapkan kontensi node, workload tertentu, atau jaringan sebagai penyebab tunggal. Pengumpulan bukti ini tidak berarti burst war sudah dinyatakan aman.


## Tambahan permintaan jaringan — 21.56–22.00 WIB

Traceroute UDP bawaan macOS dari laptop mencapai VPS pada hop 15 (satu probe RTT tujuan 162,657 ms). Traceroute TCP tambahan tidak tersedia karena pcap_activate gagal pada alat lokal; tidak ditafsirkan sebagai error HTTPS/VPS. Tiga GET tunggal berhasil HTTP 200 dengan waktu total sekitar 1,18–4,24 detik. Sumber IP dikonfirmasi ulang melalui SSH dan disimpan hanya pada artefak privat.

Pesan exception persis dari 45 transport error pukul 20.00 tidak disimpan oleh harness awal. Status 0/production_http_error tidak diperlakukan sebagai pesan TCP/TLS atau HTTP 502. Uji ulang 141 request juga tidak menghasilkan exception, sehingga tidak ada pesan baru untuk diklaim. Catatan metode: HTTPSConnection.connect mencakup DNS, TCP dan TLS; connect_ms belum memisahkan ketiganya. Berkas tambahan privat: tmp/hostinger-network-20261118/TAMBAHAN_JARINGAN_HOSTINGER_2026-11-18.txt. Tidak ada load test besar atau perubahan server pada tambahan ini.
