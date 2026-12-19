# AI Smart Exam

**Aplikasi bank soal dan latihan ujian pribadi berbasis Laravel.**

[English](README.en.md) · [Panduan instalasi](docs/id/INSTALLATION.md) · [PDF ke JSON](docs/id/PDF-TO-JSON.md) · [Format impor](docs/IMPORT_FORMAT_SUPPORT.md)

AI Smart Exam membantu pengguna mengelola paket soal, mengerjakan latihan, melihat hasil, dan menilai jawaban pilihan ganda maupun essay. Aplikasi ini dirancang untuk penggunaan pribadi dan berjalan pada lingkungan Laravel lokal.

> Status: proyek open-source. Periksa bagian [Batasan dan catatan](#batasan-dan-catatan) sebelum mengandalkan hasil penilaian otomatis.

## Fitur

- Bank soal dan paket soal pribadi.
- Impor soal melalui JSON, PDF berbasis teks, DOCX, TXT, dan Markdown (tergantung dukungan ekstensi/alat lokal).
- Preview dan pemeriksaan soal sebelum disimpan.
- Soal pilihan ganda dengan opsi A–H dan kunci jawaban.
- Soal essay dengan konfigurasi jawaban referensi, kata kunci, sinonim, dan rubrik.
- Penilaian pilihan ganda otomatis.
- Penilaian essay hybrid berbasis aturan lokal dan pemeriksaan manual bila diperlukan.
- Sesi latihan dengan timer dan halaman hasil.
- Tema terang dan gelap.

## Prasyarat

- PHP **8.3 atau lebih baru**.
- Composer 2.
- SQLite dan ekstensi PHP `pdo_sqlite`.
- Ekstensi PHP umum Laravel: `ctype`, `curl`, `dom`, `fileinfo`, `filter`, `hash`, `mbstring`, `openssl`, `pcntl` (opsional di Windows), `pcre`, `pdo`, `session`, `tokenizer`, dan `xml`.
- Ekstensi `zip` untuk membaca DOCX.
- Node.js dan npm untuk membangun aset frontend (gunakan Node.js 22 LTS yang kompatibel dengan Vite 8).
- Untuk ekstraksi PDF, pasang Poppler (`pdftotext`) dan pastikan perintah tersedia di `PATH`, atau sediakan `smalot/pdfparser` melalui Composer.

## Instalasi cepat

Panduan lengkap untuk Windows/Laragon, Linux, dan macOS ada di [docs/id/INSTALLATION.md](docs/id/INSTALLATION.md).

```bash
git clone https://github.com/fathinfaishalrois-pixel/smartxam.git
cd smartxam
composer install
```

Salin `.env.example` menjadi `.env`, lalu buat file SQLite kosong di `database/database.sqlite`. Setelah itu:

```bash
php artisan key:generate
php artisan migrate
npm install
npm run build
php artisan optimize:clear
php artisan serve
```

Buka `http://127.0.0.1:8000`, buat akun lokal, lalu masuk ke aplikasi. Perintah clone di atas sudah mengarah ke repository resmi `fathinfaishalrois-pixel/smartxam`.

## Mengubah PDF menjadi soal siap impor

AI Smart Exam tidak memanggil layanan AI eksternal untuk mengonversi dokumen. Gunakan AI Chat yang dapat membaca PDF sebagai langkah terpisah:

1. Unggah PDF ke AI Chat.
2. Gunakan prompt pada [Panduan PDF ke JSON](docs/id/PDF-TO-JSON.md).
3. Minta AI mengekstrak seluruh pertanyaan, opsi A–H, kunci jawaban dan pembahasan yang memang tersedia.
4. Periksa laporan soal yang tidak terbaca, nomor yang hilang, dan kunci yang bertentangan.
5. Simpan hasil sebagai file `.json` valid.
6. Di AI Smart Exam, buka menu impor, unggah JSON, periksa preview, lalu simpan paket.

**Jangan menganggap jawaban tebakan AI sebagai kunci resmi.** Jika PDF tidak memuat kunci jawaban, biarkan kunci kosong atau tandai sebagai usulan yang harus diverifikasi. PDF hasil scan yang hanya berisi gambar memerlukan OCR dari alat AI eksternal; parser lokal aplikasi tidak menyediakan OCR.

## Format impor

Format kanonis harus mengikuti implementasi `QuestionImportService` yang ada di repository. Contoh ringkas:

```json
{
  "title": "Latihan Biologi",
  "subject": "Biologi",
  "questions": [
    {
      "number": 1,
      "type": "multiple_choice",
      "content": "Apa fungsi utama jantung?",
      "options": [
        {"key": "A", "content": "Mencerna makanan"},
        {"key": "B", "content": "Memompa darah"},
        {"key": "C", "content": "Menghasilkan oksigen"},
        {"key": "D", "content": "Menyaring makanan"}
      ],
      "correct_option": "B",
      "explanation": "Jantung memompa darah ke seluruh tubuh."
    },
    {
      "number": 2,
      "type": "essay",
      "content": "Jelaskan fungsi utama jantung.",
      "explanation": ""
    }
  ]
}
```

Untuk essay, konfigurasi penilaian seperti jawaban referensi, kata kunci, sinonim, dan rubrik dapat disertakan sesuai skema yang diterima parser. Lihat [docs/IMPORT_FORMAT_SUPPORT.md](docs/IMPORT_FORMAT_SUPPORT.md) dan contoh parser di `app/Services/Import/QuestionImportService.php`. Jangan menambahkan field berdasarkan contoh di internet tanpa memeriksa validasi aktual aplikasi.

## Batasan dan catatan

- Penilaian essay hybrid adalah pencocokan berbasis aturan (normalisasi teks, kata kunci/sinonim, dan rubrik), bukan pemahaman semantik setara manusia atau LLM.
- Hasil otomatis dapat memerlukan pemeriksaan manual. Gunakan rubrik yang jelas dan uji dengan variasi jawaban.
- Akurasi ekstraksi bergantung pada tata letak dan kualitas PDF/DOCX/TXT/Markdown sumber.
- PDF scan/gambar tidak diekstrak dengan OCR oleh aplikasi.
- Rumus, tabel, diagram, dan gambar mungkin memerlukan pemeriksaan manual.
- Ini aplikasi latihan pribadi; jangan mengunggah data sensitif atau materi yang tidak memiliki hak untuk digunakan.

## Pengujian

```bash
php artisan test
```

Pengujian membutuhkan ekstensi PHP dan database SQLite yang sesuai. Jika tes gagal karena ekstensi PHP tidak tersedia, aktifkan ekstensi yang disebutkan pada prasyarat lalu jalankan ulang.

## Keamanan dan privasi

Jangan commit `.env`, kunci aplikasi, database lokal, file impor pengguna, log, session, cache, atau kredensial. `.gitignore` pada repository mengecualikan file lokal umum, tetapi periksa `git status` sebelum setiap push.

Jika menemukan kerentanan, jangan publikasikan detail eksploitasi. Laporkan secara bertanggung jawab melalui GitHub Security Advisories atau kontak maintainer.

## Kontribusi

Pull request dan issue dipersilakan. Untuk perubahan besar, buka issue terlebih dahulu agar ruang lingkup dan kompatibilitas bisa dibahas. Jangan sertakan data pribadi, database lokal, atau file rahasia pada kontribusi.

## Lisensi

Dirilis di bawah [MIT License](LICENSE).
