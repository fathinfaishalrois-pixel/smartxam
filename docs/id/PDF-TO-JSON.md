# Panduan PDF → JSON siap impor — Bahasa Indonesia

Panduan ini menggunakan AI Chat eksternal sebagai alat bantu konversi. AI Smart Exam sendiri tidak memerlukan API AI untuk proses ini.

## Alur singkat

1. Unggah PDF ke AI Chat yang mendukung pembacaan dokumen.
2. Salin prompt di bawah.
3. Minta AI membaca seluruh halaman, bukan hanya cuplikan.
4. Periksa laporan ekstraksi dan soal yang ditandai.
5. Simpan JSON sebagai file `.json`.
6. Unggah file melalui menu impor AI Smart Exam, periksa preview, lalu simpan.

## Prompt siap salin

```text
Tugas: konversi dokumen soal yang saya unggah menjadi JSON yang kompatibel dengan AI Smart Exam.

ATURAN WAJIB:
1. Baca seluruh halaman dokumen terlebih dahulu.
2. Ekstrak semua soal sesuai urutan dan nomor aslinya.
3. Pisahkan teks pertanyaan dari opsi jawaban A sampai H.
4. Identifikasi tipe soal: multiple_choice atau essay.
5. Ambil kunci jawaban hanya jika benar-benar ditemukan dalam dokumen.
6. Ambil pembahasan hanya jika tersedia di dokumen.
7. Untuk essay, ekstrak jawaban referensi, kata kunci, sinonim, dan rubrik hanya jika tersedia.
8. Jangan mengarang soal, opsi, kunci, jawaban referensi, pembahasan, atau isi rubrik.
9. Jika ada bagian tidak terbaca, terpotong, ambigu, atau bertentangan, pertahankan informasi yang dapat dibaca dan tandai nomor soal tersebut untuk diperiksa.
10. Pertahankan rumus, simbol, satuan, istilah, bahasa, dan makna asli sejauh dapat dibaca.
11. Jangan menghapus soal hanya karena formatnya tidak konsisten.
12. Jangan menaruh Markdown atau komentar di dalam JSON.

FORMAT:
{
  "title": "Nama paket",
  "subject": null,
  "questions": [
    {
      "number": 1,
      "type": "multiple_choice",
      "content": "Teks pertanyaan",
      "options": [
        {"key": "A", "content": "Opsi A"},
        {"key": "B", "content": "Opsi B"}
      ],
      "correct_option": "B",
      "explanation": ""
    },
    {
      "number": 2,
      "type": "essay",
      "content": "Teks pertanyaan essay",
      "explanation": ""
    }
  ]
}

Sesuaikan struktur dengan format yang diterima QuestionImportService pada repository AI Smart Exam. Jangan mengarang field tambahan. Untuk essay, sertakan konfigurasi essay hanya bila sesuai skema parser.

SEBELUM MEMBERIKAN FILE:
- Validasi bahwa JSON dapat diparsing.
- Pastikan setiap soal memiliki nomor unik, tipe, dan content.
- Pastikan setiap soal pilihan ganda memiliki minimal dua opsi.
- Pastikan correct_option cocok dengan salah satu label opsi atau null/kosong jika kunci tidak tersedia.
- Pastikan seluruh soal yang ditemukan tercantum.
- Buat laporan terpisah berisi jumlah soal, jumlah pilihan ganda, jumlah essay, kunci yang ditemukan, dan daftar nomor yang perlu diperiksa.
- Buat file .json yang dapat diunduh.
```

## Pemeriksaan manusia tetap diperlukan

- Cocokkan jumlah soal di PDF dengan jumlah di JSON.
- Periksa opsi yang mungkin terpotong atau berpindah baris.
- Periksa tabel kunci jawaban di bagian akhir dokumen.
- Jangan memakai jawaban tebakan AI sebagai kunci resmi tanpa verifikasi.
- PDF hasil scan/foto memerlukan kemampuan OCR dari AI Chat. Hasil OCR tetap harus diperiksa.
- Tabel, diagram, gambar, dan rumus matematika harus diperiksa terhadap dokumen asli.

## Impor ke AI Smart Exam

1. Login ke AI Smart Exam.
2. Buka menu impor soal.
3. Pilih file JSON hasil konversi.
4. Periksa semua soal dan kunci pada halaman preview.
5. Perbaiki bagian yang salah atau belum lengkap.
6. Simpan paket soal.
