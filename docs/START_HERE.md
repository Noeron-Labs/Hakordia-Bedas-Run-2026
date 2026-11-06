# Mulai pembangunan di Codex VS Code

Folder proyek: `/Users/Rifqi/Downloads/Project/hakordia-bedas`.

Paket ini berisi keputusan perencanaan yang disetujui, instruksi pengembangan, dan urutan implementasi. Aplikasi lokal sudah tersedia; lihat catatan terbaru pada IMPLEMENTATION_PLAN untuk hasil pemeriksaan dan batas deployment.

## File acuan

- `AGENTS.md`: instruksi proyek untuk coding agent.
- `docs/PROJECT_BRIEF.md`: kebutuhan lengkap dan batas keputusan yang masih terbuka.
- `docs/IMPLEMENTATION_PLAN.md`: tahapan, acceptance criteria, dan skenario pengujian.
- Folder aset asli tetap dipertahankan di root proyek lokal dan arsip panitia, tetapi dikecualikan dari Git. Clone baru berisi turunan publik yang dipakai aplikasi; minta arsip master kepada pengelola sebelum mengubah desain.
- `CONTRIBUTING.md`, `CHANGELOG.md`, dan `SECURITY.md`: alur Git/rilis, catatan versi, serta pelaporan keamanan.

## Prompt untuk memulai

Salin teks berikut ke Codex di VS Code dengan folder proyek ini terbuka:

> Bangun website HAKORDIA BEDAS RUN 2026 di proyek ini. Baca AGENTS.md, docs/PROJECT_BRIEF.md, dan docs/IMPLEMENTATION_PLAN.md terlebih dahulu, lalu inspeksi visual key visual dan aset resmi pada root sebelum membuat desain. Gunakan monolith Laravel 13 + PHP 8.4, React/TypeScript melalui Inertia.js, Tailwind CSS, PostgreSQL, dan Redis. Tujuan deployment adalah VPS Hostinger KVM 4 melalui Docker/Coolify. Kerjakan implementasi sesuai tahap dalam rencana sampai semua fitur yang sudah disepakati berfungsi, dengan update kemajuan singkat dan pengujian aturan bisnis berisiko. Pertahankan seluruh aset dan dokumentasi yang ada. Jangan berhenti pada rencana, scaffold, atau landing page saja. Mulai dari fondasi dan beranda, lanjutkan database/admin, reservasi tiket, BIB, tiket QR/race pack, lalu photo booth. Untuk keputusan yang belum final, kerjakan bagian independen dan gunakan default reversibel yang tertulis; ajukan pertanyaan terbundel hanya bila diperlukan untuk mengaktifkan fitur terkait di production. Jangan mengarang credential, data peserta, jadwal batch, atau hasil load test. Catat kemajuan dan hasil verifikasi di docs/IMPLEMENTATION_PLAN.md agar pekerjaan dapat dilanjutkan pada sesi berikutnya.

Jika ingin satu tahap per sesi, tambahkan: **“Untuk sesi ini kerjakan Tahap 1 saja sampai aplikasi bisa dijalankan dan berandanya dapat ditinjau.”**

## Data operasional yang disiapkan kemudian

Jadwal dan kuota batch, daftar instansi/prefix, pilihan ukuran jersey, kontak panitia, informasi pengambilan race pack, penerima/batas/masa berlaku tautan Undangan, pengiriman otomatis tiket (Cek Tiket dengan NIK sudah tersedia), domain, dan akses deployment.

Tidak perlu mengulang keputusan stack atau merancang ulang fitur yang sudah disepakati. Seluruh persyaratan inti ada pada brief.
