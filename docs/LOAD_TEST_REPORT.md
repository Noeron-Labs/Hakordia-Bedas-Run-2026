# Laporan pengujian beban dan concurrency

Tanggal pencatatan awal: 1 November 2026 (WIB).

Pembaruan 7 November 2026: uji HTTP baca production dan monitoring VPS sudah dijalankan. Hasil serta batasnya ada pada [laporan production](LOAD_TEST_PRODUCTION_2026-11-07.md). Bagian di bawah adalah riwayat pengujian lokal, bukan status terbaru akses VPS.

## Pengujian lokal yang benar-benar dijalankan

PHP 8.4.27, PostgreSQL 17 dalam Docker Desktop, Redis 7 lokal. Test memakai database `hakordia_test`, fixture sintetis, dan proses PHP terpisah. Ini pengujian invariant, bukan simulasi kapasitas VPS/HTTP ribuan pengguna.

- 12 koneksi memperebutkan satu slot terakhir: tepat satu hold aktif berhasil.
- 8 proses memakai satu NIK pada dua alokasi/sesi: tepat satu hold aktif.
- 8 konfirmasi instansi yang sama + satu retry serentak: 8 tiket, BIB 05001–05008 unik; retry mengembalikan tiket yang sama.
- Konfirmasi bersamaan dengan pembersihan expiry: hasil tunggal konsisten; counter BIB sesuai jumlah tiket dan tidak ada kehilangan/penggandaan kapasitas.
- Dua proses petugas mengonfirmasi tiket yang sama: satu pickup dan satu audit pengambilan.
- Dua enqueue booth dengan request key sama: satu entri; poster tidak berubah otomatis.
- Cache Redis khusus pengujian dihapus: hitungan tiket/hold/kuota tetap sama.

Lihat suite `tests/Feature/ConcurrencyTest.php`, `RegistrationTest.php`, `OperationsTest.php`, `HttpFlowTest.php`, dan `RealHttpTest.php`. Hasil akhir: **23 test / 220 assertion lulus** (sekitar 26 detik pada mesin lokal ini). Build TypeScript/frontend dan image app/web juga lulus; bukan metrik kapasitas HTTP/VPS. Urutan booth dengan timestamp sama diuji terpisah memakai sequence PostgreSQL.

## Belum diukur

Belum ada load test dari mesin lain ke VPS Hostinger, karena domain dan akses deployment belum diberikan. CPU/RAM VPS, koneksi DB, lock wait, throughput, p95, dan error rate production **belum diukur**. Tidak ada klaim kapasitas ribuan pengguna atau jaminan uptime.

Implementasi awal mengambil lock satu baris konfigurasi acara untuk serialisasi mutasi kapasitas. Ini memudahkan pembuktian kuota/NIK/BIB dan hanya berlangsung selama transaksi singkat. Titik antrean ini perlu diamati pada load test; bila lock wait menjadi bottleneck, ubah ke lock per alokasi/identitas/instansi dengan urutan konsisten, lalu ulangi seluruh test concurrency. Jangan mengubah penguncian berdasarkan asumsi throughput.

## Rencana uji staging/VPS

1. Deploy rilis yang sama dengan konfigurasi production pada staging terisolasi; gunakan data sintetis, domain uji dan kunci pengujian Turnstile resmi, bukan NIK peserta.
2. Jalankan pembangkitan trafik HTTP dari mesin lain. Naikkan jumlah klien bertahap, mencakup beranda, reservasi kategori, konfirmasi, dan retry yang sama. Pertahankan cookie/CSRF setiap klien dan identitas sintetis unik.
3. Ulangi skenario perebutan slot terakhir dan kapasitas BIB 998/999. Periksa jumlah tiket, hold, nomor BIB, dan tidak ada tiket setengah jadi setelah error/timeout.
4. Pantau CPU/RAM host dan container, `pg_stat_activity`, koneksi DB, deadlock/lock wait, Redis, antrean worker, latency p50/p95/p99, throughput, dan error menurut endpoint. Pisahkan penolakan kuota yang benar dari error infrastruktur.
5. Uji restart Redis saat trafik; PostgreSQL tetap menentukan kapasitas, sedangkan kegagalan rate limiter/cache harus dilaporkan sebagai kegagalan layanan tanpa sukses palsu.
6. Uji dua scanner/perangkat dan satu monitor untuk booth yang sama melalui HTTPS. Dekode QR dari PNG pada layar HP, cek nama sangat panjang, keyboard dan reduced motion, desktop 1440 px dan mobile 375 px.
7. Catat spesifikasi aktual, layanan lain di VPS, konfigurasi, jumlah klien, durasi, metrik, bottleneck, dan batas aman pembukaan batch. Jangan membuka batch sungguhan berdasarkan hasil lokal saja.
