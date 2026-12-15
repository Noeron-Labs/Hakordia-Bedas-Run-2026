# Spesifikasi HAKORDIA BEDAS RUN 2026

## Pemindaian Race Pack dan pengambilan dari daftar peserta — 15 Desember 2026

Mode langsung tetap tersedia. Dalam mode dua perangkat, laptop menampilkan kode delapan digit berlaku lima menit; HP masuk dengan akun petugas yang sama dan memakai sesi browser berbeda. HP mengirim satu hasil pindai sekaligus dan membunyikan tanda saat server menerima hasil. Laptop melihat detail tiket termasuk NIK, lalu mengonfirmasi penyerahan atau melewati pemindaian. Pemindaian saja belum mencatat pengambilan. Admin juga dapat memilih **Ambil Race Pack** pada tiket Valid yang belum diambil di Peserta & Ekspor, tanpa QR. Semua mode memakai transaksi dan audit pengambilan yang sama.

## Pengurutan alokasi dan grid distribusi jersey — 27 November 2026

Alokasi Kuota memiliki filter batch, kategori dan jalur serta pengurutan menaik/menurun berdasarkan batch, kategori, jalur, kuota atau sisa tersedia total yang ditampilkan. Perubahan langsung memakai data yang sudah dimuat, tanpa request server tambahan atau mengubah array props; tersedia hitungan hasil dan reset. Nama batch diurutkan secara alami (Batch 2 sebelum Batch 10). Form tambah/ubah tetap memakai ID baris asli.

Distribusi jersey Race Pack memakai dua kolom berdampingan untuk Umum/Undangan pada desktop/laptop, satu kolom pada layar sempit, tanpa tinggi tetap atau scrollbar internal tabel. Satu jalur yang dipilih mengisi lebar penuh; kartu progres keseluruhan berada di bawah tabel. Perubahan ini hanya frontend, tidak mengubah perhitungan, kuota, peserta atau pengambilan.

## Distribusi jersey Race Pack per jalur — 27 November 2026

Dashboard petugas Race Pack memisahkan distribusi jersey per ukuran menjadi tabel **Peserta Umum** dan **Peserta Undangan**, masing-masing dengan total jersey, kebutuhan per ukuran, sudah diserahkan dan belum diserahkan. Klasifikasi mengikuti `allocations.lane`, sehingga peserta disabilitas/pendamping pada seri BIB inclusive tetap masuk Undangan. Hanya tiket Valid dan pengambilan aktif dihitung; koreksi pengambilan mengembalikan jumlah belum diserahkan. Filter jalur, batch dan kategori tetap membatasi ringkasan serta tabel; memilih satu jalur hanya menampilkan kelompok itu. Ukuran yang tidak lagi aktif tetapi masih dipakai tiket tetap tersedia pada rekap. Ini laporan kebutuhan peserta, bukan stok gudang; tidak mengubah peserta, kuota atau pengambilan.

## Cadangan pengisian manual Batch 3 — 19 November 2026

**Status terbaru 19 November, pemeriksaan 20.09 WIB:** seluruh **25 peserta sudah dimasukkan** ke Batch 3 Umum, masing-masing dibuat sebagai pengajuan pending dengan waktu sebenarnya. Cadangan `manual_slots` kini **0** karena sudah dikonsumsi, bukan 25 slot tambahan. Pada pemeriksaan, enam telah divalidasi admin dan 19 masih pending. Total kuota tetap 250; porsi publik 225 tetap terlindungi. Daftar CMS merupakan arsip sumber, bukan daftar yang perlu dimasukkan ulang.

Jadwal Batch 3 tetap **19 November 2026 pukul 19.30 WIB**. Atas instruksi penyelenggara, total alokasi tetap **250**: **225 slot pendaftaran publik** dan **25 slot pengisian manual**. Kolom `allocations.manual_slots` menyimpan jumlah cadangan yang belum dipakai, default nol untuk alokasi lain. Kurangi cadangan dari ketersediaan pada transaksi reservasi, opsi publik, status habis dan snapshot antrean; batas formulir aktif tetap 40. Revisi tampilan 19 November: keterangan jumlah cadangan tidak ditampilkan. Admin melihat **sisa kuota total** (kuota dikurangi tiket Valid, pending dan hold aktif), termasuk cadangan yang belum diisi; pada awal Batch 3 angka ini 250. Ketersediaan publik tetap 225. Nama peserta belum muncul sebelum pengajuan resmi dimasukkan. Jangan menyembunyikan pengajuan resmi, audit, atau memalsukan waktu pencatatan.

Revisi 19 November sekitar 15.29 WIB menambahkan delapan peserta pada daftar awal 14, sehingga cadangan menjadi 22 dan jatah publik dari 236 menjadi 228. Total tetap 250, belum ada pengajuan Batch 3 yang dibuat oleh operasi ini.

Penambahan berikutnya 19 November sekitar 16.57 WIB: tiga peserta, sehingga cadangan menjadi **25** dan jatah publik **225**. Daftar 22 sebelumnya tetap utuh; belum ada pendaftaran resmi yang dibuat dari daftar privat.

Daftar pribadi disiapkan terenkripsi di luar Git, bukan dibuat menjadi pengajuan sebelum war. Pengisian manual kelak wajib memakai transaksi dan lock kapasitas yang sama: lepaskan jumlah cadangan yang dikonsumsi sekaligus buat reservasi/pengajuan nyata, dengan rollback seluruh paket jika validasi gagal. Pengajuan berstatus menunggu validasi, mengikuti pemeriksaan NIK, BIB, data pribadi, persetujuan dan surat wali; bukan langsung tiket Valid. Catatan dan waktu resmi tetap terlihat pada admin. Perubahan quota/identitas atau penghapusan alokasi oleh admin tidak boleh menghilangkan cadangan yang masih diperlukan. Keputusan ini tidak mengubah peserta, tiket, QR atau alokasi jalur lain.

## Pengisian kapasitas formulir Umum — 18 November 2026

Atas instruksi pengguna, ganti pembatasan pemanggilan satu orang per detik dengan pengisian semua tempat kosong sampai **40 izin formulir aktif**, mengikuti FIFO serta sisa kuota/BIB. Angka 40 mencakup peserta yang telah dipersilakan membuka tahap awal dan yang sudah memegang reservasi; jumlah reservasi di ringkasan bisa lebih kecil. Tidak memaksa tepat 40 bila peserta/kuota yang tersedia lebih sedikit. Sisa kapasitas kuota setelah izin/formulir aktif menjadi batas peserta menunggu; peserta di luar tetap mengikuti cooldown 45–60 detik.

Polling tetap 15–20 detik. Publisher lima detik yang sudah ada kini juga memanggil peserta, sehingga pengisian tempat kosong tidak hanya bergantung pada polling pengunjung. Snapshot PostgreSQL mencakup semua reservasi Umum aktif, termasuk milik batch yang telah ditutup, agar izin lama tetap terlindungi dan hitungan bersamaan tidak melewatkannya. Slot tanpa reservasi masih memakai izin awal 120 detik; peserta yang meninggalkan tahap awal tidak dapat dideteksi seketika.

Tambahkan metadata Redis `bound_at` sebagai key ke-14 untuk membandingkan waktu binding dengan awal snapshot. Izin terkait reservasi yang sudah berakhir hanya dilepas setelah snapshot yang lebih baru membuktikannya; snapshot lama tidak boleh mencabut reservasi baru. Binding lama tanpa timestamp diadopsi dahulu dan diperiksa pada snapshot berikutnya. Pemulihan izin untuk reservasi sah tidak menghitung dua kali placeholder migrasi lama. PostgreSQL tetap memutuskan klaim kuota secara atomik; tidak ada perubahan data peserta, kuota, jadwal, BIB, QR, kunci atau reset Redis. Field rate/key next lama dipertahankan hanya untuk kompatibilitas rollout, bukan pembatas pemanggilan baru.

## Informasi kuota admin ditampilkan kembali — 17 November 2026

Atas instruksi terbaru pengguna, tampilkan kembali tabel **Kuota per batch & kategori** pada Ringkasan, termasuk tiket terbit, pending, reservasi aktif dan sisa tersedia. Menu Alokasi Kuota kembali menampilkan jumlah tersedia pada setiap alokasi. Gunakan props/perhitungan kapasitas yang sudah ada; tidak mengubah kuota, status batch, data peserta ataupun aturan penahanan slot. Keputusan ini menggantikan penyembunyian sementara sebelumnya.

## Akses publik dibuka kembali — 17 November 2026

Instruksi terbaru pengguna mencabut pembatasan tautan khusus. Production kembali publik sejak sekitar 02.44 WIB melalui `site:access disable`; tautan khusus lama tidak lagi memberikan cookie akses. Pengaturan persisten menyimpan enabled=false. Jadwal, antrean Umum, validasi admin, kuota dan otorisasi petugas tetap berlaku; membuka akses publik tidak membuka batch lebih awal. Ketentuan pembatasan di bawah merupakan catatan historis dan tidak lagi aktif.

## Akses publik sementara lewat tautan khusus — 17 November 2026

Atas instruksi pengguna, beranda, Cek Tiket, dokumen, masuk antrean dan reservasi Umum hanya dapat diakses browser yang membuka tautan rahasia. URL biasa menampilkan halaman persiapan tanpa boot Laravel/sesi PostgreSQL. Cookie akses bertanda tangan, Secure/HttpOnly/SameSite=Lax berlaku tujuh hari; tautan tetap berlaku dan pembatasan **tidak mati otomatis**, termasuk ketika batch dibuka. Hanya instruksi pengguna berikutnya yang mengizinkan pembukaan publik.

Browser berizin tetap mengikuti jadwal, kuota, antrean Umum dan seluruh validasi asli. Petugas tetap wajib login; tautan bearer tiket/display/undangan, pengiriman formulir milik sesi yang sudah berjalan serta endpoint pendukung Undangan dipertahankan dengan pemeriksaan aplikasi aslinya. Memiliki tautan Undangan tetap diperlukan untuk pendaftaran Undangan; halaman langsung tanpa grant hanya menampilkan undangan tidak valid. Pengaturan akses tidak mengubah data peserta, jadwal, kuota, BIB, QR, Redis atau kunci. Simpan hash tautan dalam berkas privat persisten, bukan database/config cache atau Git; jangan mencatat tautan sebenarnya dalam dokumentasi publik.

## Antrean dinamis berdasarkan sisa kuota — 16 November 2026

Batas utama peserta menunggu mengikuti sisa kuota batch Umum yang sedang dibuka, bukan angka tetap 200 atau 20.000. Snapshot PostgreSQL repeatable read/read-only memuat ketersediaan setelah tiket Valid, pengajuan pending dan hold aktif, dibatasi pula sisa seri BIB. Redis mengurangi izin formulir yang belum tercermin di snapshot dan mencocokkan binding hold agar tidak dihitung dua kali. Pelepasan cepat yang belum tercermin di snapshot ditahan sementara pada ledger settling sampai snapshot yang lebih baru, untuk mencegah slot semu. Batas izin aktif tetap 40/1 masuk per detik; PostgreSQL tetap penentu reservasi/tiket, dan antrean bukan jaminan tiket.

Peserta yang tidak mendapat tempat tidak menerima nomor. Ia kembali ke landing. Revisi teks 16 November 2026: judul **Antrean Sedang Penuh**, dilanjutkan dua paragraf terpisah: “Mohon tetap berada di halaman ini dan jangan menutup atau me-refresh halaman. Saat ini antrean sedang mencapai kapasitas maksimum.” dan “Mohon bersabar, sistem akan secara otomatis memasukkan Anda ke dalam antrean apabila tersedia kapasitas.” Countdown Mencoba kembali dalam tetap tampil. Percobaan memakai sisa cooldown server acak 45–60 detik; refresh tidak mengulang atau mempercepatnya. ID acak bertanda tangan tetap HttpOnly, sementara cookie hakordia_outside hanya petunjuk tampilan yang tidak memberi hak akses. Redis memeriksa intent/cooldown sebenarnya. Pengunjung yang hanya melihat landing tidak melakukan polling/join antrean.

Endpoint ringan /antrean/pulihkan hanya melanjutkan pengunjung yang sebelumnya mencoba dan mempunyai intent Redis. Saat jeda habis, jika ada tempat, browser otomatis berpindah ke waiting room/formulir; jika penuh, tetap di landing. Tiket habis/jadwal tutup/belum buka mengakhiri percobaan. Waiting room tetap memeriksa 15–20 detik. Urutan lama yang harus berada di luar kapasitas hanya dilepas dari daftar eligible; skor aslinya dipertahankan 30 menit. Restore urutan menunggu tempat kosong, tanpa melampaui batas dinamis. Hold sah tetap dilindungi saat kuota penuh/status cache terganggu. Batas 20.000 hanya guard penyimpanan sementara, bukan jumlah antrean yang ditawarkan kepada peserta.

Tidak ada perubahan/migration/reset data peserta, kuota, batch, tiket, BIB atau QR. Publisher setiap lima detik dan TTL snapshot 15 detik tetap; polling tidak membuka PostgreSQL. Data antrean tidak diflush dan aset turunan resmi tidak diganti.

## Antrean saat kuota tidak tersedia — 16 November 2026

Pengajuan menunggu validasi ditambah tiket Valid yang memenuhi kuota menghasilkan status sold_out (Tiket sudah habis). Status held (Semua slot sedang dipesan) hanya untuk kapasitas yang masih ditahan formulir belum dikirim dan bisa tersedia kembali saat batal/kedaluwarsa. Penolakan/pembatalan tetap mengembalikan ketersediaan sesuai aturan PostgreSQL. Penomoran BIB yang habis tanpa hold aktif juga tidak dianggap sekadar ditahan sementara.

Scheduler `admission:refresh-status` setiap lima detik menerbitkan ringkasan status publik ke Redis dengan TTL 15 detik. Pool antrean tetap tidak membuka PostgreSQL atau boot Laravel pada setiap polling. Bila tidak ada alokasi Umum terbuka (held/sold_out/closed/scheduled/unavailable), jangan memberi izin baru; peserta di ruang tunggu diarahkan ke `/#pendaftaran` pada polling berikutnya. Interval 15–20 detik tetap, sehingga perubahan normal terlihat dalam sekitar 5 detik publikasi + satu interval polling, bukan broadcast seketika. Snapshot hilang/kedaluwarsa menahan akses baru dengan paused; jangan menganggap kuota tersedia.

Izin yang sudah terikat reservasi aktif tetap boleh refresh/mengirim data, termasuk saat kuota penuh atau snapshot hilang. Gerbang kapasitas tidak menghapus urutan yang tersimpan atau mengubah transaksi reservasi, kuota/BIB, validasi admin dan batas 40 aktif/1 masuk per detik. Halaman ruang tunggu yang sudah memuat JavaScript lama sebelum rollout perlu dimuat ulang sekali untuk memakai handler pengalihan baru.

## Pemulihan urutan antrean — 16 November 2026

Heartbeat 90 detik menentukan kelayakan untuk dipanggil, bukan menghapus urutan. Simpan urutan asli selama 30 menit sejak polling terakhir berhasil; refresh/reconnect pada browser/domain dengan cookie yang sama memulihkan urutan tersebut. Peserta yang heartbeat-nya kedaluwarsa dilewati agar tidak menghambat peserta aktif. Nomor posisi tetap relatif terhadap peserta yang sedang menunggu; dapat berubah ketika peserta lebih awal kembali aktif. Setelah 30 menit tanpa polling berhasil, cookie hilang, atau izin masuk sebelumnya sudah kedaluwarsa, peserta dapat mendapat urutan baru. Setelah mendapat izin, catatan urutan tunggu dikonsumsi agar tidak dapat dipakai untuk mendahului antrean lagi.

Pertahankan batas 40 aktif/1 masuk per detik, 120 detik izin awal, reservasi Umum sesuai admin, FIFO server dan pemeriksaan PostgreSQL. Maksimal 20.000 catatan urutan termasuk yang dipertahankan saat koneksi terputus; cleanup dibatasi per request. Saat rollout, ambil urutan lama yang masih tersimpan tanpa flush/reset Redis. Script mendukung request FPM versi lama selama reload graceful. Posisi historis yang sebelumnya sudah terhapus tidak dapat direkonstruksi. Tidak mengubah data peserta, tiket, BIB atau kuota.

## Ekspor golongan darah — 15 November 2026

Atas permintaan pengguna, ekspor Peserta & Ekspor tetap satu **Sheet1**, kini **30 kolom A–AD**: 29 kolom lama tetap pada posisi semula, ditambah **Golongan Darah** di akhir. Nilai dibaca dari jawaban terenkripsi tiket/pengajuan yang sudah tersimpan; jawaban Tidak tahu dipertahankan dan nilai kosong/rekaman lama tanpa isian menjadi `-`. Tidak mengubah, menghapus atau mengisi ulang data peserta dan tidak membutuhkan migration/reset. Otorisasi admin, filter, audit ekspor dan format literal sel tetap berlaku; riwayat penyakit, disabilitas, lampiran dan token tetap tidak diekspor. Definisi kolom bersama juga menampilkan golongan darah pada detail Identitas admin, tanpa menambah data pada daftar peserta atau endpoint publik. Revisi ini menggantikan ketentuan historis 29 kolom di bawah.

## Keputusan antrean sebelum pendaftaran — 15 November 2026

Jalur Umum melewati gerbang sebelum formulir: maksimal **40 pengguna aktif**, laju masuk maksimal **1 pengguna/detik**, dengan FIFO berdasarkan urutan permintaan yang tercatat di Redis. Landing, Cek Tiket, Undangan dan petugas tetap terpisah. Batas dipilih setelah pengujian VPS bersama: tahap 60 pengguna menghasilkan respons sibuk pada polling, sedangkan batas 40 dengan koneksi Redis persisten/polling 15–20 detik lulus pengujian 4.000 sesi logis. Ini bukan bukti 4.000 POST serentak atau jaminan bebas downtime.

Ruang tunggu statis menampilkan posisi, memakai cookie acak bertanda tangan dan masuk otomatis ketika mendapat izin. Status ditangani pool PHP-FPM tersendiri tanpa boot Laravel/sesi PostgreSQL. GET formulir dan POST reservasi diperiksa sebelum aplikasi, dengan pemeriksaan ulang server; header partial atau cookie prioritas palsu tidak memberi akses. Reservasi milik sesi yang sudah aktif, termasuk sebelum rollout, tetap bisa dilanjutkan hingga expiry asal. Konfirmasi/upload tidak dilempar ke antrean. Izin dilepas setelah kirim/batal atau kedaluwarsa; pelepasan terikat ID reservasi agar tab lama tidak mengganggu pengisian baru. Antrean tidak mengambil kuota, menentukan BIB atau menerbitkan tiket; transaksi PostgreSQL dan validasi admin tetap berlaku.

`admission:prepare` menyiapkan state secara idempoten sambil memperhitungkan hold Umum yang sudah ada. Kehilangan marker Redis menahan akses baru hingga disiapkan ulang, bukan membuka semua formulir. Development `artisan serve` memakai antrean nonaktif; pengujian gerbang memakai Docker/Nginx. Ruang tunggu masih berada di VPS, bukan layanan edge; trafik jaringan/DDoS, CPU steal dan gangguan komponen lain tetap berisiko. Hasil dan batas verifikasi: [laporan antrean](ADMISSION_LOAD_TEST_2026-11-15.md).

## Keputusan infrastruktur 15 November 2026

Pengguna berencana mereset VPS lalu menjalankan HAKORDIA dengan Docker manual **tanpa Coolify**. Backup Noshy dan HAKORDIA dilakukan terlebih dahulu, tetap online; Citalaksana tidak disertakan sesuai instruksi. Reset dan deployment baru belum dilakukan. Arsitektur Laravel/Inertia/PostgreSQL/Redis tetap; pertahankan data, APP_KEY/NIK_HMAC_KEY asli, unggahan privat dan mitigasi war saat pemulihan. Detail cakupan, timestamp serta batas verifikasi ada di [laporan backup](BACKUP_BEFORE_RESET_2026-11-15.md).

## Revisi operasional 14 November 2026 — Kesiapan war ulang

Pembukaan ulang ditargetkan pengguna pukul 19.00 WIB. Jalur Umum tetap ditutup sampai pengguna menyimpan jadwal baru; dua pengajuan yang dipertahankan tetap mengikat NIK/kuota, dan jalur Undangan terus berjalan. Gerbang formulir baru Nginx 8 request/detik dan ruang tunggu tidak mengubah transaksi PostgreSQL atau memberikan jaminan slot/FIFO.

Untuk jaringan bersama, konfirmasi memakai batas 600/IP/menit dan 20/sesi/menit; daftar wilayah 1.200/IP/menit dan 60/sesi/menit. Cache wilayah publik dapat dipersiapkan memakai service/cache yang ada, tanpa mengubah data peserta. Uji kesiapan dan batas kapasitas tercatat di [laporan 14 November](REWAR_READINESS_2026-11-14.md); kelulusan origin/antrean tidak berarti 4.000 POST serentak atau infrastruktur tanpa risiko sudah terbukti.

## Revisi 13 November 2026 — Loading awal dan skeleton landing

Loader awal menunggu tampilan awal siap (logo hero/navbar, poster hero dan font) tanpa menunggu seluruh gambar di halaman atau video selesai diunduh. Countdown/tautan tetap berasal dari render halaman, dan fallback 4,5 detik menjaga halaman bisa dibuka saat aset lambat/gagal. Video menyusul dengan poster sebagai fallback; gambar lain tetap lazy. Gambar landing/navbar yang belum termuat memakai skeleton gradasi hijau-krem sesuai dimensi layout, dilepas saat load/error; alt tetap menjadi fallback jika gagal. Animasi skeleton hanya aktif pada section terlihat/navbar dan statis untuk reduced motion. Pergantian kategori jersey/rute memakai siklus skeleton gambar baru. Tidak memaksa unduhan semua aset pada kunjungan awal.

Status: hasil perencanaan bersama pengguna, 1 November 2026. Dokumen ini menjadi acuan implementasi; bagian default/usulan dibedakan dari keputusan yang telah disepakati.

## 1. Tujuan dan identitas acara

Website resmi untuk informasi acara, kampanye integritas dan antikorupsi, pendaftaran tiket gratis, pengelolaan peserta, pengambilan race pack, dan poster foto personal.

- Nama: **HAKORDIA BEDAS RUN 2026**.
- Penyelenggara: Inspektorat Daerah Kabupaten Bandung.
- Tema: **SATU LANGKAH, SATU INTEGRITAS**.
- Tagline: **MOVE FOR INCLUSION • RUN FOR INTEGRITY • WALK FOR AWARENESS**.
- Pelaksanaan: Sabtu, 12 Desember 2026, pukul 05.00 WIB sampai selesai.
- Lokasi: Dome Bale Rame, Kabupaten Bandung.
- Sasaran perencanaan internal: 1.600 peserta, bukan kuota hardcoded per batch. Keputusan pengguna 3 November 2026: angka/label target peserta tidak ditampilkan di beranda maupun dashboard.
- Seluruh tiket gratis. Tidak ada harga berbayar, payment gateway, keranjang pembayaran, ataupun proses checkout pembayaran.
- Gaya: modern, sporty, informatif, inklusif; mengikuti key visual resmi di root proyek.
- Isian teks, select, textarea, dan dropdown instansi memakai perubahan warna border menjadi hijau saat fokus, tanpa ring/outline luar atau bayangan tambahan. Ketebalan border tetap tipis.

### Naskah pengantar

**Lari Untuk Integritas.** Dalam rangka memperingati Hari Antikorupsi Sedunia (HAKORDIA), Inspektorat Daerah Kabupaten Bandung menyelenggarakan kegiatan Fun Run bertajuk HAKORDIA BEDAS RUN 2026.

Acara ini tidak hanya menjadi ajang olahraga bersama, tetapi juga momentum untuk menanamkan nilai Integritas, Transparansi, dan Akuntabilitas kepada Aparatur Sipil Negara dan masyarakat.

Lebih dari sekadar lari, event ini adalah pesta rakyat dan perayaan kebersamaan dalam menyerukan semangat antikorupsi.

Konsep: “Tiga aktivitas, satu tujuan: membangun budaya antikorupsi melalui gerakan bersama yang sehat, inklusif, dan bermakna bagi masyarakat Kabupaten Bandung.”

## 2. Aktivitas dan kategori

### Aktivitas

Revisi nama 9 November 2026: kategori ID 1 bernama **Fun Run 5K**, ID 2 **Inclusive Walk 2K**, dan ID 3 tetap Integrity Parade. Semua label kategori aplikasi, pilihan pendaftaran/rute, admin, tiket, scanner, display, dashboard dan ekspor memakai nama baru. Identitas acara HAKORDIA BEDAS RUN 2026 dan aset resmi tetap. Migration 000020 menyelaraskan master kategori serta mengganti penyebutan lama di FAQ/pengumuman/informasi race pack, dengan isi lain dipertahankan. ID kategori, kuota, alokasi, data peserta, nomor BIB dan token tidak diubah; kategori BIB tetap 5/2 dan Parade tetap 2.

1. **Fun Run 5K — Run for Integrity.** Fun run masyarakat umum dan ASN sebagai kampanye integritas melalui gaya hidup sehat.
2. **Inclusive Walk 2K — Move for Inclusion.** Lari dan jalan inklusif bagi penyandang disabilitas beserta pendamping, dengan perhatian pada aksesibilitas rute.
3. **INTEGRITY PARADE — Walk for Awareness.** Berjalan bersama, membawa spanduk, maskot, dan pesan antikorupsi.

Untuk 2K dan 5K, brief mencantumkan jersey, medali finisher, dan BIB; penghargaan juara pria/wanita serta best costume. Jangan menjanjikan hadiah, nominal, fasilitas parade, atau detail tambahan yang belum diberikan panitia.

### Jenis peserta dan aktivitas yang diizinkan

Keputusan pengguna terbaru, 3 November 2026: hanya ada dua jenis peserta tetap, **Umum** dan **Undangan**. Umum hanya dapat mendaftar **Fun Run 5K**, dengan instansi otomatis **Umum/Perorangan**. Undangan tetap dapat memilih **Fun Run 5K, Inclusive Walk 2K, dan Integrity Parade**, mengikuti jadwal dan kuota batch. General Participant, ASN, Inclusive Participant, dan Companion Participant tidak lagi menjadi jenis peserta tersendiri.

- Umum: akses pendaftaran publik.
- Undangan: akses melalui tautan acak per instansi/kelompok, diverifikasi server dan dibatasi batch, instansi opsional, jumlah peserta, serta masa berlaku yang otomatis mengikuti penutupan batch. Mekanisme ini sudah disetujui pengguna.
- Jenis peserta dapat diaktifkan/nonaktifkan admin; nama, kode, serta kategori yang diizinkan per jenis tetap. Admin tidak menambah atau menghapus jenis peserta.
- Alokasi diatur per batch × jenis peserta × kategori. Jalur ditentukan server dari jenis peserta, sehingga tidak dipilih lagi sebagai isian terpisah.
- Keputusan terbaru 5 November 2026: instansi Umum selalu teks tetap Umum/Perorangan, tanpa master/pilihan instansi. Instansi Undangan dipilih dari master aktif melalui select yang dapat dicari, atau dikunci dari tujuan tautan panitia. Prefix dan urutan BIB ditentukan jalur Umum/Undangan, bukan instansi. Pendamping tetap mendaftar dengan NIK dan tiket sendiri.
- Alokasi Umum 2K/Parade lama dipertahankan sebagai riwayat dan tidak menerima reservasi baru; kuotanya masih dapat disesuaikan tanpa mengubah identitas alokasi. Hold lama tetap dapat dilanjutkan sampai expiry semula, memakai kategori/instansi asal. Tiket, BIB, dan QR lama tidak diubah.
- Saat migrasi, alokasi lama dipetakan berdasarkan jalur publik/internalnya. Alokasi yang bertumpuk digabung dengan menjumlahkan kuota dan memindahkan referensi reservasi/tiket; BIB, QR, tiket, data pribadi, dan expiry dipertahankan.

## 3. Halaman dan pengalaman publik

### Persuratan

Keputusan 6 November 2026: halaman terpisah `/persuratan` diakses melalui navigasi desktop, menu mobile dan footer. Tampilkan surat kuasa pengambilan race pack, surat persetujuan orang tua, dan surat pemberitahuan perlindungan data pribadi dari PDF resmi di Asset. Setiap surat memiliki tautan Lihat Surat (tab baru) dan Unduh PDF. Salin tanpa mengubah isi/master ke `public/documents/`; hanya dokumen kosong/informasi panitia yang publik, bukan unggahan peserta. Formulir anak memakai surat persetujuan resmi yang sama. Tidak menambah persetujuan atau isian pendaftaran baru.

### Beranda

Revisi 10 November 2026. Kontak resmi pada Informasi Acara berupa daftar accordion seperti FAQ. Admin dapat menambah, mengubah dan menghapus kontak, maksimal 30, lalu menerapkannya bersama Simpan Informasi. Setiap kontak meminta Nama Panitia dan No WhatsApp Panitia. Accordion baru langsung dibuka dan difokuskan; kesalahan isian membuka item terkait. Daftar disimpan sebagai contacts JSON melalui migration 000023. Selama daftar belum disimpan, contact/contact_whatsapp lama tetap ditampilkan sebagai satu kontak awal, termasuk teks historis tanpa nomor. Daftar kosong yang sengaja disimpan tetap kosong. Migration 000022 dan kolom lama dipertahankan untuk kompatibilitas data yang sudah tersedia. Nomor 08… dinormalisasi ke 62…, format internasional +62… dan pemisah umum diterima, lalu divalidasi 9–15 digit. Landing menampilkan seluruh nama beserta tombol chat WhatsApp masing-masing, dengan baris yang membungkus pada layar sempit. Tautan memakai format resmi [click to chat WhatsApp](https://faq.whatsapp.com/5913398998672934) tanpa integrasi pengiriman pesan atau verifikasi akun.

Revisi 8 November 2026: penanda jalur peserta pada kegiatan 5K, 2K dan Integrity Parade memakai teks Jalur peserta dengan nama jalur kapital miring, aksen lintasan hijau/kuning di sisi kiri, tanpa kapsul/bingkai atau perilaku tombol. Parade tetap rata tengah; ukuran teks mengikuti viewport dan dapat membungkus pada layar sempit. Isi jalur tidak berubah.

Revisi 8 November 2026: Participant Benefits memuat Official Jersey, Finisher Medal, Drawstring Bag dan Nomor BIB. Kartu BIB menampilkan contoh desain resmi 5K/2K dari master BIB 5K NEW.png/BIB 2K NEW.png pilihan pengguna, tanpa mengubah nomor peserta atau template photobooth. Galeri empat kolom desktop, dua kolom hingga 1100 px dan satu kolom hingga 700 px; judul/garis/ikon tetap sejajar per baris. Label navbar desktop/mobile adalah Unduh Dokumen, tetap menuju /persuratan.

Revisi 4 November 2026: beranda mengutamakan gambar aset resmi, kegiatan, dan manfaat peserta. Naskah pengantar/slogan panjang tidak perlu ditampilkan berulang. Koreksi terbaru pengguna: halaman mengalir dengan smooth scrolling, tanpa format slide, snap, atau navigasi titik. Animasi saat scroll diperbanyak, tetap mengikuti identitas acara.

- Revisi 7 November 2026: navbar khusus landing menjadi sticky pada desktop/mobile. Logo resmi HAKORDIA tetap, tanpa penanda tanggal, dengan aksen lintasan hijau/kuning, teks menu desktop/dropdown 16 px, CTA mengikuti status server, serta tautan Timeline/Kegiatan/Race Kit/Panduan/FAQ/Unduh Dokumen/Cek Tiket. Setelah melewati 48 px, panel bertransisi 240 ms ke bentuk membulat, border dan bayangan ringan, dengan area luar panel transparan agar konten tetap terlihat; ruang header tetap 92/76 px, tanpa mengubah tinggi saat scroll. Trigger memakai IntersectionObserver, tanpa loop scroll atau blur tambahan. Reduced motion menghilangkan transisi. Menu mobile memiliki target 44 px, menutup setelah pilihan/klik luar/Escape (fokus kembali), dan dapat digulir pada layar pendek. Anchor menyisakan ruang di bawah header. Halaman publik lain dan menu admin memakai header yang sudah ada.
- Urutan: hero berlatar video kegiatan dengan logo/countdown pendaftaran → Mengenal HAKORDIA → timeline kegiatan → Fun Run 5K → Inclusive Walk 2K → INTEGRITY PARADE → galeri race kit → panduan pendaftaran/race pack → FAQ/kontak → Powered by → footer. Setiap kegiatan memiliki visual besar dan deskripsi singkat.
- Revisi 6 November 2026: section Rute Kegiatan (`/#rute`) memakai gambar resmi, menggantikan iframe On The Go Map. Pilihan 5K memakai rute-layout-5k; pilihan gabungan INCLUSIVE WALK 2K & Integrity Parade memakai rute-layout-2k. Pratinjau WebP 800/1280/1920/2560 px dipilih browser melalui srcset/sizes dan hanya pilihan aktif dirender lazy/async. Pertahankan file asli `/assets/rute-layout-5k.webp` dan `/assets/rute-layout-2k.webp` untuk pembesaran. Gambar mengikuti lebar konten dan rasio asli tanpa crop; mobile memakai padding ringkas dan pilihan bertumpuk. Gambar serta tombol Perbesar peta membuka file resolusi penuh di tab baru agar detail dapat diperbesar lewat browser/gestur HP. Tautan dari kegiatan memilih rute terkait, label/alt dan keyboard tersedia, gambar lazy. URL sumber On The Go Map lama dipertahankan dalam metadata; landing tidak memuat embed eksternal.
- Section Powered by setelah Tanya Jawab memakai logo HAKORDIA di atas tengah. Baris bawah tetap satu baris pada desktop/mobile, dengan urutan dari kiri: Pemerintah Kabupaten Bandung, KPK, Inspektorat, lalu BEDAS. Latarnya krem seperti section Tanya Jawab. Gunakan turunan transparan dari aset resmi pilihan pengguna, tanpa mengubah warna/proporsi logo.
- Setelah hero terdapat section singkat Mengenal HAKORDIA, menggunakan logo `Logo/Logo_Hakordia_2026-04 1.png`. Dua paragraf menjelaskan kepanjangan HAKORDIA, nilai integritas/antikorupsi, serta ajakan kegiatan sehat dan inklusif melalui HAKORDIA BEDAS RUN 2026. Logo/teks berdampingan pada desktop dan bertumpuk pada mobile; tidak menambahkan slogan berulang.
- Revisi 5 November 2026: kategori 5K dan 2K tampil besar, pekat dan miring sebagai bagian heading kegiatan, berdampingan dengan nama kegiatan serta garis pemisah. Angka berada pada alur konten, bukan watermark di belakang maskot; tidak mengikuti parallax angka lama. Maskot memperoleh bidang visual terpisah dengan ornamen lintasan. Desktop berselang-seling (teks 5K kiri, teks 2K kanan); mobile satu kolom. Manfaat, akses jalur dan tautan rute dipertahankan.
- Hero memakai logo/key visual resmi dan penanda tiket gratis. Jersey 5K/2K dapat dilihat bergantian; galeri juga menampilkan desain medali dan goodie bag resmi, menggantikan pratinjau BIB sesuai revisi pengguna. Manfaat jersey, medali finisher, dan BIB ditampilkan untuk 5K/2K, tanpa menambahkan klaim fasilitas Parade.
- Revisi race kit 5 November 2026: judul Jersey Resmi, Medali Finisher dan Goodie Bag berada di atas gambar, besar, rata tengah, kapital miring; satu baris bila ruang cukup dan membungkus alami bila sempit dengan aksen hijau/kuning. Gunakan master pilihan pengguna Mendali & Race Kit/MENDALI/MENDALI FULL.png, menampilkan tali serta medali utuh tanpa mengubah desain asli. Turunan WebP proporsional untuk frontend; tiga produk berdampingan desktop dan satu kolom mobile. Pilihan jersey 5K/2K tetap ada.
- Keputusan terbaru: hero dan countdown digabung. Mengikuti referensi screenshot PLN Electric Run dari pengguna, logo dipusatkan dan countdown menjadi empat kotak besar Hari/Jam/Menit/Detik di bawahnya, bukan kartu kecil di kolom samping. Revisi 5 November 2026: latar hero memakai video dokumentasi kegiatan dari Google Drive pilihan pengguna (15EY9mdRitgZePBWG94HQwgxLXbnxAJ86), dioptimalkan dan disajikan lokal; overlay hijau gelap menjaga kontras logo, tagline dan countdown. Maskot/awan/skyline pada hero digantikan video, dengan pita resmi tetap di tepi bawah. Video otomatis tanpa suara dan berulang, tanpa tombol Jeda/Putar sesuai konfirmasi pengguna terbaru saat revisi peserta/ekspor. Poster menjadi fallback saat belum dimuat/gagal/autoplay ditolak; preferensi reduced motion tidak memuat video otomatis. Video mulai setelah halaman selesai dimuat dan browser mendapat waktu idle, hanya bila hero terlihat dan tab aktif. Pemutaran dijeda saat hero keluar viewport atau tab tersembunyi; kembali ke hero memakai sumber/buffer yang sama. Parallax hanya menghitung section bergerak yang terlihat, maksimal satu frame per scroll pada perangkat ber-pointer presisi; section rute statis tidak mengikuti loop ini. Revisi 7 November 2026: perangkat dengan hover:none/pointer:coarse tidak menjalankan parallax per-scroll; reveal tetap ada dan animasi masuk section hanya sekali, tanpa diputar balik saat section ditinggalkan. Perubahan kemampuan pointer saat halaman terbuka ditangani dan frame tertunda dibatalkan. File asli dipertahankan di Asset/Video dan hanya turunan web masuk public/assets; tombol daftar muncul sesuai status server. Hero beserta navbar menargetkan satu viewport kecil stabil (`svh`, fallback `vh`) agar tinggi tidak mengikuti buka/tutup bilah browser ketika scroll, dengan konten boleh memanjang pada zoom besar/layar pendek. Tanggal, waktu, lokasi acara, dan informasi race pack dipindahkan ke section Timeline Kegiatan setelah hero; navbar memiliki tautan Timeline.
- CTA berbahasa Indonesia: Lihat kegiatan, Daftar 5K/Daftar Gratis ketika tersedia, serta Panduan Undangan. Navigasi utama memuat Kegiatan, Race Kit, Panduan, FAQ, dan akses status pendaftaran.
- Scroll tetap native dan bebas berhenti di antara bagian; anchor bergerak smooth. Tidak ada navigasi titik atau tombol berikutnya. Bagian kegiatan mengikuti tinggi isi, sedangkan hero gabungan mempertahankan ukuran viewport. Judul, benefit, galeri, langkah panduan, dan FAQ masuk bertahap satu kali; pada desktop ornamen, maskot, medali, serta goodie bag tetap bergerak saat scroll. Layar sentuh memakai reveal tanpa perhitungan parallax berulang. Reduced motion menonaktifkan gerakan, dan konten tetap terbaca tanpa dukungan observer.
- State nyata: belum ada jadwal, terjadwal, dibuka, semua slot sedang dipesan, kuota habis, ditutup, serta kapasitas BIB per jalur. Countdown publik hanya memakai alokasi Umum 5K; ketersediaan dibatasi pula oleh nomor BIB Umum yang belum terbit atau ditahan. Undangan memakai seri tersendiri.
- Countdown mengikuti waktu server dan ditampilkan dalam WIB. Tanggal acara bukan otomatis tanggal pembukaan pendaftaran.
- Revisi 5 November 2026: timeline memuat empat item: pendaftaran, race pack Umum, race pack Undangan, dan hari acara. Informasi jadwal/lokasi kedua jalur disimpan terpisah melalui Informasi Acara. Kolom race_pack_info lama tetap milik Umum; kolom nullable race_pack_invitation_info untuk Undangan tidak otomatis menyalin jadwal Umum. Jika kosong, tampilkan pengumuman menyusul. Tiket langsung dan Cek Tiket memilih informasi sesuai lane alokasi tiket; pendamping mengikuti jalur utama. Empat kolom pada desktop dan alur vertikal pada lebar hingga 980 px.
- Countdown kini berada di dalam hero (menggantikan keputusan section terpisah sebelumnya), tetap memakai angka besar dan tampilan sporty modern. Timeline menampilkan pendaftaran sesuai jadwal batch, pengambilan race pack dari pengaturan admin, serta pelaksanaan acara yang sudah tercantum di brief. Jangan mengarang tanggal race pack/rundown tambahan. Sebelum pembukaan tombol daftar disembunyikan; setelah waktunya tiba server memverifikasi status sebelum tombol muncul otomatis. Jadwal berasal dari batch publik terdekat, tanpa tanggal countdown terpisah. Akses langsung formulir sebelum pembukaan menampilkan countdown; reservasi aktif tetap dapat dilanjutkan sesuai expiry.
- Jangan mengarang tanggal pembukaan, sisa tiket, jumlah peserta, rute, sponsor, WhatsApp panitia, atau jadwal race pack.
- Peta dapat menggunakan tautan pencarian lokasi yang jelas; jangan mengklaim koordinat/rute resmi tanpa data panitia.
- Semua FAQ publik bersumber dari database dan dikelola admin melalui menu FAQ tersendiri: tambah, ubah pertanyaan/jawaban, dan hapus, termasuk lima FAQ bawaan. Daftar boleh dikosongkan tanpa fallback bawaan. Perubahan diterapkan melalui Simpan FAQ dan terpisah dari penyimpanan Informasi Acara; FAQ tambahan lama dipertahankan saat pemindahan konten bawaan.

### Pendaftaran

Alur Umum: pilih batch 5K dengan kategori dan instansi tetap → pemeriksaan awal → reservasi slot → isi data → ringkasan seluruh jawaban → persetujuan → kirim pendaftaran → validasi admin → cek hasil/tiket dengan NIK. Undangan masuk melalui tautan khusus → memilih kategori dan mengisi NIK/WhatsApp → melengkapi data tanpa batas durasi → ringkasan/persetujuan → Kirim Pendaftaran. Tidak mengambil kuota sebelum dikirim; jadwal batch dan masa berlaku tautan tetap diperiksa saat kirim.

Formulir **Umum dan Undangan menggunakan field inti yang sama**:

- Nama lengkap tanpa gelar kehormatan, keagamaan, akademik, atau profesi. Tampilkan contoh dan petunjuk dekat isian, deteksi pola gelar umum di browser/server, dan saran koreksi yang hanya diterapkan setelah peserta menekan Gunakan nama ini. Awalan H. yang ambigu perlu dikoreksi atau dikonfirmasi sebagai inisial nama asli; konfirmasi dihapus jika nama berubah. Gelar yang jelas tetap ditolak meskipun konfirmasi inisial dicentang. Ringkasan menegaskan nama untuk tiket/poster. Aturan tidak memaksakan dua kata, membatasi nama ke huruf ASCII, atau mengubah peserta lama secara otomatis; deteksi pola bukan verifikasi identitas dan tidak menjamin semua gelar terdeteksi.
- Instansi Umum tetap Umum/Perorangan tanpa pilihan. Undangan memakai select pencarian server bertahap 20 hasil, dengan nama master maksimal 150 karakter. Server memvalidasi ID master aktif dan mengambil nama dari database, bukan teks browser. Jika panitia menetapkan instansi tujuan, isian terkunci. ID dan snapshot nama disimpan pada reservasi/tiket; perubahan nama/nonaktif tidak menulis ulang riwayat atau membatalkan hold yang sudah dibuat. Target teks Undangan lama tetap berlaku sampai direvisi; tidak dipetakan otomatis. Instansi tidak menentukan BIB.
- NIK, tepat 16 digit, disimpan sebagai teks agar nol awal tidak hilang.
- Nomor HP/WhatsApp aktif.
- Tanggal lahir.
- Nomor kontak darurat.
- Detail alamat (jalan, nomor rumah, RT/RW), beserta provinsi, kota/kabupaten, kecamatan, dan kelurahan/desa yang wajib dipilih berurutan. Setiap pilihan wilayah berbentuk select yang bisa dicari dan bersumber dari EMSIFA API v2 melalui Laravel; perubahan induk mengosongkan pilihan turunannya. Server memeriksa kode/hierarki dan menyimpan snapshot nama dari EMSIFA, bukan nama kiriman browser. Jika pemuatan gagal, tampilkan pesan dan tombol Coba lagi.
- Jenis kelamin wajib dengan radio Laki-laki/Perempuan, tanpa pilihan otomatis.
- Kategori/aktivitas lari yang tersedia.
- Ukuran kaos, dengan panduan langsung tampil di dekat pilihan ukuran pada formulir Umum maupun Undangan, tanpa disclosure atau tombol pembuka. Gunakan versi terbaru `Asset/size chart.jpeg` (lengan pendek, S–5XL), sediakan gambar ukuran penuh, keterangan cm/toleransi ±2 cm, serta tabel alternatif untuk pembaca layar. Panduan tidak menambah pilihan ukuran; daftar yang tersedia tetap dikelola admin.
- Golongan darah; sediakan “Tidak tahu”.
- Riwayat penyakit; opsional, dengan petunjuk bahwa peserta dapat mengisi kondisi relevan.

Ukuran kaos, batch, kuota, serta dua prefix BIB dikelola admin. Kategori mengikuti izin jenis peserta. Data instansi/counter lama tetap disimpan untuk riwayat; master aktif kini menjadi syarat pilihan instansi Undangan baru, tanpa prefix per instansi.

Batch, NIK, dan WhatsApp dikumpulkan pada tahap awal; kategori dan instansi Umum ditentukan server. Blok tambahan Kategori/Instansi otomatis di bawah daftar batch tidak ditampilkan pada formulir Umum. Saat Reservasi Slot Gratis ditekan, NIK dengan tiket terbit atau reservasi aktif milik sesi lain ditolak oleh server dengan pesan dekat isian NIK; pesan juga tampil dalam modal HAKORDIA (logo, hijau/krem/kuning), fokus kembali ke NIK setelah modal ditutup, dan kesalahan isian dibersihkan saat NIK diedit. Modal mendukung tombol Perbaiki data, Tutup, dan Escape tanpa menghapus isian. Kegagalan validasi reservasi selalu kembali ke formulir jalurnya meskipun tanpa Referer; jangan mengandalkan halaman sebelumnya untuk redirect. Reservasi aktif milik sesi yang sama tetap dapat dilanjutkan. Tahap reservasi tidak membuka tiket orang lain; halaman Cek Tiket terpisah mengikuti keputusan akses NIK di bawah. Undangan juga memilih kategori/instansi sesuai aksesnya. Semua batas divalidasi di server dan tidak menambah waktu atau membuat slot tambahan.

Keputusan terbaru 4 November 2026: jenis kelamin dan empat tingkat wilayah wajib untuk pendaftaran Umum/Undangan; email dan jabatan tetap tidak wajib. Sejak revisi 5 November 2026, seluruh data pribadi draf Undangan baru diisi peserta; admin tidak mengisi NIK, WhatsApp, wilayah, gender, atau data kesehatan. Peserta melengkapi empat tingkat wilayah sebelum mengirim pengajuan. Belum menambah aturan penghargaan atau pengelompokan otomatis berdasarkan jenis kelamin.

Wilayah, detail alamat, dan jenis kelamin disimpan dalam private_data pengajuan/tiket yang terenkripsi; draft_data pribadi yang sudah ada pada draf lama dipertahankan. Untuk draf baru, draft_data hanya berisi metadata nama/konfirmasi inisial dan instansi; tiket publik/ekspor umum tidak menampilkan data ini. Peserta/tiket lama tidak diubah. Pengambilan EMSIFA memakai timeout dan cache 24 jam melalui cache aplikasi (Redis pada deployment); hanya kode wilayah publik yang dikirim, tanpa NIK/kontak/alamat peserta. Pemeriksaan sumber berlangsung sebelum transaksi penerbitan tiket. Retry tiket yang sudah terbit tidak bergantung pada EMSIFA.

Ringkasan menampilkan semua jawaban kepada peserta yang bersangkutan, termasuk empat tingkat wilayah dan jenis kelamin. Tombol kembali mempertahankan isian selama sesi masih berlaku. Kesalahan validasi tidak menghapus formulir.

### Validasi admin dan Cek Tiket — disetujui 4 November 2026

Berlaku pada Umum maupun Undangan, termasuk data awal draf admin. Sesudah ringkasan dan persetujuan, tombol **Kirim Pendaftaran** menyimpan pengajuan terenkripsi dan menampilkan bukti kirim milik sesi tersebut. Tiket dan QR belum dibuat. Countdown pengisian Umum ditempatkan pada panel hijau dengan angka besar dan aksen kuning, di atas formulir; panel sticky di atas layar selama pengisian maupun ringkasan, mengikuti expiry dan jam server. Status berakhir tetap terlihat, tanpa pengumuman pembaca layar setiap detik. Undangan tidak memiliki timer pengisian. Batas waktu pengisian hanya berlaku pada Umum, mengikuti pengaturan admin (default baru 3 menit sejak 9 November 2026); Undangan mengisi tanpa batas durasi dan kapasitas baru diambil saat pengajuan berhasil disimpan; sesudah kirim, kuota serta klaim BIB ditahan sampai admin memutuskan tanpa kedaluwarsa otomatis.

- Menu admin **Validasi Pendaftaran** berdiri sendiri. Daftar dapat dicari nama/difilter jalur, alokasi dan hasil; rincian privat hanya diambil setelah admin aktif membuka detail, dan aksesnya diaudit.
- Hasil final hanya **Valid** atau **Ditolak**. Sebelum keputusan, pesan netral **Menunggu validasi admin**, tanpa alur perbaikan data peserta.
- **Valid & Terbitkan Tiket** membuat tepat satu tiket, BIB dan token QR per peserta dalam transaksi yang sama dengan perubahan status; paket pendamping diproses bersama. Boleh diproses sesudah jadwal batch/tautan Undangan berakhir. Persetujuan peserta tetap memakai timestamp/versi saat pengajuan dikirim.
- **Ditolak** wajib alasan. Lepaskan kuota dan BIB otomatis yang belum pernah terbit; pesanan nomor khusus Undangan tetap ditahan untuk keputusan admin. NIK yang telah mengirim pengajuan tidak dapat mengajukan ulang; keputusan final tidak dapat dibalik melalui UI. Tiket lama tidak diubah.
- Halaman terpisah **/cek-tiket** hanya meminta NIK 16 digit, dengan Turnstile dan pembatasan per IP, sesi dan HMAC NIK. POST membuka akses hasil selama 15 menit di sesi; NIK tidak ditempatkan pada URL, log, atau old input. Tidak ada kode akses tambahan.
- Jika valid, tampilkan tiket lengkap dan QR/unduhan yang sama untuk race pack/booth. Jika ditolak, tampilkan alasan tanpa tiket; jika menunggu, tanpa BIB/QR atau jawaban privat. Tiket lama tanpa record pengajuan tetap bisa dicari. Jadwal race pack mengikuti pengaturan panitia.
- Pengguna menerima batas keamanan: orang lain yang mengetahui NIK dapat membuka tiket/QR. Turnstile dan rate limit mengurangi percobaan, tidak membuktikan kepemilikan NIK. Jawaban privat (NIK, kontak, alamat, kesehatan) tetap tidak tampil pada hasil publik.

### Akses pendaftaran Undangan — disetujui pengguna

- Admin membuat Undangan dengan nama, satu batch, instansi tujuan opsional, batas peserta, masa berlaku WIB, dan status aktif. Panitia membagikan tautan manual; tidak ada integrasi WhatsApp/email otomatis.
- Token acak dicocokkan menggunakan hash dan disimpan pula secara terenkripsi agar admin aktif dapat memakai tombol Salin Tautan sesudah refresh/login ulang. Token/hash disembunyikan dari serialisasi model; daftar admin hanya menerima penanda dapat disalin, sedangkan endpoint khusus admin mengambil tautan saat diminta dengan respons no-store. Undangan lama yang hanya menyimpan hash perlu Ganti Tautan sekali secara eksplisit untuk salin ulang, tanpa rotasi otomatis. Saat dibuka peserta, akses dipindahkan ke sesi dan peserta diarahkan ke `/daftar-undangan` tanpa token di URL formulir. Tautan dapat diteruskan oleh pemegangnya; ini bukan verifikasi identitas penerima.
- Ketiga kategori tersedia sesuai alokasi Undangan. Instansi dikunci bila tujuan ditetapkan; jika tidak, peserta memilih instansi master aktif melalui select pencarian. Formulir, persetujuan, tiket, BIB, QR, race pack, dan booth memakai mekanisme bersama dengan Umum.
- Penggunaan dihitung dari tiket terbit + pengajuan menunggu validasi + reservasi aktif. Reservasi baru harus memenuhi batas Undangan, kuota kategori, jadwal batch, serta kapasitas BIB sekaligus. Batas Undangan tidak menambah kuota atau menjamin kursi. Satu NIK tetap satu tiket lintas jalur.
- Countdown Undangan memakai batch yang diizinkan tautan, terpisah dari countdown beranda Umum. Sebelum buka/tanpa akses sah tidak tersedia formulir reservasi baru.
- Kedaluwarsa, nonaktif, atau ganti tautan menghentikan reservasi baru. Reservasi aktif mempertahankan expiry dan dapat diselesaikan; tiket terbit tetap berlaku. Pembatalan/expiry hold melepaskan kapasitas tepat sekali.
- Batas tidak dapat diturunkan di bawah tiket terbit + pengajuan menunggu + hold aktif. Batch dan instansi dikunci setelah Undangan pernah dipakai, termasuk hold yang dibatalkan. Perubahan dan pergantian tautan diaudit tanpa token rahasia.

### Pernyataan peserta

Tampilkan seluruh poin berikut sebelum pengiriman:

1. Data yang saya isi dalam formulir ini adalah benar.
2. Saya dalam kondisi sehat dan sanggup mengikuti kegiatan HAKORDIA BEDAS RUN 2026.
3. Saya bersedia mengikuti seluruh ketentuan dan tata tertib yang ditetapkan panitia.
4. Saya bertanggung jawab penuh atas kesehatan dan keselamatan diri saya sendiri selama perjalanan menuju lokasi dan setelah keikutsertaan dalam kegiatan ini.
5. Saya akan segera mengundurkan diri dari perlombaan jika kondisi fisik saya memburuk atau jika saya merasa tidak mampu melanjutkan.
6. Saya menyetujui dan bertanggung jawab atas semua biaya perawatan medis yang mungkin saya terima sebelum, selama atau setelah perlombaan termasuk evakuasi darurat, dan saya melepaskan pihak penyelenggara dari tanggung jawab finansial atas perawatan medis tersebut.
7. Dengan demikian, saya menyatakan bahwa segala akibat yang terjadi terhadap diri saya selama kegiatan berlangsung sepenuhnya menjadi tanggung jawab saya pribadi, dan tidak menjadi tanggung jawab panitia penyelenggara, sponsor, maupun pihak lain yang terlibat dalam kegiatan ini.

Checkbox wajib, tidak dicentang otomatis: **“Demikian pernyataan ini saya buat dengan sebenar-benarnya untuk digunakan sebagaimana mestinya.”**

Simpan waktu persetujuan dan versi naskah yang diterima. Jangan membuat klaim hukum mengenai keberlakuan pernyataan. Sediakan pemberitahuan penggunaan data dengan isi sesuai implementasi nyata; jangan mengarang masa retensi atau kebijakan panitia.

## 4. Batch, jadwal, dan kuota

Revisi 9 November 2026: undangan kelompok dan draf pribadi tidak memiliki isian tanggal kedaluwarsa tersendiri. Server menetapkan expires_at dari closes_at batch; perubahan jadwal batch menyinkronkan seluruh tautan dalam transaksi kapasitas yang sama, termasuk tautan lama dan draf dengan kategori/NIK terikat. Form admin menampilkan Berlaku hingga (WIB) secara informatif dari batch terpilih. Payload expires_at klien lama diabaikan. Admin tetap dapat menonaktifkan tautan lebih awal. Batch ditutup/draf/telah berakhir tidak menerima pengiriman baru; pengajuan menunggu tetap dapat divalidasi dan tiket terbit tetap berlaku. Form Undangan tetap tanpa timer pengisian tersendiri.

Migration 000019 menyamakan tanggal tautan yang sudah ada dengan jadwal batch, tanpa mengganti token, BIB, reservasi, pengajuan, tiket, status aktif atau jawaban privat. Kebijakan tanggal kustom lama tidak dipulihkan oleh rollback migration; pemulihan tanggal lama memakai backup.

Admin menentukan jalur Umum atau Undangan pada setiap batch baru, beserta nama, waktu buka/tutup WIB, kategori, dan kuota alokasi. Batch & Jadwal memiliki dua tab. Alokasi harus sesuai jalur; tautan Undangan tidak dapat menggunakan batch Umum. Jalur dikunci setelah ada alokasi/Undangan. Jadwal dapat berbeda, termasuk Undangan dibuka lebih awal. Batch lama campuran/tanpa alokasi tetap kompatibel dengan jalur kosong dan ditandai sebagai batch lama; tidak dipecah atau dipindahkan otomatis.

State administratif: draf, terjadwal, dibuka, ditutup. Kuota habis dan sedang ditahan dihitung dari keadaan data, bukan angka dekoratif.

- Dashboard menampilkan total alokasi, tiket terbit, pengajuan menunggu validasi, reservasi aktif, slot tersedia, dan race pack diambil; target peserta tidak ditampilkan.
- Setiap reservasi terkait satu alokasi batch/kategori yang jelas.
- Kuota tidak boleh lebih kecil daripada tiket terbit + pengajuan menunggu validasi + reservasi yang masih aktif.
- Slot ditahan sementara, tiket terbit, dan sisa tersedia ditampilkan terpisah.
- Pembatalan reservasi atau kedaluwarsa mengembalikan kapasitas tepat satu kali.
- Keputusan 8 November 2026, diperluas ke Umum pada 9 November 2026: pembatalan peserta Umum/Undangan yang sudah Valid mengembalikan kuota sesuai jumlah peserta yang berhasil dibatalkan. Bila race pack sudah diambil, pendaftaran tidak boleh dibatalkan dan kuota tidak berubah. QR tiket yang dibatalkan tidak berlaku; riwayat serta BIB terbit tetap disimpan dan BIB tidak digunakan ulang. Pembatalan hanya melalui admin aktif di Detail Peserta (Peserta & Ekspor), wajib alasan 5–1.000 karakter dan konfirmasi. Paket utama/pendamping dibatalkan bersama dari salah satu anggota; riwayat pengambilan pada salah satu anggota, termasuk yang pernah dikoreksi, tetap memblokir seluruh paket. Lock tiket disamakan dengan serah terima race pack, di bawah lock kapasitas, agar retry tidak menambah kuota lagi. Status tiket menjadi cancelled; status Valid pada pengajuan tetap menjadi riwayat persetujuan. Reservasi tetap converted untuk melindungi BIB terbit dari cleanup. Batas tautan kelompok dihitung ulang, tetapi tautan pribadi yang telah dipakai dan NIK lama tidak menerima pengajuan ulang. Halaman tiket/hasil pendaftaran, QR/unduhan, scanner, antrean dan display mengikuti status tiket; alasan/admin/waktu hanya pada detail admin dan Log Sistem. Tidak mengubah format Excel satu sheet/29 kolom; status tiket Tidak berlaku sudah tersedia pada detail/ekspor. Daftar Peserta & Ekspor menampilkan badge merah Dibatalkan di bawah nama berdasarkan status tiket cancelled, terpisah dari riwayat status validasi; tidak menambah kolom tabel. Filter Status validasi hanya menyediakan Menunggu, Valid dan Ditolak (di samping Semua); pilihan Tiket lama disembunyikan sesuai revisi 8 November 2026, tanpa menghapus data. Filter Status pembatalan menyediakan Semua, Tidak dibatalkan, dan Dibatalkan. Pilihan langsung memperbarui tabel, kembali ke halaman 1, dan ikut pada pagination/detail/ekspor. Tidak dibatalkan mengecualikan hanya tiket cancelled, tetap mencakup pengajuan yang belum terbit tiketnya; dapat digabung dengan filter validasi. Daftar dan Excel memakai query server yang sama, tanpa mengubah susunan 29 kolom.

Keputusan 6 November 2026 untuk **Validasi Pendaftaran**: filter nama peserta/pendamping, hasil, jalur, batch/kategori dan select instansi master bekerja otomatis, mengikuti perilaku Peserta & Ekspor. Nama memakai debounce 400 ms, opsi instansi 300 ms/20 pilihan per halaman; select langsung memuat hasil dan mengulang dari halaman pertama. Default Belum diproses/Pengajuan terlama. Urutan Instansi A–Z/Z–A mengikuti snapshot nama pendaftaran, lalu waktu pengajuan dan ID sebagai pembeda stabil, sebelum pagination 25 paket. Respons parsial hanya memuat daftar, filter dan label instansi terpilih; request usang dibatalkan dan tautan detail/pagination terkunci hingga hasil sesuai.

Detail validasi pindah ke **/admin/detail-validasi/{id}**, hanya admin aktif dengan audit akses. Semua input peserta ditampilkan berurutan dalam satu tabel tanpa kelompok kategori: nama, NIK, jalur, batch, kategori, instansi, jenis kelamin, tanggal lahir, WhatsApp, kontak darurat, provinsi, kota/kabupaten, kecamatan, kelurahan/desa, detail alamat, ukuran jersey, golongan darah, riwayat penyakit, disabilitas, pendamping dan persetujuan. Konfirmasi inisial/persetujuan ditampilkan bila tersimpan; waktu dan versi pernyataan tetap ditampilkan. Kolom Isi untuk peserta tunggal, atau Peserta utama/Pendamping berdampingan untuk pasangan. Hanya data yang diperlukan halaman ini dikirim, tanpa token keamanan mentah. Valid/Tolak tetap atomik dan final untuk paket; konteks filter/urutan/halaman dipertahankan, termasuk penyesuaian halaman terakhir yang kosong setelah keputusan. Navigasi aplikasi dan klik ganda dikunci selama keputusan dikirim; hasil jaringan yang belum pasti harus diperiksa melalui status terbaru sebelum mengulang.

## 5. Reservasi war tiket Umum — disepakati

Aturan durasi berikut berlaku untuk Umum serta kompatibilitas hold Undangan lama. Pengisian Undangan baru tidak membuat hold terpisah sebelum kirim.

Durasi awal **3 menit** sejak 9 November 2026, mengikuti salinan pengaturan panitia saat ini; dapat diatur admin. Default sebelumnya 10 menit. Snapshot durasi/waktu kedaluwarsa disimpan pada setiap reservasi; perubahan konfigurasi tidak memotong waktu reservasi yang sudah berjalan.

### Invarian wajib

- Satu NIK hanya boleh memiliki satu tiket acara, lintas batch, jalur, dan aktivitas.
- Satu NIK hanya memiliki satu reservasi aktif. Beberapa tab/refresh tetap memakai reservasi dan waktu yang sama.
- Kuota dihitung dari tiket terbit + pengajuan menunggu validasi + reservasi aktif yang belum kedaluwarsa.
- Waktu server/database menentukan kedaluwarsa dan kelayakan jadwal, bukan jam perangkat peserta.
- Validasi ulang kuota, status reservasi, NIK, instansi, dan input saat konfirmasi.
- Data peserta, BIB, tiket, konversi reservasi, dan perubahan kapasitas harus berhasil bersama atau dibatalkan bersama.
- Permintaan berulang memakai kunci idempotensi/keunikan sehingga hasil sukses sebelumnya dapat diambil kembali.
- Jika respons sukses hilang karena jaringan, ulangi dengan aman dan kembalikan pengajuan atau tiket yang sudah dibuat sesuai tahapnya.
- Reservasi yang kedaluwarsa tidak bisa dikonfirmasi meskipun worker pembersihan terlambat berjalan.
- Tidak ada transaksi database yang dipertahankan selama peserta mengisi formulir.
- Reservasi tidak menghabiskan nomor urut BIB.

Jangan menyatakan “kuota habis” bila semua kapasitas hanya sedang ditahan. Jelaskan bahwa slot dapat kembali tersedia.

Tambahkan Turnstile yang diverifikasi server dan pembatasan percobaan dengan respons jelas. Pertimbangkan banyak peserta memakai jaringan kantor yang sama; pembatasan per-IP tidak boleh menjadi satu-satunya identitas peserta. Turnstile/pemeriksaan format NIK tidak membuktikan pemilik NIK.

## 6. Instansi, seri BIB, dan nomor khusus — keputusan terbaru 6 November 2026

Format tampilan baru: **[M/F][kategori] [prefix seri][nomor urut empat digit (0001–9999)]**, misalnya **M5 50001**, **F2 90001**, atau **M2 70001**. M = Laki-laki, F = Perempuan; kategori 5 = Fun Run 5K dan **2 = Inclusive Walk 2K serta Integrity Parade**, sesuai keputusan 6 November 2026. Gender dan kategori ditentukan otomatis dari data peserta/alokasi yang divalidasi server, bukan input BIB peserta. Kode disimpan sebagai snapshot saat admin menyatakan Valid. Angka dasar tetap unik bersama per seri dan tidak dimulai ulang berdasarkan gender/kategori. Ada tiga seri independen: Umum (default 5), Undangan (default 9), dan disabilitas/pendamping bersama (default 7). Prefix dapat diubah admin melalui Pengaturan BIB sebelum digunakan; contoh 50001, 90001, 70001. Prefix aktif atau kustom lama tidak diubah saat upgrade. Nol awal dipertahankan sebagai teks. Nama instansi tidak memengaruhi prefix/urutan. Angka dasar, klaim nomor khusus, dan token QR tidak diganti untuk menambahkan kode; tiket lama dengan data gender yang lengkap mendapat kode dari snapshot tersimpan, tiket tanpa gender tetap memakai angka lama tanpa tebakan. Revisi 6 November 2026 mengubah pemetaan Parade menjadi 2. Migrasi 000017 hanya menyelaraskan snapshot Parade M1/F1 yang sudah terbit ke M2/F2; kode 2 yang sudah benar serta tiket lama tanpa kode tidak ditulis ulang. Angka BIB, pesanan nomor khusus, QR dan data pribadi tetap. Rollback migrasi data tidak mengembalikan kode 1; gambar tiket yang sudah diunduh harus diunduh ulang.

Revisi 6 November 2026: seri bersama dipilih server untuk utama Undangan dengan is_disabled dan untuk setiap pendamping. Utama non-disabilitas tetap seri Undangan. Revisi 10 November 2026 membatasi paket pendamping baru hanya bagi utama penyandang disabilitas. Tiga seri BIB tidak menambah jenis peserta atau kuota: alokasi tetap jalur Umum/Undangan dan pasangan memakai dua slot. Nomor khusus draf belum mengetahui kelompok akhir; urutannya dilindungi dari penomoran otomatis pada kedua seri Undangan/bersama sampai kelompok final diketahui. Saat dikirim, nomor khusus mengikuti prefix utama tanpa mengganti urutannya. Jika nomor sudah dipakai pada salah satu kemungkinan seri, pemesanan khusus ditolak. Kegagalan alokasi nomor kedua membatalkan seluruh paket. Data sebelum upgrade (hold/pengajuan/tiket) tetap memakai seri dan nomor snapshot lama. Migration 000018 memperbarui default lama hanya jika belum digunakan/belum dikustomisasi, menambahkan seri inclusive 7 dan menolak konflik prefix. Kelompok bersama dapat dikenali dari BIB sesuai instruksi pengguna; tidak mengirim jawaban disabilitas mentah ke endpoint publik.

- Nomor otomatis dipilih dari nomor terkecil yang belum terbit, dipesan khusus, atau ditahan reservasi. Nomor ditahan saat reservasi; tiket/BIB diterbitkan setelah admin menyatakan pengajuan Valid. Pembatalan/expiry melepaskan nomor otomatis yang belum terbit. BIB yang sudah terbit tidak pernah dipakai ulang, termasuk tiket batal.
- Admin membuat draf peserta Undangan dengan empat isian: batch Undangan, nama tanpa gelar, pilihan instansi master aktif, dan nomor urut khusus opsional (kosong = otomatis). Masa berlaku mengikuti penutupan batch, termasuk perubahan jadwal melalui admin untuk draf baru. Batch harus memiliki alokasi Undangan; kategori dipilih peserta dari alokasi yang tersedia. NIK, WhatsApp, gender, tanggal lahir, alamat, ukuran jersey, kontak darurat dan kesehatan hanya diisi peserta. Instansi admin dikunci pada formulir dan server. Nama admin menjadi isian awal yang dapat diedit peserta; saat pengajuan berhasil dikirim, nama akhir langsung menggantikan nama draf admin dan nama dalam draft_data. Tidak ada perbandingan nama awal/akhir atau persetujuan khusus atas perubahan nama. Metadata draf serta token tetap terenkripsi; endpoint Ubah admin hanya mengirim metadata empat isian, termasuk untuk draf lama.
- Revisi nama 6 November 2026: gunakan nama akhir peserta untuk pengajuan, draf admin, tiket, daftar/ekspor, dan photo booth. Penyimpanan nama draf berlangsung bersama pengajuan dalam transaksi yang sama; kegagalan data/kuota/pendamping tidak mengubah nama admin. Retry pengajuan yang sudah berhasil mempertahankan nama final pertama; nama setelah kirim tidak dapat diedit peserta. Jawaban tanpa gelar dan konfirmasi inisial mengikuti aturan yang sudah ada, tanpa mewarisi konfirmasi admin otomatis. Metadata lain draf lama, instansi, NIK/kategori yang terikat, nomor khusus serta token tetap dipertahankan. Hanya peserta utama memperbarui draf pribadinya; nama pendamping dan label Undangan kelompok tetap terpisah.
- Nomor khusus terikat ke draf sebelum NIK diketahui; saat pengajuan dikirim, tautan diikat secara permanen ke NIK peserta, hanya untuk jalur Undangan, dan dilewati penerbitan otomatis. Contoh Bupati memakai urutan 1 (90001 dengan prefix default Undangan) meskipun peserta lain mendaftar lebih dahulu. Nomor sudah terbit/ditahan/dipesan tidak dapat diambil draf lain.
- Draf baru tidak membuat identitas/NIK. Selama mengisi formulir, belum ada hold, identitas atau kuota yang diambil. Nomor BIB khusus tetap dipesan untuk draf. Saat kirim, satu penerima lintas kategori diambil secara atomik bersama pengajuan; kegagalan membatalkan seluruh perubahan, tanpa hold/BIB otomatis tersisa. Saat pengajuan dikirim, NIK diikat dalam transaksi yang sama. Tautan pribadi hanya menerima satu paket pengajuan, termasuk setelah ditolak; paket dapat memuat satu pendamping sesuai aturan di bawah. Draf lama mempertahankan NIK/kategori/expiry dan data terenkripsi asal; tidak dipetakan atau dihapus massal. Karena penerima baru belum diketahui NIK-nya, tautan harus dibagikan pribadi dan admin memeriksa kesesuaian penerima sebelum menyatakan Valid.
- Draf dan pemesanan BIB tidak mengambil kuota peserta. Peserta membuka tautan pribadi, memeriksa dan melengkapi data tanpa batas durasi, serta menyetujui pernyataan sendiri. Jadwal batch dan expiry tautan diperiksa saat Kirim Pendaftaran; membuka formulir belum menjamin kuota. Admin tidak menerbitkan tiket atau memberikan persetujuan atas nama peserta. Reservasi/tiket draf menggunakan kuota alokasi Undangan; draf memiliki satu peserta utama dan boleh satu pendamping dalam paket yang sama. Tautan kelompok dan draf pribadi merupakan dua Undangan terpisah, tanpa kuota kelompok tambahan otomatis.
- Draf bisa direvisi sebelum reservasi atau setelah hold berakhir/dibatalkan selama belum pernah mengirim pengajuan; draf dengan hold aktif, pengajuan (termasuk ditolak), atau tiket terkunci. Setiap revisi mencabut tautan lama; admin menyalin dan membagikan tautan terbaru secara manual. Pembatalan draf tanpa hold aktif/pengajuan menunggu/tiket melepaskan pesanan nomor dan menyimpan riwayat; draf yang belum mengirim pengajuan dapat diaktifkan kembali melalui revisi. Sesudah ditolak, nomor khusus dapat dilepas dengan Batalkan Draf, tetapi tautan tidak dapat dipakai untuk pengajuan baru. Expiry tautan tidak melepas nomor khusus otomatis; admin membatalkan draf secara eksplisit.
- PostgreSQL menyimpan klaim nomor dengan unique constraint BIB lengkap, pasangan jalur/urutan, satu klaim per reservasi/draf, dan rentang 1–9999. Seluruh perubahan kapasitas, prefix, draf, dan nomor memakai lock/transaksi acara bersama. Retry/konfirmasi ganda harus mengembalikan tiket sama.
- Prefix dikunci setelah ada pemesanan nomor atau reservasi pada jalur; revisi prefix tidak mengubah BIB lama. Tiket/BIB/QR lama dipertahankan. Hold pra-migrasi tetap memakai mekanisme instansi lama hingga expiry asal; penerbitan lama maupun baru melewati BIB yang sudah dipakai/dipesan agar tidak bertabrakan.
- Format berkode konsisten pada tiket, PNG, Cek Tiket, panel petugas, ekspor, dan poster. Pencarian peserta menerima BIB lengkap maupun angka dasarnya. Draf nomor khusus tetap menampilkan nomor dasar yang dipesan sampai data peserta divalidasi. Kapasitas nomor Umum tidak berkurang oleh reservasi Undangan, dan sebaliknya. Satu NIK tetap hanya satu tiket lintas jalur.

## 7. Tiket QR

Tiket digital berisi nama, BIB, aktivitas, QR, identitas acara, dan informasi pengambilan race pack bila sudah diatur panitia. Sediakan unduhan gambar yang dapat dipindai pada layar HP.

- Satu QR tetap dipakai untuk race pack dan photo booth.
- Token acak minimal setara 128-bit entropi; validasi akses tetap dilakukan server.
- QR tidak memuat NIK, alamat, WhatsApp, informasi kesehatan, atau ID berurutan sebagai satu-satunya kredensial.
- Tampilan/unduhan tiket tidak boleh membocorkan data pendaftaran lengkap.
- Pisahkan otorisasi tautan akses tiket milik peserta dari akses dashboard petugas.
- Gunakan renderer QR lokal, bukan layanan pihak ketiga yang menerima token tiket.
- Status tiket batal/tidak valid harus diperiksa pada operasi race pack dan photo booth.
- Pengiriman WhatsApp/email tidak disediakan. Cek Tiket memakai NIK saja sesuai keputusan eksplisit di bawah; tidak membutuhkan kode akses atau WhatsApp.

## 8. Pengambilan race pack

Keputusan 9 November 2026: dashboard operasional terpisah di `/petugas/race-pack/dashboard` untuk admin dan petugas race pack aktif. `/panel` mengarahkan petugas race pack ke dashboard; sidebar menyediakan Dashboard Race Pack dan Scan Race Pack, dengan scanner tetap di `/petugas/race-pack`. Dashboard berisi total tiket berlaku, sudah/belum mengambil, pengambilan hari ini berdasarkan batas tanggal WIB, progres distribusi serta rekap total/diserahkan/belum diserahkan per ukuran jersey. Ukuran dari pengaturan dan ukuran historis tiket berlaku tetap ditampilkan. Angka kebutuhan mengikuti peserta, bukan stok fisik gudang. Hanya tiket valid dihitung, termasuk utama/pendamping; pengambilan yang dikoreksi tidak dihitung sudah diambil.

Filter jalur/batch/kategori berlaku pada seluruh dashboard. Nama/BIB, status pengambilan, metode dan petugas (termasuk Pengambilan saya) hanya memfilter daftar. Daftar 30 baris per halaman, pengambilan terbaru lebih dahulu; setiap peserta/pendamping satu baris. Detail operasional di `/petugas/race-pack/peserta/{id}` menampilkan batch, kategori, jalur, instansi, jersey dan penerimaan, WhatsApp wakil/catatan hanya pada detail teraudit. Props daftar tidak membawa NIK, alamat, kesehatan, token, WhatsApp wakil atau catatan. Petugas tidak memperoleh akses laporan admin, ekspor lengkap atau koreksi pengambilan.

Pembaruan memakai tombol Perbarui Data dan perubahan filter (select langsung, teks debounce 400 ms), pembatalan request lama serta pembatasan navigasi selama hasil belum sesuai. Refresh kembali ke halaman pertama dengan filter tetap. Angka dan daftar memakai props parsial; pilihan batch/kategori/petugas tidak diambil ulang pada setiap pencarian. Timestamp pembaruan terlihat, tanpa polling atau mengubah lifecycle kamera scanner.

Halaman khusus petugas dengan kamera scanner dan fallback input kode bila kamera tidak tersedia.

Alur: scan → lihat nama, BIB, aktivitas, ukuran jersey → serahkan perlengkapan → konfirmasi pengambilan.

- Revisi 9 November 2026: pada viewport hingga 760 px (layout satu kolom), scan QR/kode yang berhasil diverifikasi server menggulir halaman ke panel data tiket. Scroll dijadwalkan pada frame berikutnya dan memakai smooth, atau auto untuk reduced motion. Scan gagal dan desktop tidak memicu perpindahan; kamera tetap aktif, fokus input tidak dipindahkan, dan konfirmasi pengambilan tetap manual.
- Scan saja tidak menandai race pack diambil.
- Konfirmasi pengambilan hanya berhasil sekali, termasuk bila dua petugas mengonfirmasi bersamaan.
- Scan ulang menunjukkan “Sudah diambil”, waktu dan petugas penyerahan.
- Revisi 6 November 2026: pilihan Diambil sendiri (default) atau Pengambilan diwakilkan. Nama Lengkap Wakil dan Nomor WhatsApp wajib hanya bila diwakilkan; Catatan Petugas opsional tersedia untuk kedua metode. Nama 2–150 karakter; WhatsApp 9–15 digit dengan awalan + opsional dan pemisah umum dinormalisasi; catatan maksimal 1.000 karakter. Tidak meminta KTP, hubungan atau surat kuasa.
- Data wakil dan catatan petugas disimpan terenkripsi. Catatan baru berada pada staff_note; catatan wakil lama tetap terbaca tanpa penulisan ulang. Scan ulang menampilkan metode, penerima, WhatsApp/catatan dan petugas pencatat secara terpisah. Nomor WhatsApp hanya untuk petugas race pack/admin dan Excel lengkap; tidak disertakan pada daftar operasional, tiket atau photo booth. Konfirmasi ulang tidak mengganti penerima yang sudah tercatat. Setiap QR utama/pendamping diproses sendiri.
- Catatan pengambilan lama diberi Metode belum tercatat; tidak diasumsikan diambil sendiri. Koreksi admin mempertahankan snapshot penerima terenkripsi dalam audit sebelum konfirmasi baru. Gagal jaringan meminta pindai ulang; validasi isian mempertahankan formulir.
- Simpan jejak audit. Koreksi salah konfirmasi hanya oleh admin dengan alasan tercatat.
- Petugas race pack tidak memperoleh NIK lengkap, alamat, atau riwayat kesehatan bila tidak diperlukan untuk tugasnya.
- Saat koneksi terputus jangan menampilkan sukses palsu; verifikasi ulang status setelah tersambung.

## 9. Photo booth dan monitor

Dua halaman: operator yang terautentikasi dan layar display yang dipasangkan/diotorisasi untuk booth terkait.

Revisi 7 November 2026: scan QR → server memverifikasi tiket → peserta langsung menjadi poster aktif pada booth pilihan, tanpa menekan Peserta Berikutnya. Monitor mengambil perubahan melalui polling satu detik yang sudah tersedia; jeda aktual mengikuti jaringan.

- Isi poster: key visual, nama acara, tema, nama peserta, BIB, dan kategori.
- QR tetap berlaku setelah pengambilan race pack dan boleh digunakan berulang untuk foto.
- Scan photo booth tidak mengubah status race pack.
- Scan berikutnya langsung mengganti poster peserta sebelumnya. Kamera photobooth yang sudah diaktifkan tetap menyala setelah scan; hentikan melalui tombol atau saat meninggalkan halaman. QR yang tetap berada di depan kamera ditahan agar tidak diproses berulang, dan bisa dipindai lagi setelah dijauhkan. Revisi berikutnya 7 November 2026: kamera race pack juga memakai continuous, tetap menyala setelah scan/konfirmasi dan hanya berhenti lewat tombol atau saat meninggalkan halaman. QR berulang ditahan oleh scanner, dan scan diblokir selama request berlangsung; scan berikutnya hanya membuka detail, tetap memerlukan konfirmasi pengambilan.
- Kontrol: tampilkan ulang dan kembali ke poster utama tetap tersedia. Antrean lama tetap dapat ditampilkan/dihapus; Peserta Berikutnya hanya muncul bila masih ada antrean lama. Tidak membuat antrean baru yang menunggu tombol dari scan operator.
- Scan, pergantian poster, penutupan entri lama dan audit memakai satu transaksi dengan lock booth. Retry request key yang sama, termasuk retry terlambat setelah peserta berikutnya, tidak membuat entri baru atau merebut poster. Rescan tiket yang sedang tampil tidak membuat entri peserta ganda; rescan baru sesudah sesi selesai tetap dimungkinkan. ID tiket pada receipt audit terenkripsi; tidak menyimpan token QR di log.
- Scanner fisik USB/Bluetooth mode keyboard membaca token QR tiket 64 karakter, dengan akhiran Enter/Tab. Input otomatis fokus dan dikosongkan setelah diterima; fokus kembali tanpa scroll setelah pemrosesan. Burst keyboard di luar isian juga dikenali, tanpa menangkap ketikan pada isian lain/shortcut. Tunggu proses selesai sebelum scan berikutnya; scan selama request berjalan tidak ditumpuk. Input/paste manual tetap tersedia, perangkat serial/driver khusus bukan bagian integrasi HID ini.
- Revisi 6 November 2026: display 5K memakai template resmi `Mendali & Race Kit/BIB/BIB MONITOR 5K NEW.png`; 2K dan Integrity Parade memakai `BIB MONITOR 2K NEW.png`. Master 2975 × 2100 dipertahankan; turunan WebP 2380 × 1680 tampil utuh tanpa crop/stretch. Bidang tengah berwarna sesuai kategori menutup contoh BIB/nama bawaan dan menampilkan BIB serta nama aktual yang menyesuaikan ruang. Display tetap hanya menerima nama, BIB dan kategori, tanpa kontak/data kesehatan. Poster saat antrean kosong dan mode fullscreen tetap tersedia.
- Polling ringan sekitar satu detik untuk satu/few monitor aktif cukup sebagai awal; hanya ambil state booth yang relevan. Hindari polling cepat dari semua halaman peserta.
- Layar hanya menampilkan informasi poster. Jangan membuka daftar peserta atau API data pribadi ke publik.

## 10. Dashboard dan peran

Peran minimal: admin, petugas race pack, operator photo booth. Display adalah akses perangkat terbatas, bukan admin.

Revisi 10 November 2026. Sidebar admin menampilkan Ringkasan langsung serta lima grup accordion. Pendaftaran memuat Peserta & Ekspor, Validasi Pendaftaran, Peserta Undangan dan Undangan. Data Master memuat Instansi, Pengaturan BIB, Batch & Jadwal, Alokasi Kuota dan Jenis Peserta. Konten Acara memuat Informasi Acara dan FAQ. Operasional memuat Dashboard Race Pack, Scan Race Pack, Photo Booth dan Operator Photo Booth. Sistem memuat Pengaturan Akun, Pengguna Petugas dan Log Sistem. Grup halaman aktif terbuka otomatis saat berpindah halaman, termasuk detail validasi/peserta/penerima race pack; grup lain mulai tertutup dan dapat dibuka melalui keyboard atau pointer. Gunakan native details/summary, aksen hijau dan chevron dengan dukungan reduced motion. Menu mobile tetap memakai tombol buka/tutup dan menutup setelah memilih tautan. Menu petugas race pack/photo booth mengikuti peran yang sudah ada.

Keputusan 10 November 2026. Pengaturan Akun pada /akun tersedia bagi admin, petugas race pack dan operator booth aktif untuk mengubah nama, email serta kata sandi sendiri. Konfirmasi kata sandi saat ini wajib untuk penyimpanan. Kata sandi baru bersifat opsional, minimal 12 karakter dengan huruf/angka dan konfirmasi cocok. Validasi email unik serta constraint database mencegah duplikasi. Pembaruan memakai transaksi dan kunci baris pengguna, memeriksa ulang kata sandi/akses dari baris terbaru, merotasi remember token saat password berubah serta ID sesi setelah berhasil. Catat account.updated tanpa kredensial. Hash/password/remember token tidak dikirim pada props; password tidak masuk flash input dan dikosongkan dari form setelah pengiriman. Admin tetap mengelola akun lain, peran dan aktivasi melalui Pengguna Petugas. Tombol mata tersedia pada login, tambah/edit petugas serta seluruh isian password Pengaturan Akun. Isian awal tersembunyi, tombol dapat membalik visibilitas teks yang sedang diketik, mendukung keyboard dan target sentuh 44 px.

Menu admin:

1. Ringkasan: dashboard berisi kartu tiket valid, peserta menunggu validasi, sisa kuota seluruh batch dan race pack diambil; jumlah jersey setiap ukuran, progres pengambilan, serta tabel kapasitas per batch/kategori. Jersey hanya menghitung tiket berstatus valid termasuk pendamping, bukan pengajuan menunggu/ditolak atau tiket dibatalkan. Ukuran pengaturan tetap tampil saat nol; ukuran historis yang masih dipakai tiket valid tetap disertakan. Race pack menghitung pengambilan aktif tiket valid, tanpa pengambilan yang sudah dikoreksi. Tombol Perbarui data memperbarui angka secara manual, tanpa polling. Audit dan informasi berulang dipindahkan dari ringkasan.
2. Batch & Kuota: jadwal, jalur, alokasi, buka/tutup, durasi reservasi.
3. Pengaturan BIB: tiga seri Umum, Undangan, serta disabilitas/pendamping dan status penguncian. Peserta Undangan: draf empat isian, pesanan nomor khusus, salin tautan pribadi, revisi dan pembatalan draf.
4. Peserta: pencarian, filter, detail terbatas sesuai peran, ekspor Excel `.xlsx` admin dengan format yang mudah dibaca.
5. Undangan: akses undangan sesuai mekanisme yang dipilih; jangan menganggap memilih label Undangan sudah cukup sebagai otorisasi.
6. Race Pack: scan, status pengambilan, audit koreksi.
7. Photo Booth: operator, antrean, display, pengaturan visual yang diperlukan.
8. Informasi Acara: kontak, panduan, pengumuman, serta jadwal/lokasi race pack Umum dan Undangan yang diatur terpisah.
9. FAQ: kelola seluruh pertanyaan dan jawaban publik, termasuk tambah, ubah, dan hapus.
10. Pengguna Petugas: akun, peran, aktivasi/nonaktivasi.
11. Instansi: menu tersendiri `/admin/master-instansi`, tambah/ubah nama, aktif/nonaktif, hapus hanya jika belum dipakai. Terpisah dari Pengaturan BIB; tidak mengubah seri/nomor BIB.
12. Log Sistem: menu tersendiri `/admin/log-sistem`, khusus admin aktif. Tampilkan waktu WIB, petugas, aktivitas, subjek dan alasan; urutan ID terbaru, pagination 50 baris. Jangan kirim payload audit privat, data wakil atau token display ke halaman ini. Pemindahan menu tidak menghapus jejak audit.

Impor instansi menggunakan template `.xlsx` satu sheet dengan satu kolom `nama_instansi`, maksimal 5 MB/5.000 baris data. Pratinjau menampilkan nomor baris, nama, status baru/sudah ada/duplikat/bermasalah dan alasan, 50 baris per halaman. Baris kosong dilewati; formula/tipe bukan teks/nama terlalu panjang ditolak. Seluruh impor ditahan bila ada baris bermasalah. Normalisasi hanya kapital/spasi; singkatan tidak digabung otomatis. Instansi yang sudah ada tidak diganti/diaktifkan ulang. Konfirmasi memeriksa ulang dalam transaksi; retry/impor bersaing tidak membuat duplikat. Pratinjau privat terikat admin/sesi, kedaluwarsa 30 menit; perubahan dicatat dalam audit. Master tidak dimuat seluruhnya ke formulir. Duplikat lama dipertahankan sebagai riwayat; ID pertama menjadi pilihan kanonis tanpa memindahkan referensi lama.

Revisi 6 November 2026: Periksa Pratinjau membuka modal HAKORDIA dengan ringkasan jumlah, tabel yang dapat digulir dan footer tindakan tetap terlihat. X/Escape hanya menutup; Lihat Pratinjau membukanya kembali selama tersedia. Batal Impor menghapus pratinjau server milik admin/sesi, membersihkan pilihan file dan mencatat audit, tanpa memasukkan instansi. UUID dari tab lama/salinan pratinjau yang telah dibatalkan tidak boleh dikonfirmasi. Pembatalan dan konfirmasi memakai lock transaksi yang sama; bila impor sudah selesai, pembatalan ditolak tanpa menghapus instansi. Konfirmasi membaca ulang pratinjau setelah lock. Saat tindakan berjalan, tutup/batal/konfirmasi dan navigasi aplikasi dikunci. Hasil jaringan/HTTP yang belum pasti memerlukan Periksa status sebelum mengulang, sekaligus memperbarui daftar instansi. Pagination modal hanya memuat prop preview, menjaga konteks pencarian/halaman master, mengembalikan scroll ke atas dan fokus ke judul modal. Tidak ada batasan baru pada format Excel atau perubahan seri BIB.

Revisi peserta/ekspor 6 November 2026 menggantikan tata letak laporan sebelumnya: menu mencakup Menunggu/Valid/Ditolak dan tiket lama, satu baris per peserta/pendamping. Kolom tetap **No, NIK lengkap, Nama, Nomor BIB, Jalur, Batch, Kategori, Instansi, Status Validasi, Status Race Pack**, diakhiri Aksi/Lihat Detail. Tidak ada pemilih kolom. Pagination 30 baris dipertahankan; filter otomatis hanya nama/BIB, instansi, jalur, batch, kategori, validasi dan race pack; nomor urut berlanjut antarhalaman. Hanya whitelist kolom tersebut dan ID untuk tautan yang dikirim pada data baris daftar, tanpa kontak/alamat/kesehatan/token.


Revisi filter otomatis 6 November 2026: hapus Filter lanjutan dan Terapkan filter. Nama/BIB memakai debounce 400 ms; select langsung memperbarui tabel ke halaman 1. Batalkan timer dan request lama saat berubah, abaikan callback usang, deduplikasi nilai sama/reset berulang dan bersihkan saat unmount/history berubah. Partial reload hanya tickets/filters/selected_institution; prop batch/kategori/status dan master lama tidak dievaluasi ulang tiap pencarian. Tabel lama tetap terlihat dengan Memuat peserta; ekspor/pagination sementara dinonaktifkan saat belum sesuai/gagal. Kesalahan menyediakan Coba lagi. URL memakai replace dan state/scroll dipertahankan. Parameter filter yang dihapus tidak lagi divalidasi/diterapkan sebagai filter tersembunyi; daftar, ekspor dan tombol kembali berbagi whitelist yang sama.

Instansi menggunakan SearchSelect dari master admin melalui endpoint admin aktif `/admin/master-instansi/pilihan`, 20 opsi per halaman, debounce 300 ms dan AbortController untuk pencarian usang. Pemuatan awal baru setelah mulai mencari/membuka select. Sediakan Semua instansi; instansi nonaktif yang sudah dipakai pengajuan/tiket tetap tersedia dengan label Nonaktif. Umum/Perorangan merupakan pilihan bawaan virtual dengan ID public karena pendaftaran Umum memang menyimpan instansi tetap tanpa foreign key; filter ini mengikuti lane public. Instansi Undangan difilter ID master sehingga pergantian nama tidak merusak pencocokan, tanpa menulis ulang snapshot. Target teks lama tanpa ID tidak digabung otomatis ke master; tetap tersedia pada Semua/Jalur. Mengetik dalam select laporan tidak membersihkan pilihan atau memfilter peserta sampai dipilih; perilaku pengisian pendaftaran tetap membersihkan pilihan lama seperti sebelumnya. Tampilan Status Validasi memakai badge Menunggu/Valid/Ditolak/Tiket lama; format Excel tetap 29 kolom karena status itu sudah ada pada template.

Tombol Lihat Detail membuka halaman admin tersendiri `/admin/detail-peserta/{id}` dengan isian sesuai template, bukan panel di bawah tabel. Revisi 7 November 2026: baris No pada daftar dihapus dari tampilan detail; section Hubungan Peserta hanya tampil bila ada nama/BIB pasangan peserta atau pendamping, termasuk pasangan menunggu yang belum memiliki BIB. Kelompok: Identitas, Kontak & Alamat, Pendaftaran, Hubungan Peserta, Validasi & Tiket, Race Pack. Tombol kembali mengembalikan filter/page yang diterapkan; target disusun server dari filter yang divalidasi, bukan URL bebas. No tetap dipakai pada tabel daftar dan Excel, bukan pada tampilan detail. Route menggunakan UUID pengajuan/tiket, termasuk pengajuan yang sudah menjadi tiket. Akses dicatat dalam audit dan hanya admin aktif; JSON detail lama tetap tersedia untuk kompatibilitas.

Excel selalu satu sheet **Sheet1**, memakai 30 kolom A–AD: 29 kolom sesuai file format export excel.xlsx pengguna (keputusan 6 November 2026), ditambah Golongan Darah di akhir (revisi 15 November 2026), satu mode lengkap tanpa checkbox. Urutan: No, NIK, Nama Lengkap Peserta, Tanggal Lahir, Nomor Whatsapp, Kontak Darurat, Provinsi, Kota/Kabupaten, Kecamatan, Kelurahan/Desa, Detail Alamat, Nomor BIB, Jalur, Batch, Kategori, Instansi, Jenis Kelamin, Ukuran Jersey, Peran Peserta, Nama Pasangan Peserta/Pendamping, BIB Pasangan, Status Validasi, Alasan Penolakan, Status Tiket, Status Race Pack, Metode Pengambilan, Nama Wakil, Nomor WA Wakil, Catatan Petugas, Golongan Darah. Nama/WA wakil kosong untuk diambil sendiri; catatan kedua metode dipertahankan. Semua hasil filter diekspor melewati pagination. NIK/BIB/telepon berupa teks literal; tanggal lahir sel tanggal dd/mm/yyyy. Header baris 5 hijau 274E13/putih, judul/metadata baris 1–3 merge A–D, baris 4 kosong, data mulai 6, border hitam tipis, font/lebar/perataan/tinggi mengikuti template, landscape. Tidak menambahkan kelompok header, zebra, autofilter, freeze atau footer yang tidak ada pada template. Data contoh template tidak ikut ekspor/repositori. Token, riwayat penyakit dan disabilitas tidak diekspor; hanya golongan darah yang disertakan sesuai revisi 15 November 2026. Audit ekspor tetap hanya admin aktif dengan subject xlsx:lengkap. Keputusan terbaru mengizinkan NIK lengkap pada daftar admin dan ekspor ini; akses petugas lain/publik tidak berubah.

Status race pack memperhitungkan revoked_at: pengambilan dikoreksi kembali Belum diambil, dengan riwayat koreksi terbaru tetap tersedia. Status booth diprioritaskan Sedang ditampilkan → Mengantre → Selesai → Dikeluarkan, satu rangkuman per peserta sehingga banyak entri booth tidak menggandakan baris. Pengajuan tanpa tiket berstatus Belum ada tiket untuk race pack. Nomor yang ditahan pada pengajuan ditandai Dipesan, bukan tiket terbit. Draf/hold yang belum dikirim tetap dikelola pada alur asal.

## 11. Stack dan deployment yang disepakati

- Laravel 13 + PHP 8.4.
- React + TypeScript + Inertia.js, Tailwind CSS; Vite untuk build aset.
- PostgreSQL sebagai database production dan pengujian concurrency.
- Redis sebagai cache, rate limit, dan queue.
- Nginx + PHP-FPM; OPcache dan cache konfigurasi/routing sesuai dukungan paket.
- Worker dan scheduler menggunakan image/rilis aplikasi yang sama.
- Docker/Coolify pada VPS Hostinger KVM 4. Spesifikasi paket yang dibahas: 4 vCPU, RAM 16 GB, NVMe 200 GB; periksa kondisi aktual dan layanan lain sebelum tuning.
- Cloudflare CDN untuk aset publik dan Turnstile untuk perlindungan formulir. Credential dikonfigurasi pengguna.
- Database dan Redis hanya di jaringan privat container. Persistent volume database, backup terenkripsi di luar VPS, dan prosedur restore harus disiapkan.
- HTTPS untuk aplikasi dan kamera browser. Gunakan proxy Coolify yang ada; jangan menambah lapisan reverse proxy yang tidak diperlukan.
- Asset statis menggunakan cache; halaman sensitif dan mutasi pendaftaran tidak masuk cache publik.
- Beranda boleh Blade/server-rendered dan di-cache, dengan halaman aplikasi interaktif melalui Inertia. Jangan menjadikan semua kunjungan beranda sebagai query kuota berat.
- Hindari build/redeploy berat saat batch dibuka. Jika memungkinkan build image melalui CI dan deploy image ke Coolify.
- Satu VPS tetap merupakan satu titik kegagalan. Tidak ada jaminan ribuan pengguna bersamaan sebelum load test.
- Domain production saat ini: https://hakordiabedasrun.bandungkab.go.id. Akses VPS hanya berdasarkan otorisasi pengguna; kredensial tetap di environment/cadangan privat, di luar Git.

## 12. Default implementasi dan keputusan yang belum final

Bagian ini adalah usulan implementasi agar agent tidak menganggap detail operasional yang belum dibahas sebagai persetujuan pengguna.

### Default yang dapat dibuat reversibel

- Batch production mulai draf; kuota/jadwal ditentukan admin. Demo hanya pada environment development.
- Reservasi aktif yang dibuat sebelum penutupan normal batch boleh selesai sampai waktu kedaluwarsanya; admin dapat menyediakan penutupan darurat terpisah dengan konsekuensi yang dijelaskan.
- Tautan tiket tersedia setelah keputusan Valid dan dapat disimpan/diunduh peserta. Peserta juga dapat membuka kembali tiket melalui Cek Tiket dengan NIK. Tidak ada akun peserta atau OTP berbayar; pengiriman otomatis tetap tidak disediakan.
- Pergantian poster manual oleh operator. Template 5K/2K mengikuti rasio aset resmi sesuai keputusan pengguna; poster utama dan Integrity Parade memakai layout landscape awal.
- Jadwal, kontak, dan rute yang belum tersedia ditampilkan sebagai belum diumumkan atau disembunyikan secara wajar.

### Perlu masukan pengguna sebelum fitur terkait diaktifkan production

- Pengiriman tiket otomatis email/WhatsApp tetap tidak disetujui; pemulihan manual sudah dipilih melalui Cek Tiket dengan NIK.
- Apakah jenis kelamin perlu ditambahkan untuk administrasi juara pria/wanita.
- Daftar instansi/prefix, ukuran jersey, jadwal/kuota batch, race pack, kontak, dan rute resmi.
- Orientasi/resolusi monitor dan jumlah booth final.
- Peserta yang belum 17 tahun pada hari acara wajib surat persetujuan orang tua/wali (keputusan 6 November 2026). Usia minimum kegiatan, syarat pendamping di luar paket opsional Undangan, dan kebijakan retensi data belum ditentukan; jangan mengarang aturan panitia.
- Pembatalan Umum dan Undangan tersedia khusus admin untuk peserta/seluruh paket; BIB terbit tetap tidak digunakan ulang dan NIK lama tetap tidak dapat mendaftar ulang.

Kerjakan bagian independen terlebih dahulu. Bundel pertanyaan yang benar-benar menghambat fitur production; jangan meminta ulang persetujuan Laravel, monolith, batch, durasi awal sesuai pengaturan, format BIB, atau penggunaan QR ganda.


### Revisi 5 November 2026 — pengisian Undangan tanpa timer

- Tombol awal Undangan menjadi Lanjutkan Isi Data dan hanya memindahkan langkah di browser. Tidak membuat identitas, reservasi atau klaim BIB otomatis. Data berada dalam state formulir selama tab/sesi berjalan, tanpa localStorage untuk data sensitif.
- Kirim Pendaftaran mengirim semua jawaban dan Turnstile registration yang masih berlaku. Server memeriksa struktur data/hierarki wilayah di luar lock panjang; transaksi singkat lalu memeriksa ulang grant, jadwal, NIK, instansi, batas Undangan, kuota serta nomor. Membuat reservation internal dan Submission dalam satu transaksi, sehingga status held tidak pernah terlihat setelah commit sukses. Status submitted tetap menahan kuota/BIB tanpa expiry sampai Valid/Ditolak.
- Retry NIK yang sudah dikirim oleh pemilik sesi dan Undangan yang sama mengembalikan bukti kirim semula, termasuk setelah deadline, tanpa mengambil nomor kedua atau bergantung pada sumber wilayah/Turnstile lagi. Sesi lain tidak memperoleh bukti kirim/tiket melalui retry tersebut.
- Setelah mulai mengisi, pembaruan status kuota/jadwal tidak melepas komponen formulir. Kegagalan final menampilkan modal HAKORDIA dan mempertahankan isian; kesalahan NIK/kategori/instansi kembali ke langkah awal dengan nilai tetap terisi. Ubah Kategori atau Identitas tersedia sebelum pengajuan dikirim.
- Hold Undangan lama tidak diperpanjang massal. Endpoint konfirmasi lama tetap mempertahankan aturan expiry asal; pengiriman lengkap melalui alur baru mengganti hold milik sesi/Undangan yang sama secara atomik dan memeriksa jadwal saat kirim. Gagal mengganti mengembalikan hold/klaim semula; hold sesi/jalur lain tidak dapat diambil alih.
- FAQ tersimpan dikelola panitia: tinjau jawaban durasi agar membedakan Umum sesuai pengaturan durasi dan Undangan tanpa batas durasi. Jangan menimpa FAQ khusus yang sudah diedit otomatis.


### Revisi 5 November 2026, diperbarui 10 November 2026 — disabilitas dan satu pendamping Undangan

- Hanya formulir Undangan memiliki checkbox opsional Saya penyandang disabilitas, default tidak dicentang. Ketika dicentang, tampil pilihan opsional Saya membawa satu pendamping. Penyandang disabilitas tetap boleh mendaftar sendiri. Melepas centang disabilitas mengosongkan flag, persetujuan, data pribadi dan lampiran pendamping. Berlaku pada semua kategori Undangan. Umum tetap satu peserta. Tidak menambah pertanyaan diagnosis atau bukti disabilitas.
- Server menolak paket baru dengan pendamping jika is_disabled false atau tidak disertakan, sebelum menyimpan lampiran, mengambil kuota atau mengklaim BIB. Peserta sendiri memakai satu slot; pasangan memakai dua slot. Paket pengajuan/tiket lama serta retry pengiriman yang sudah berhasil memakai hasil tersimpan.
- Memilih pendamping membuka formulir lengkap: NIK, WhatsApp, nama tanpa gelar, tanggal lahir, kontak darurat, gender, empat tingkat wilayah, detail alamat, ukuran jersey, golongan darah dan riwayat penyakit opsional. NIK harus berbeda dari utama dan belum dipakai pada jalur mana pun; WhatsApp boleh sama. Batch, kategori dan instansi mengikuti utama, ditetapkan server. Ringkasan menampilkan keduanya dan meminta persetujuan utama serta konfirmasi persetujuan pendamping sebelum kirim.
- Pengisian tetap tanpa timer dan belum mengambil kuota. Saat Kirim Pendaftaran, dua peserta memakai dua slot alokasi dan dua penggunaan Undangan kelompok. Jika hanya satu slot/penggunaan/nomor tersedia, atau salah satu data tidak valid, seluruh transaksi batal tanpa sisa hold, pengajuan atau klaim baru. Data isian tetap di browser saat validasi gagal; hard reload tidak memulihkan isian. Retry sukses milik sesi/tautan yang sama mengembalikan paket semula.
- Draf pribadi tetap satu penerima utama, instansi terkunci, dan maksimal satu paket termasuk setelah Ditolak. Nama awal admin dapat diganti peserta sebelum kirim; nama akhir menggantikan nama draf saat pengajuan berhasil. Saat paket berpendamping berhasil dikirim, max_uses draf diubah ke 2 dalam transaksi yang sama, bukan membuka akses untuk dua peserta utama terpisah. Draf biasa tetap 1; batas kelompok tidak dinaikkan otomatis. NIK draf diikat hanya ke utama. Pesanan BIB khusus hanya untuk utama; pendamping mengambil nomor otomatis seri bersama disabilitas/pendamping, dengan kode gender masing-masing.
- Menu Validasi Pendaftaran menampilkan satu baris paket dan dapat dicari lewat nama utama maupun pendamping. Detail terbatas admin menampilkan kedua data/persetujuan serta status disabilitas utama. Satu keputusan Valid menerbitkan dua tiket/BIB/QR secara atomik; Ditolak wajib alasan yang sama untuk keduanya, melepas dua slot dan nomor otomatis belum terbit, mempertahankan pesanan khusus utama. Tidak ada keputusan separuh paket atau pengajuan ulang peserta. Kegagalan penerbitan salah satu tiket membatalkan seluruh keputusan.
- Bukti kirim milik sesi menampilkan kedua peserta; QR baru ada setelah Valid. Revisi Cek Tiket: jika utama menyatakan disabilitas sekaligus membawa pendamping, NIK utama langsung menampilkan kedua tiket setelah keduanya Valid. Jika tidak memenuhi kedua syarat, hanya tiket yang dicari. NIK pendamping tetap hanya menampilkan tiket sendiri; tidak memberi akses balik ke utama. Hubungan pendamping wajib berasal dari reservasi tersimpan, bukan parameter browser. Tiket pendamping tidak berlaku tidak disertakan. Tidak menampilkan NIK, status disabilitas atau jawaban privat pada hasil. Mengetahui NIK utama pada kondisi ini membuka kedua tiket/QR sesuai instruksi pengguna. Race pack dan photo booth menggunakan QR masing-masing secara terpisah; memindai utama tidak otomatis memproses pendamping. Jawaban disabilitas terenkripsi dan tidak muncul pada tiket, QR, display, lookup publik atau ekspor peserta. Tiket/pengajuan lama tanpa hubungan tetap berlaku sebagai satu peserta.


## Revisi 6 November 2026 — Surat wali untuk peserta belum 17 tahun

Usia dihitung otomatis dari tanggal lahir pada hari acara 12 Desember 2026, termasuk peserta yang tepat berulang tahun ke-17 hari itu (tidak wajib surat). Umum, Undangan dan pendamping dinilai masing-masing; peserta belum 17 tahun wajib unggah surat persetujuan orang tua/wali yang ditandatangani, PDF/JPG/PNG maksimal 5 MB. Isian tampil otomatis setelah tanggal lahir, dengan contoh surat cetak dan nama berkas pada ringkasan. Mengubah tanggal lahir ke usia dewasa menyembunyikan lampiran tanpa mereset data lainnya. Tidak meminta KTP/KK.

Server menghitung ulang usia dan memvalidasi isi MIME/ekstensi/ukuran sebelum mengklaim pengajuan. Pendamping anak memerlukan lampiran sendiri; gagal salah satu membatalkan seluruh paket. Surat diunggah pada pengiriman akhir, bukan saat memilih berkas; file gagal/retry dibuang, orphan proses mati dibersihkan harian setelah 24 jam. File dan metadata terenkripsi serta privat, dapat diunduh hanya admin aktif dari detail Validasi atau Peserta dengan audit. File tidak terbuka lewat NIK/Cek Tiket/QR/scanner/daftar/Excel; ekspor tetap satu Sheet1/29 kolom. Pengajuan dan tiket lama dipertahankan tanpa kewajiban retroaktif. Isi/tanda tangan surat diperiksa admin lewat alur Valid/Tolak yang sudah ada; tidak ada validasi tanda tangan otomatis. Contoh surat awal bukan aturan usia minimum baru. Masa retensi surat mengikuti pengajuan sampai panitia menetapkan kebijakan.


## Default Informasi Acara dan FAQ — 9 November 2026

Data publik yang tersimpan saat ini dijadikan default instalasi/reset baru melalui `config/event_defaults.php`: 10 FAQ dengan naskah asli panitia, 9 ukuran XS–5XL, durasi reservasi Umum 3 menit, jadwal race pack Umum 10 Desember dan Undangan 9 Desember 2026 di Dome Bale Rame, serta pengumuman/kontak kosong. Semua tetap dapat diedit melalui admin. Migrasi 000021 hanya mengganti baseline historis yang seluruh isinya masih utuh; perubahan panitia termasuk FAQ yang sengaja dikosongkan tidak ditimpa. Tidak memasukkan akun, batch, kuota atau data peserta. Expiry reservasi yang sudah berjalan tetap mengikuti snapshot asal.


## Domain resmi — 9 November 2026

Pengguna memilih https://hakordiabedasrun.bandungkab.go.id menggantikan domain noeronlabs.cloud untuk aplikasi publik. Hosting tetap VPS Hostinger/Coolify, resource dan database yang sama. Domain tidak di-hardcode ke aplikasi; APP_URL dan TURNSTILE_HOSTNAME ditetapkan pada environment production. Prosedur DNS/routing/TLS/redirect transisi tercatat pada DEPLOYMENT.md; perubahan server belum diterapkan oleh agen.


## Tiket minimalis dan gambar unduhan — 10 November 2026

Keputusan pengguna 10 November 2026. Kartu tiket menggunakan desain sporty minimalis dengan latar terang, logo resmi, teks hijau, BIB menonjol, aksen kuning tipis dan pemisah sederhana. Batch ditampilkan dalam satu baris informasi. Jadwal tanggal/lokasi memakai kalimat ringkas Race pack collection akan dilaksanakan pada tanggal … di … bila data panitia mengikuti format tanggal dan tempat. Teks dengan jam atau instruksi khusus ditampilkan utuh. Nama, kategori, batch, QR, informasi race pack sesuai jalur dan hari acara tampil pada satu gambar PNG dari server. Tampilan tiket langsung dan Cek Tiket utama/pendamping memakai gambar tersebut. Tombol unduh menyalin piksel gambar yang sudah termuat pada resolusi aslinya melalui Canvas agar hasil visual mengikuti kartu yang dilihat. Metadata teks tetap tersedia bagi pembaca layar.
