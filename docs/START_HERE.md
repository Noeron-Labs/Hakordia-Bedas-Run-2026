# Dokumentasi HAKORDIA BEDAS RUN 2026

[Kembali ke README](../README.md)

## Pilih panduan

| Jika Anda ingin… | Buka |
| --- | --- |
| Menjalankan aplikasi untuk pertama kali | [Mulai cepat](../README.md#mulai-cepat) |
| Mengembangkan kode, menjalankan Vite, atau menguji perubahan | [Pengembangan dan pengujian](DEVELOPMENT.md) |
| Mengatur acara, memproses peserta, atau menyiapkan petugas | [Operasional panitia](OPERATIONS.md) |
| Memperbarui layanan produksi atau memulihkan backup | [Deployment Docker/Coolify](DEPLOYMENT.md) |
| Meninjau atau mengirim perubahan ke GitHub | [Kontribusi](../CONTRIBUTING.md) |
| Melaporkan masalah keamanan | [Pelaporan keamanan](../SECURITY.md) |

## Referensi proyek

| Dokumen | Cakupan |
| --- | --- |
| [Spesifikasi produk](PROJECT_BRIEF.md) | Aturan pendaftaran, kuota, BIB, tiket, peran, dan keputusan panitia. |
| [Rencana dan catatan implementasi](IMPLEMENTATION_PLAN.md) | Tahapan yang selesai, hasil pemeriksaan, dan batas verifikasi. |
| [Catatan rilis](../CHANGELOG.md) | Perubahan, versi, dan dampak migrasi. |
| [Aset dan identitas visual](ASSETS_AND_VERSIONS.md) | Turunan publik, sumber aset, dan arsip master panitia. |
| [Instruksi proyek](../AGENTS.md) | Panduan pengembangan untuk agen yang bekerja di repositori. |

## Laporan operasional

Laporan berikut mencatat kondisi dan metode pengujian pada tanggal masing-masing. Gunakan [panduan deployment](DEPLOYMENT.md) untuk prosedur saat ini.

- **Pengujian beban:** [ringkasan skenario](LOAD_TEST_REPORT.md), [pengujian produksi awal](LOAD_TEST_PRODUCTION_2026-11-07.md), dan [simulasi 13 November](WAR_TICKET_READINESS_2026-11-13.md).
- **Antrean Umum:** [laporan awal](ADMISSION_LOAD_TEST_2026-11-15.md) dan pengujian [6.000 sesi](ADMISSION_6000_TEST_2026-11-15.md), [7.000 sesi](ADMISSION_7000_TEST_2026-11-16.md), serta [10.000 sesi](ADMISSION_10000_TEST_2026-11-15.md).
- **Kesiapan produksi:** [14 November](REWAR_READINESS_2026-11-14.md), [17 November](WAR_READINESS_2026-11-17.md), [uji dari luar VPS](WAR_EXTERNAL_2026-11-17.md), [18 November](WAR_READINESS_2026-11-18.md), dan [19 November](WAR_READINESS_2026-11-19.md).
- **Insiden dan pemulihan:** [insiden 14 November](INCIDENT_2026-11-14.md), [backup 15 November](BACKUP_BEFORE_RESET_2026-11-15.md), serta [bukti teknis Hostinger](HOSTINGER_EVIDENCE_2026-11-18.md).
