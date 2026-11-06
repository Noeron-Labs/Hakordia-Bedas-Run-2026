# Pelaporan keamanan

Laporkan kerentanan melalui kanal privat kepada pengelola repository Noeron Labs. Jika tersedia pada tab Security, gunakan **Report a vulnerability**. Jika belum tersedia, hubungi pengelola melalui kanal privat yang sudah disepakati; jangan membuat issue publik berisi rincian sensitif.

Sertakan versi/commit, langkah reproduksi dengan data sintetis, dampak, serta bukti yang telah disamarkan. Jangan mengirim NIK, kontak peserta, alamat, data kesehatan, surat wali, token tiket/QR/Undangan/display, dump database atau kredensial.

`.env`, kunci enkripsi/HMAC dan volume privat dikelola di luar Git. Jika kredensial terekspos, segera hubungi pengelola untuk pencabutan/rotasi dan penanganan riwayat; menghapus file dari commit terbaru tidak menghapus salinan dalam riwayat. Rotasi APP_KEY/NIK_HMAC_KEY memerlukan rencana pemulihan data, bukan penggantian spontan.

Perbaikan diprioritaskan pada kode `main`; belum ada jaminan SLA atau dukungan banyak versi. Jangan menguji serangan pada production atau data peserta sungguhan.
