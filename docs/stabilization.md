# Stabilisasi Content Planner

## Perilaku kerja

1. Copywriter menyimpan draf dari Timeline atau tautan edit di My Space. Editor mengirim versi yang dibuka. Jika versi berubah di tab lain, salin perubahan dari form yang tetap terbuka sebelum memuat ulang. Tombol Batal saat berganti konten membuka kembali draf yang sedang diedit. Pilihan file baru perlu diulang setelah reload.
2. Super Admin memilih paket lama yang akan dipakai sebelum Copywriter mengirim brief. Jika tugas lama sudah berjalan dan belum punya paket aktif, gunakan Penugasan dan tenggat untuk memilihnya. Paket ready lama harus memenuhi kelengkapan dan memiliki Uploader aktif. Jika produksi belum selesai, paket kembali ke Draft dengan file dan caption yang sama agar alur produksi tetap berjalan. Paket dengan aset bermasalah dapat ditinjau melalui Upload Konten → Paket lama.
3. Jam kalender memakai WIB. Tenggat otomatis mengikuti H−2 untuk brief dan H−1 untuk produksi. Jika jam belum tersedia, perhitungan memakai 23.59 WIB. Nilai lama dan manual dipertahankan. Saat jadwal dimajukan melewati tenggat itu, periksa lalu konfirmasi nilai yang ingin dipertahankan. Kosongkan field tenggat dalam penugasan untuk kembali ke aturan otomatis.
4. Simpan caption, periksa media, lalu tekan Serahkan ke Uploader. Jika file, urutan, label, thumbnail atau caption berubah di tab lain, muat ulang paket dan tinjau perubahan sebelum menyerahkan kembali. Hanya satu revisi yang dipublikasikan ke My Drive. Konfirmasi Instagram dan TikTok tetap terpisah.
5. Buka **Brand → workspace → Arsip jadwal** sebagai Super Admin untuk memulihkan jadwal. Arsip menghentikan tugas aktif, pengingat dan konfirmasi platform. Paket, file, caption, catatan tayang, serta riwayat tetap terkait. Jadwal tanpa riwayat dan paket dapat dihapus sesuai konfirmasi. Brand yang menyimpan jadwal terlindungi perlu dipertahankan. Masa retensi dan kewenangan hapus permanen memerlukan keputusan pemilik data.

## Upgrade dan pemulihan

Migrasi `2026_12_14_000001` menambah sumber tenggat, revisi materi, digest upload, penanda arsip, dan jadwal retry pembersihan. Data lama mendapat nilai revisi awal satu, sedangkan sumber tenggat lama tetap belum ditentukan. Instalasi kosong memakai query dengan skema saat masing-masing migrasi dijalankan.

1. Siapkan database staging yang terpisah. Salin backup database dan snapshot My Drive privat dari titik yang sama bersama media planner lokal atau snapshot object store staging. Catat waktu backup, versi aplikasi, dan daftar volume. Simpan konfigurasi dan kunci yang diperlukan melalui mekanisme rahasia organisasi.
2. Saat memulihkan cadangan, hentikan penulis dan scheduler staging. Pulihkan database, `storage/app/drive`, dan media planner ke tujuan staging yang sudah diverifikasi. Cocokkan jumlah planner, paket, catatan tayang dan beberapa checksum berkas serta ZIP.
3. Jalankan migrasi maju dengan image kandidat. Cek login, kesehatan HTTP dan aset. Alihkan upstream, kemudian pindahkan kunci scheduler ke kandidat. Konfirmasi slot dari log dan jalankan smoke test di bawah.
4. Rollback upstream dan slot scheduler mengembalikan aplikasi. Kolom tambahan tetap ada. Rilis sebelum stabilisasi belum memahami arsip. Jika versi itu perlu dipakai setelah ada data arsip, tahan akses tulis sampai dipilih pemulihan snapshot yang konsisten atau perbaikan maju. Pemulihan snapshot dapat membuang perubahan yang dibuat setelah backup.

Docker produksi memakai direktori status scheduler bersama di bawah direktori state deploy. Kandidat menunggu penanda slot aktif untuk membuka akses aplikasi dan memulai scheduler. Selama menunggu, `/up`, login GET, dan aset statis tersedia untuk pemeriksaan. Permintaan aplikasi lainnya menerima HTTP 503 singkat dengan `Retry-After`. Pemindahan penanda dan eksekusi scheduler memakai `flock` yang sama. Kunci Laravel di database tetap membatasi pelaksanaan tiap tugas per periode.

Saat beralih dari image lama yang menjalankan `schedule:work` tanpa penanda, hentikan penerimaan job baru dan tunggu job yang sedang berjalan setelah pemeriksaan upstream kandidat. Setelah container lama berhenti, buka akses kandidat dengan memindahkan penanda. Kegagalan sebelum perpindahan penanda dapat memulihkan upstream lama. Sesudah penanda berpindah, alihkan pemulihan ke versi yang kompatibel dengan skema dan data terbaru. Versi lama bisa membaca jadwal yang sudah diarsipkan sebagai aktif dan memproses media sebelum tenggat retry. Jika origin dan penanda tidak cocok, tahan trafik aplikasi dengan pemeliharaan sampai slot kompatibel pulih. Cadangan lama dipulihkan ke lingkungan terpisah untuk pemeriksaan dan rekonsiliasi perubahan setelah waktu cadangan.

## Penyimpanan Drive

Permintaan upload browser hingga 4 MiB mengirim token tetap untuk percobaan yang sama. Percobaan yang sudah dikonfirmasi dapat diulang sebagai aksi unggah baru dengan token baru. Untuk file lebih besar, pilih ulang file identik setelah reload agar bagian yang diterima bisa dipakai kembali. Setelah koneksi gagal, simpan perubahan caption sebelum menyerahkan materi.

Letakkan folder potongan, file final, ZIP, dan kunci volume di satu filesystem lokal privat yang sama dan tersedia bagi semua worker. Perakitan membutuhkan ruang sebesar file yang sedang dirakit di samping bagian yang telah tersimpan. Pemindahan hasil rakitan ke file final memakai rename pada volume yang sama. ZIP memerlukan ruang sebesar isi paket dan overhead arsip. Pengecekan ruang menyisakan penyangga 100 MiB. Kapasitas buffer HTTP dan direktori sementara PHP tetap harus dipantau pada lapisan server. Batas file tetap 512 MiB, 2 GiB per paket, dan 50 file.

`php artisan media:cleanup` memproses antrean terjadwal. Metadata file dan catatan cleanup disimpan bersama. Jika perangkat penyimpanan gagal, perintah menampilkan item tersisa dan jumlah yang perlu ditinjau setelah delapan percobaan. Periksa baris `media_deletions` berdasarkan `attempts` dan `retry_at` sebelum tindakan operator. Upload yang gagal membersihkan hanya objek baru dari transaksi itu. Penjadwal juga menangani potongan upload kedaluwarsa.

## QA lokal

Gunakan PHP 8.4.1+ dengan GD, PDO SQLite, fileinfo, DOM dan ZIP. Build Docker dan CI memakai Node 22 dengan batas bawah 22.12. PHPUnit memakai SQLite in-memory dan akun sintetis. Browser QA membuat database, direktori file dan kunci sesi tersendiri, lalu membersihkannya setelah tes.

```bash
composer check-platform-reqs
php artisan test --compact
npm ci
npm run test:ui
npm run build
npx playwright install chromium
npm run test:browser
git diff --check
docker build --target tests .
docker build --target frontend-tests .
docker build --target browser-tests .
docker build --target production -t scp-ci:production .
bash tests/smoke/production.sh scp-ci:production
docker run --rm -i --network none --entrypoint bash scp-ci:production -s < tests/smoke/scheduler-slots.sh
```

Pada Windows, `SCP_BROWSER_PHP` dan `SCP_BROWSER_CHROMIUM` dapat menunjuk ke PHP serta Chrome lokal yang sudah tersedia. Suite browser membuka empat sesi terpisah. Untuk mencoba sendiri, pakai instalasi Laravel lokal dengan database dan media baru, aktifkan `TEAM_WORKFLOW_ENABLED=true`, buat empat akun melalui Pengaturan, lalu jalankan brief → revisi → produksi → Upload Konten → My Drive → konfirmasi dua platform. Pakai jadwal dan media sintetis untuk memeriksa retry dan pemulihan arsip.

Benchmark `php tests/benchmark/calendar-date.php` menggunakan 100.000 baris dan 100 brand sintetis, memeriksa ID serta urutan yang identik, lalu mengambil median dari 11 pengukuran. Untuk MySQL, arahkan `SCP_BENCHMARK_DSN`, `SCP_BENCHMARK_USER`, dan `SCP_BENCHMARK_PASSWORD` ke database uji `scp_audit_benchmark`. Pengukuran kueri ini tidak mencakup rendering atau jaringan.

Smoke test tambahan `tests/smoke/mysql-upload.php` memerlukan database MySQL kosong bernama `scp_audit_workflow`. Jalankan dalam container QA tanpa mount data pengguna. `tests/smoke/drive-quota.php` memakai SQLite `/tmp/scp-quota.sqlite` dan mount `--tmpfs /tmp/scp-quota:rw,size=1300m,mode=1777`. Kedua script dijalankan dengan PHP dari image lokal `scp-ci:production` dan `APP_KEY` sementara. Script kuota mengirim byte sintetis, menguji dua unggahan 512 MiB bersamaan dengan ZIP, lalu memeriksa retry dan checksum.

## Verifikasi sebelum rilis

`tests/release/checkpoint.mjs` merekonstruksi working tree di direktori baru di luar repo. Checkpoint berisi arsip basis, file basis yang dikecualikan oleh `export-ignore`, patch biner, file baru dan manifest SHA-256. Skrip Bash harus memakai LF agar entrypoint Linux dapat dijalankan. Bangun kandidat dari `source` dan gunakan nilai `hash` dalam `checkpoint.json` sebagai label image.

```bash
node tests/release/checkpoint.mjs ../work/checkpoint-rilis
docker build --target production -t scp-qa:candidate ../work/checkpoint-rilis/source
node tests/release/local-release.mjs scp-qa:baseline scp-qa:candidate scp-qa:successor ../work/qa-alih-rilis
node tests/benchmark/compare-release.mjs scp-qa:baseline scp-qa:candidate ../work/qa-benchmark.jsonl
```

Gunakan image basis dari `1ed52c94f36b7c282aa9e2d1e4c6fbff4ad164af`. Image lanjutan dapat dibangun dari kandidat dengan penanda versi baru untuk menguji perpindahan antara dua slot yang dikelola. Di Windows, atur `SCP_LAB_BASH` ke Git Bash. Lab membuat MySQL, volume, jaringan dan Nginx sendiri dengan port loopback acak. Pengukuran penjadwal memakai command Laravel yang sebenarnya. Jadwal cleanup dipercepat menjadi per menit di lab, dan satu job diperlambat untuk memeriksa shutdown. Simpan `evidence.jsonl`, `trace.jsonl` dan `traffic.json` bersama identitas image. Lab menggunakan storage lokal sintetis. Staging masih perlu menguji storage objek, waktu reload proxy, serta prosedur backup dan rekonsiliasi dengan konfigurasi staging.

Benchmark render memakai 4.000 jadwal, satu request pada satu waktu, SQLite in-memory, satu fitur aktif per container, satu sampel dingin dan empat pemanasan per proses. Tiga putaran bergantian mengukur setidaknya 100 request hangat per versi. Hasil mencatat p50, p95, waktu SQL dan Blade, ukuran HTML, pemakaian memori dan sidik jari urutan jadwal. Suite Chromium menguji Drive → Kalender → kembali, filter, pemulihan posisi gulir, dan polling ke Laravel dengan 20 sesi autentikasi. Status tab terlihat atau tersembunyi dikendalikan di Chromium headless agar dua skenario dapat diulang.

### Hasil lab 14 Desember 2026

- Gagal cek sebelum migrasi, gagal cek setelah migrasi, salah konfigurasi Nginx, dan gagal probe setelah reload mempertahankan atau memulihkan A. Dalam promosi berikutnya, permintaan lama selesai di A dan B menangani dua siklus pengingat dan cleanup. Dengan jeda job lama yang diinjeksi, permintaan aplikasi menerima HTTP 503 selama sekitar 10,7 detik.
- Setelah B aktif, pengarsipan dan pembuatan pengingat dikunci dengan urutan planner yang sama untuk mencegah deadlock MySQL. Penghapusan brand menghapus paket sebelum kaskade folder agar tautan foreign key valid. C menyelesaikan pengingat yang sedang berlangsung sebelum restart dan menangani job berikutnya. Lab tidak menemukan job sintetis yang hilang atau dimulai dua kali dalam satu menit.
- Restore MySQL dan volume ke lingkungan baru memerlukan 26,4 detik. ID, arsip, caption, riwayat publikasi, urutan file, SHA-256, ZIP dan izin unduh empat peran cocok. Upload 4 MiB yang tertunda selesai di lingkungan hasil restore. Percobaan menjalankan A pada salinan menunjukkan A kembali mengingatkan jadwal arsip dan menghapus media sebelum waktunya. Pemulihan sumber harus tetap memakai rilis yang kompatibel.
- Identitas dan urutan kalender sama selama pengukuran. Waktu p95 berubah menurut putaran, sementara My Drive konsisten lebih cepat. Hasil pengukuran dingin, SQL, Blade, HTML dan memori tersedia pada JSONL benchmark. Pada staging, verifikasi ukuran body proxy minimal 5 MiB untuk potongan upload 4 MiB dan konfigurasi storage objek yang sebenarnya.
