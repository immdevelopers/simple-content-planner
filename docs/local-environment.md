# Environment planner yang aktif

Aplikasi memakai alur Ringkasan → Brand → workspace / editor konten, dengan Kalender lintas brand dan tab Pengaturan akun. Semua akun aktif melihat workspace yang sama. Tindakan tulis mengikuti peran Super Admin, Copywriter, Cam-Edit, atau Uploader. My Drive menyediakan folder brand dan paket materi siap publish; lihat [panduan My Drive](my-drive.md) untuk alur Cam-Edit → Uploader dan matriks akses Drive. Modul Ruang Produksi, joblist, dan approval terpisah tetap tidak aktif.

## Akun dan hak akses

### Alur kerja tim

Di lingkungan uji, jalankan migrasi lalu set `TEAM_WORKFLOW_ENABLED=true`. Image Docker produksi mengaktifkan mode tim melalui variabel container. Konfigurasi tersebut menampilkan My Space serta memberlakukan akses per peran dan penugasan. Simpan cadangan database dan storage bersama, verifikasi akses media privat, dan kelola akun personel melalui Pengaturan. Image produksi menjalankan Laravel scheduler bersama server web. Pengingat diperiksa setiap menit, dengan kunci database bersama saat beberapa container produksi berjalan. Pada instalasi di luar Docker, jalankan Laravel scheduler setiap menit. Lonceng memperbarui notifikasi akun tiap empat detik saat halaman aktif, dan membuka notifikasi akan menandainya dibaca. Perintah Artisan `team:remind` dapat dipakai untuk memeriksa pengingat.

Planner lama dan paket Drive dipertahankan oleh migrasi. Iboy dapat memilih **My Space → Perlu ditinjau** untuk menugaskan planner tanpa PIC atau memilih paket lama sebagai paket aktif. Paket lama yang telah siap dan masih valid dapat diteruskan dengan menetapkan Uploader. Sebelum mengubah konfigurasi pada instalasi yang sudah menjalankan mode tim, gunakan mode pemeliharaan dan pastikan prosedur pemulihan database, berkas, dan aturan akses sudah diuji.

Tab Pengaturan menyediakan akun dan peran. Super Admin dapat menambah anggota dengan email login, password awal, peran, dan status aktif; mengedit akun; serta mengganti password. Mengosongkan password pada edit mempertahankan password lama. Akun dinonaktifkan tanpa menghapus brand atau planner. Tidak ada registrasi publik atau pengiriman kredensial otomatis.

| Aksi | Super Admin | Copywriter | Cam-Edit | Uploader |
| --- | --- | --- | --- | --- |
| Lihat Ringkasan, My Space, dan Kalender global | Ya | Ya | Ya | Ya |
| Lihat detail brief, media planner, dan PDF | Semua | Tugas sendiri | Brief yang diterima | Tidak |
| Buat brief dan edit draf | Ya | Draf yang ditugaskan | Tidak | Tidak |
| Siapkan paket dan serahkan materi | Ya | Tidak | Tugas sendiri | Tidak |
| Buka My Drive dan unduh paket siap publish | Ya | Tidak | Tidak | Ya |
| Konfirmasi platform tayang | Ya | Tidak | Tidak | Tugas sendiri |
| Hapus planner; buat / edit / hapus brand | Ya | Tidak | Tidak | Tidak |
| Tambah / edit / aktifkan akun, peran, password | Ya | Tidak | Tidak | Tidak |

Perubahan email, password, peran, atau status mencabut sesi database dan remember-token akun terkait. Perubahan email/password sendiri meminta login kembali. Minimal satu Super Admin aktif harus tersedia; perubahan peran/status diri sendiri dilakukan oleh Super Admin lain. Migrasi memberi peran Super Admin kepada akun aktif utama yang sudah ada; akun baru tanpa peran eksplisit mendapat Cam-Edit. Seeder mempertahankan akun yang sudah ada. Password baru/reset minimal 10 karakter, berisi huruf dan angka, dengan batas panjang yang aman bagi hashing.

## Menjalankan server

Lockfile saat ini membutuhkan PHP 8.4.1+ dengan PDO SQLite, GD, fileinfo, DOM dan mbstring (ekstensi atau polyfill Composer); dependensi Composer; Node/npm untuk build frontend. Workspace ini memakai PHP 8.4.28 lokal di `../work/runtime/php/php.exe`. Periksa kecocokan server tujuan memakai `composer check-platform-reqs`.

`.env` harus memakai `APP_ENV=local`, `DB_CONNECTION=sqlite`, `DB_DATABASE` ke file SQLite, `APP_URL=http://127.0.0.1:8000`, dan `APP_TIMEZONE=Asia/Jakarta`. Konfigurasi media aktif menggunakan disk `public`; pertahankan APP_KEY dan file database yang sudah ada.

```powershell
./scripts/start-local.ps1 -Build
./scripts/stop-local.ps1
```

Script memeriksa konfigurasi lokal, menjalankan migrasi yang belum diterapkan, mengompilasi frontend bila diminta, lalu membuka server di 127.0.0.1:8000. Tidak menjalankan worker modul tambahan. Log berada di `storage/logs/local-server*.log`.

## Kontrol UI dan backend

| Kontrol | Implementasi aktif |
| --- | --- |
| Login, logout, lupa/reset password | Session autentikasi, validasi, pembatasan percobaan login, token reset dan transport email Laravel |
| Tambah / edit / hapus brand | Database; khusus Super Admin |
| Logo brand | Upload JPG/PNG/WebP maksimal 2 MB, optimasi gambar, penyimpanan, penggantian dan penghapusan logo |
| Kalender dan agenda | Data jadwal dari database, seluruh brand di workspace bersama, pencarian, filter brand/status, perpindahan bulan, mini kalender bulan berikutnya |
| Popup detail kalender | Endpoint detail berotorisasi; kalender tetap terbuka; script dibersihkan sebelum ditampilkan |
| Hari libur | Konfigurasi libur nasional 2026–2027; tahun tanpa data diberi keterangan pada UI |
| Editor konten | Simpan / ubah / hapus jadwal, headline, tipe, platform, rich text, catatan, link dokumen |
| Tambah tipe konten | Katalog tipe disimpan per brand, bukan pilihan sementara di browser |
| Media konten | Maksimal 12 gambar, masing-masing 5 MB; validasi, optimasi, urutan, mempertahankan atau menghapus media lama, rollback jika upload gagal |
| Status dibuat | Perubahan status tersimpan dan dipakai ringkasan serta filter kalender |
| Timeline dan Feed | Dua tampilan untuk data konten yang sama; filter bulan, tipe, status |
| Preview / unduh media / PDF | Autentikasi akun aktif, streaming file, penyusunan PDF melalui Dompdf lokal |
| Pengaturan / manajemen akun | Super Admin menambah/mengedit akun, peran, password dan status aktif; anggota lain melihat identitas serta hak aksesnya |
| Dark / Light dan tab | Persistensi tema di browser; tab dan filter memakai URL agar keadaan bisa dibuka ulang |

Pengiriman email reset mengikuti konfigurasi `MAIL_MAILER`. Di environment lokal dengan `MAIL_MAILER=log`, tautan reset ditulis ke `storage/logs/laravel.log`; pengiriman ke inbox memerlukan SMTP / mail provider. Tidak ada UI pengiriman email yang dianggap sudah terkirim tanpa transport yang dikonfigurasi.

## Verifikasi dan data

```powershell
php artisan test --compact
npm run test:ui
npm run build
```

Tes memakai database dan media terisolasi. Cadangkan database serta folder media bersama-sama. Migrasi modul tambahan yang sudah pernah diterapkan dipertahankan sebagai riwayat schema, tetapi tidak memiliki route/controller/worker aktif. Tidak dilakukan rollback/drop tabel atau penghapusan brand dan konten saat mengembalikan aplikasi ke alur semula.

Pemeriksaan integritas environment tanpa mengubah data:

```powershell
php scripts/check-local.php
```

Penghapusan brand/konten dan penggantian media mencatat file yang harus dibersihkan dalam transaksi database yang sama. File baru dihapus setelah transaksi berhasil. Kegagalan storage disimpan pada `media_deletions` agar dapat dicoba ulang; UI memberi keterangan bila masih ada file tertunda. Percobaan ulang dijalankan setelah perubahan/penghapusan berikutnya, saat startup lewat script lokal, atau dengan `php artisan media:cleanup`. Untuk server hosting yang terus hidup, jalankan command tersebut melalui cron secara berkala. Tidak memerlukan modul Ruang Produksi atau worker modul tersebut.

QA juga memeriksa pemulihan form setelah validasi gagal: mode edit tetap mengarah ke record yang sama, rich text dan platform dipertahankan, media tersimpan tetap tersedia, dan form tambah dibuka dalam keadaan baru. File upload baru perlu dipilih ulang setelah halaman dimuat ulang. Batas tanggal mengikuti kalender aplikasi: 1 Januari 2000 sampai 31 Desember 2100.

Form status selesai mengirim nilai tujuan `is_made` secara eksplisit agar konfirmasi ulang dari Cam-Edit lain tidak membalik status. Nilai platform formulir dinormalisasi menjadi boolean saat disimpan; editor tetap membaca nilai lama `"0"`/`"1"` dengan benar. Request JSON dari akun nonaktif mendapatkan HTTP 403, sedangkan navigasi biasa diarahkan ke login.
