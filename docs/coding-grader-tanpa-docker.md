# Penilaian Coding tanpa Docker

OOPy menyediakan dua driver resmi untuk Latihan Coding 1 dan 2. `docker` adalah default dan memakai gateway yang sudah ada. `static` memeriksa struktur sumber di Laravel dengan PHP. Administrator memilih driver melalui `CODING_GRADER_DRIVER`. Konfigurasi yang tidak dikenal atau gateway Docker yang gagal menghasilkan HTTP 503 tanpa menyimpan percobaan.

## Alur penilaian

1. Submit mengirim snapshot semua file dari editor ke route Latihan Coding yang sudah ada. Pada mode `static`, akun yang masuk dapat mengirim snapshot begitu Monaco siap. Run Code dan Submit untuk tamu tetap memakai Pyodide di browser.
2. Request memvalidasi nama dan jumlah file persis seperti katalog, UTF-8, isi nonkosong, dan batas total 30.000 karakter serta 60.000 byte. Route memerlukan login, CSRF, dan membatasi enam permintaan per menit. Identitas akun dan latihan berasal dari sesi dan route. Payload hanya boleh berisi `files`.
3. `PythonSubset` membentuk struktur sintaks dari teks. Komentar diabaikan dan isi string diperlakukan sebagai literal. Laravel memeriksa struktur setiap file dan menggunakan daftar indikator dari katalog.
4. `StaticCodingGraderService` menghitung poin dari pemeriksaan yang terbukti. Controller menyimpan snapshot asli, status, skor, waktu, dan ringkasan pemeriksaan ke `exercise_submissions`. Pada driver statis, field `output` berisi ringkasan tersebut. Output program tetap tersedia lewat Run Code.
5. Dashboard, Admin, CSV, persyaratan sertifikat, dan transkrip membaca hasil resmi melalui jalur yang sudah ada. Nilai terbaik tetap dihitung dari histori kedua driver. Percobaan yang gagal sesudah lulus tidak mencabut progres.

## Rubrik dan cakupan

Kedua latihan memakai enam indikator wajib masing-masing 15 poin dan satu tambahan presentasi 10 poin. Kelulusan memerlukan seluruh indikator wajib, dengan skor minimal 90. Starter code, soal, kunci latihan, dan rubrik Docker mengikuti katalog yang sama seperti sebelumnya.

| Latihan | Bukti yang dicari parser |
| --- | --- |
| 1. SensorAir | Constructor menerima dua argumen. Nilai dari setiap argumen mengalir ke atribut instance yang tepat. Method membaca `self.ph` saat dipanggil. Pemeriksa meninjau titik 6.5 dan 8.5, interval di antaranya, dan interval di luarnya. |
| 2. Ekosistem Rawa | Pada ketiga file, periksa deklarasi kelas, impor dan alias, pewarisan, asal nilai atribut, pemanggilan `super().__init__()`, hasil method induk, serta overriding yang membaca tinggi air terbaru di bawah, tepat pada, dan di atas 80. |
| Presentasi | Untuk program utama sederhana, pemeriksa melacak asal objek contoh, pemanggilan method pada objek itu, dan teks yang dapat disimpulkan dari `print()`. |

`StatusProof` membagi domain angka yang dibandingkan menjadi interval terbuka dan titik batas memakai ambang rubrik dan literal angka dari method. Setiap interval memiliki hasil yang sama untuk perbandingan yang didukung. Analisis mengikuti alur `return` pada semua interval dan titik, termasuk rentang sempit yang bisa terlewat jika hanya memeriksa contoh pH atau tinggi air tertentu. Isolasi antarobjek berasal dari assignment atribut instance yang dapat ditelusuri ke parameter masing-masing.

Variasi yang didukung mencakup spasi, indentasi konsisten, nama parameter dan variabel lokal, alias import, perbandingan berantai atau terbalik, `if/elif/else`, ekspresi kondisional, serta `and`, `or`, dan `not`. Teks status menerima variasi kapitalisasi dan whitespace. Program utama dapat memakai pernyataan sederhana, fungsi `main()`, dan penjaga `if __name__ == "__main__"`. Presentasi mendukung `print()` dengan argumen sederhana, penggabungan string, dan f-string satu baris dengan penggantian variabel, atribut, atau method tanpa argumen.

Cakupannya terbatas pada Python dasar tersebut. Bentuk seperti loop, decorator, anotasi tipe, argumen default atau kata kunci, akses dinamis, dan fungsi pembantu umum dapat menghasilkan status gagal atau error meskipun valid saat dijalankan di Python. Metode statis membuktikan indikator yang didukung dari sumber, dengan cakupan berbeda dari pengujian runtime Docker. Poin parsial diberikan untuk bukti yang ditemukan. Indikator wajib yang tidak terbukti menggagalkan percobaan. Jika sintaks tidak terbaca atau program utama berisi operasi yang tidak dapat diverifikasi saat indikator inti terpenuhi, percobaan berstatus `error` dan mendapat skor 0.

## Batas pemrosesan dan keamanan

- Batas parser per file mencakup 2.048 token, 96 token per baris logis, serta kedalaman 12 tingkat untuk tanda kurung, indentasi, dan rantai `elif`. Analisis status memakai maksimal 24 batas angka per method. Analisis presentasi berhenti jika teks hasil inferensi melampaui 4.096 byte.
- Pemeriksa membaca sumber dari request dan memakai nama file tetap dari katalog. Impor dianalisis sebagai ikatan nama antarmodul yang dikirimkan. Mode statis memerlukan PHP saja dan bekerja tanpa proses Python, shell, akses sistem file berdasarkan source, atau koneksi grader.
- Feedback resmi berasal dari label rubrik dan pesan parser. Panel menampilkannya sebagai teks. Kode dan output tersimpan pada percobaan milik akun yang masuk. Halaman Admin dan CSV menampilkan status serta nilai, dengan kode sumber tersimpan di riwayat percobaan.

## Konfigurasi localhost

1. Pada lingkungan lokal atau staging yang ingin diuji, tetapkan `CODING_GRADER_DRIVER=static` di `.env` privat OOPy. Gunakan database yang sesuai dengan lingkungan itu. Instalasi OOPy yang sudah memiliki kedua latihan dapat langsung dipakai tanpa migrasi tambahan.
2. Dari root proyek, jalankan `php artisan config:clear` jika konfigurasi dicache. Mulai ulang proses aplikasi yang menyimpan konfigurasi dalam memori, lalu muat ulang halaman latihan.
3. Masuk, buka kedua latihan, dan lakukan pemeriksaan manual di bawah.

Untuk kembali ke Docker, tetapkan `CODING_GRADER_DRIVER=docker` atau hapus pengaturan driver untuk memakai default. Pastikan URL privat dan token sudah dikonfigurasi lalu bersihkan cache konfigurasi. Gunakan prosedur gateway yang sudah ada pada [panduan Coding](coding.md).

## Konfigurasi InfinityFree

1. Gunakan instalasi OOPy yang sudah berjalan. Untuk menyiapkan staging, periksa versi PHP dan ekstensi terhadap `composer.json`, siapkan `vendor` serta aset frontend di mesin lokal, lalu unggah melalui alur hosting yang sudah dipakai. Sertakan `services/coding-grader/checks.py` dari repo karena katalog membundel file itu untuk checker Pyodide.
2. Pada `.env` privat hosting, tetapkan `CODING_GRADER_DRIVER=static` dan gunakan konfigurasi produksi OOPy yang sudah berlaku. Pertahankan APP_KEY dan koneksi database yang ada.
3. Jika hosting memiliki file cache konfigurasi Laravel lama, bersihkan `bootstrap/cache/config.php` melalui pengelola file hosting. Pertahankan aturan `.htaccess` repo yang mengarahkan permintaan ke `public` dan melindungi file internal. Verifikasi dari browser bahwa URL `/.env`, `/config/coding.php`, dan `/storage/logs/laravel.log` ditolak.
4. Lakukan Submit pada kedua latihan melalui akun uji. Periksa status skor di Dashboard sebelum mengaktifkan mode ini untuk peserta. Monaco dan Pyodide tetap memakai aset browser yang sudah dikonfigurasi. [Panduan Laravel dari InfinityFree](https://forum.infinityfree.com/t/how-to-install-a-laravel-site-on-infinityfree/118578)

## Rollback

Untuk rollback konfigurasi, kembalikan driver ke `docker`, gunakan gateway yang sebelumnya aktif, lalu bersihkan cache konfigurasi. Semua submission yang sudah tersimpan tetap tercatat.

Untuk rollback kode, gunakan salinan rilis terdahulu sesuai proses rilis OOPy. Commit acuan sebelum perubahan adalah `5b6c2126e4bf43d91e46fddcf31dd18b36a9f55d` pada branch `fitur/coding-grader-tanpa-docker`. Pertahankan database, file konfigurasi privat, dan APP_KEY. Skema `exercise_submissions` tetap kompatibel, sehingga rollback tidak memerlukan perubahan data atau migrasi.

## Verifikasi

PHPUnit memakai SQLite in-memory. Baseline diambil sebelum edit dari working tree bersih. Hasil akhir dibandingkan berdasarkan nama lengkap tes yang gagal.

| Pengujian | Hasil |
| --- | --- |
| Baseline Laravel | 385 tes, 53 gagal, 332 lulus. |
| Laravel setelah perubahan | 407 tes, 53 gagal, 354 lulus. Daftar kegagalan sama persis dengan baseline. |
| Suite fokus Coding dan laporan Admin | 67 lulus, 800 asersi. |
| Tes baru driver statis | 22 lulus. Mencakup jawaban acuan, variasi, parsial, input palsu, sintaks, batas parser, ketiga file, akun, CSRF, rate limit, penyimpanan, Dashboard, Admin, CSV, sertifikat, dan alih driver. |
| JavaScript | 24 lulus. Mencakup checker Coding, Live Coding, materi, bank soal, dan latihan Evaluasi Akhir. |
| Python | Grader, 27 lulus dan 4 dilewati. Evaluasi Akhir, 3 lulus. Daemon Docker tidak aktif di lingkungan ini. Kontrak HTTP driver Docker juga diuji lewat fixture Laravel. |
| Browser lokal | Submit kedua latihan, pengiriman tiga file dari tab aktif `rawa.py`, feedback, dan Dashboard lulus pada server Laravel dengan SQLite terpisah. Uji memakai pengganti Monaco karena CDN tidak dapat dijangkau, dengan Pyodide diblokir untuk menguji Submit tanpa runtime browser. |
| Format dan sintaks | Laravel Pint, pemeriksaan sintaks JavaScript, dan `git diff --check` lulus. |

Suite Laravel mencakup autentikasi, materi, kuis, Evaluasi Akhir, Live Coding, Dashboard, Admin, sertifikasi, dan pembayaran. Kegagalan baseline berada pada sebagian tes Dashboard, kuis, materi, database pembelajaran, dan Admin. Contohnya tes yang mengharapkan lima soal pada kuis berisi sepuluh soal, serta tes yang mengharapkan 50 baris pada bank berisi 55. Verifikasi InfinityFree dan browser dengan aset CDN lengkap perlu dilakukan pada staging.

### Pemeriksaan manual

1. Masuk sebagai peserta dan buka Latihan 1. Masukkan solusi acuan, pilih Run Code, lalu Submit. Periksa output program di panel output dan tujuh hasil resmi di panel penilaian. Solusi acuan lengkap mendapat 100.
2. Jadikan batas pH eksklusif dan Submit kembali. Periksa bahwa indikator batas gagal, percobaan mendapat skor parsial, dan nilai terbaik serta status selesai tetap tampil.
3. Isi ketiga file Latihan 2 dari [fixture multi-file](../tests/Fixtures/coding-multifile.json). Pilih tab `rawa.py`, lalu Submit. Setelah memperoleh 100, ubah ambang pada file itu menjadi `> 80`. Beralih ke `main.py` dan Submit ulang. Verifikasi feedback overriding dari file yang tidak aktif.
4. Buka Dashboard, laporan Admin, ekspor CSV, dan halaman sertifikasi. Periksa nilai terbaik, riwayat percobaan, serta dua latihan tercatat selesai. Ulangi dari akun lain untuk memeriksa pemisahan progres.
5. Pada staging, alihkan driver ke Docker dan verifikasi bahwa gateway menerima Submit. Alihkan kembali ke static dan muat ulang halaman untuk memastikan riwayat kedua driver tetap ada.

## File yang berubah

| File | Perubahan |
| --- | --- |
| `.env.example`, `config/coding.php`, `app/Services/Coding/CodingGraderService.php` | Konfigurasi dan pemilihan driver. |
| `app/Services/Coding/StaticCodingGraderService.php` | Integrasi katalog, rubrik, skor, dan feedback statis. |
| `app/Services/Coding/PythonSubset.php`, `StatusProof.php`, `ExampleProof.php` | Tokenisasi, parsing, analisis alur status, dan inferensi program contoh. |
| `app/Http/Controllers/Coding/CodingController.php`, `resources/views/coding/show.blade.php`, `public/js/live-code/live-code-instance.js` | Penjelasan mode statis dan Submit resmi tanpa menunggu Pyodide. |
| `phpunit.xml`, `tests/Unit/StaticCodingProofTest.php`, `tests/Feature/StaticCodingTest.php`, `tests/Fixtures/coding-sensor.py` | Driver default suite dan pengujian statis baru. |
| `docs/coding-grader-tanpa-docker.md` | Panduan aktivasi, verifikasi, dan rollback. |
