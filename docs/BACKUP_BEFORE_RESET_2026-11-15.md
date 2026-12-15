# Backup Noshy dan HAKORDIA sebelum reset VPS

Tanggal: 15 November 2026. Pengguna meminta backup kedua aplikasi sebelum reset VPS dan deployment ulang HAKORDIA tanpa Coolify. **Reset dan deployment belum dilakukan.** Sesuai jawaban pengguna, kedua aplikasi tetap online; database Citalaksana tidak disertakan.

## Hasil

Backup terenkripsi sudah disalin ke laptop, di luar Git:

`/Users/Rifqi/Backups/Noshy-Hakordia/20261115T023524WIB/`

Folder tersebut memuat arsip, sertifikat publik, `verification.json`, dan panduan privat `RESTORE.md`. Kunci privat pemulihan disimpan terpisah di direktori lokal `Backups/RecoveryKeys`; jangan commit atau membagikan isi kunci maupun hasil dekripsi. Salinan VPS berada di `/root/application-backups/20261115T023524WIB/` dan ikut hilang bila VPS direset.

- Arsip `noshy-hakordia.tar.gz.cms`: **164.858.331 byte**.
- SHA-256: `e9b9e69445c209a314bf1312012494c6fd70678a62c4e6f4c2e5537731f5161d`.
- Enkripsi: OpenSSL CMS AES-256-GCM dengan RSA-4096/OAEP-SHA256; kunci privat dibuat dan tetap berada di laptop.
- Salinan laptop cocok ukuran/checksum; dekripsi autentikasi berhasil dan **144 artefak** cocok dengan manifest. Salinan plaintext sementara untuk verifikasi dihapus.

## Cakupan dan pemeriksaan

| Aplikasi | Data yang dicadangkan | Verifikasi |
| --- | --- | --- |
| HAKORDIA | Dump PostgreSQL 17 dan role, runtime/source/vendor/public, Git bundle serta patch lokal, unggahan privat, konfigurasi Nginx/environment/volume dan snapshot Redis | Restore pada PostgreSQL terisolasi berhasil; **26 tabel / 2.504 baris** cocok snapshot sumber; RDB valid; **14 surat terenkripsi** berhasil didekripsi dengan kunci konfigurasi tersimpan |
| Noshy | Dump PostgreSQL 15/PostGIS 3.4 dan role, source/runtime API/frontend dan lockfile, unggahan lokal, ekspor logis objek S3 beserta metadata/config bucket, metadata filer `.system`, konfigurasi environment/volume/image | Restore database terisolasi berhasil; **91 tabel / 20.735 baris** cocok snapshot sumber; **105 objek / 36.545.144 byte** diperiksa body/checksum dan inventaris bucket |

Jumlah baris mencakup seluruh tabel, termasuk sesi atau tabel ekstensi; **bukan jumlah peserta/pengguna**. Kedua database tidak memiliki foreign key yang belum tervalidasi pada salinan hasil restore. Container pengujian tidak memiliki jaringan/published port, dibatasi resource, dan dihapus setelah pemeriksaan.

Konfigurasi runtime menyimpan APP_KEY/NIK_HMAC_KEY asli untuk pemulihan; kunci tidak ditampilkan dalam laporan. Git bundle HAKORDIA memuat main `8a2fd4d`, tiga commit di depan origin/main pada waktu pencadangan. Jangan menggunakan source GitHub lama yang menimpa hotfix saat deployment berikutnya.

## Batas snapshot dan pekerjaan berikutnya

- Snapshot HAKORDIA: **15 November 2026, 02.41.14 WIB**; Noshy: **02.41.15 WIB**. Arsip disegel **02.56.37 WIB**. Dump dan hitungan tiap database memakai snapshot PostgreSQL yang sama, tetapi tidak ada pembekuan atomik lintas database/berkas/aplikasi.
- **Data baru setelah snapshot tidak tercakup.** Jika perubahan setelahnya harus dipertahankan, lakukan backup final lagi sebelum reset. Persetujuan tetap online bukan jaminan tidak ada selisih data selama pencadangan.
- Salinan fisik volume SeaweedFS saat online hanya tambahan; sumber pemulihan utama adalah ekspor logis objek. Restore penuh S3/IAM, frontend/API Noshy dan deployment HAKORDIA setelah reset belum diuji end-to-end.
- Layer image Docker, seluruh OS, internal Coolify, log historis dan aplikasi lain tidak dicadangkan. Source/lockfile serta metadata image disimpan untuk pull/rebuild. Citalaksana sengaja dikecualikan.
- Tidak menghentikan, mereset, memigrasikan atau memulihkan production. Pemeriksaan penutup menunjukkan HAKORDIA app/web/PostgreSQL/Redis dan Noshy API/S3/PostgreSQL healthy; frontend Noshy, worker dan scheduler berjalan. Ini pemeriksaan status container, bukan pengujian fungsional aplikasi.
- Panduan dekripsi dan pemulihan lengkap ada pada `RESTORE.md` privat di folder backup; pertahankan kunci asli dan unggahan privat, jangan menjalankan `key:generate`, `database:reset` atau `migrate:fresh` saat memulihkan data nyata.
