# Panduan Impor Dokumen Soal

## Format yang diterima

| Format | Dukungan | Batasan |
|---|---|---|
| JSON | Parser terstruktur | Wajib mengikuti skema di bawah; maksimal 500 soal dan 8 opsi per soal. |
| TXT | Parser teks | Gunakan nomor soal dan label opsi yang konsisten. UTF-8 disarankan. |
| Markdown (`.md`, `.markdown`) | Parser CommonMark | Heading `SOAL 1` / `QUESTION 1` atau nomor soal tingkat atas. |
| DOCX | Ekstraksi teks Word | Memerlukan ekstensi PHP `zip` dan `dom`; membaca paragraf dan teks tabel, bukan gambar/diagram. |
| PDF berbasis teks | Ekstraksi teks | Memerlukan `smalot/pdfparser` atau Poppler `pdftotext` di PATH. PDF scan/gambar memerlukan OCR dan belum didukung. |

Batas unggahan adalah 15 MB. File `.doc` lama, XLS/XLSX, PPT/PPTX, ODT, dan gambar belum didukung.

## Format teks yang disarankan

```text
1. Pertanyaan pertama?
A. Pilihan A
B. Pilihan B
C. Pilihan C
Kunci Jawaban: B
Pembahasan: Penjelasan jawaban.

2. Pertanyaan kedua?
A. Pilihan A
B. Pilihan B

KUNCI JAWABAN
1. B
2. A
```

Penanda `QUESTION 1` / `SOAL 1` juga dapat dipakai. Label pilihan A sampai H diterima. Baris lanjutan setelah opsi akan tetap menjadi bagian opsi tersebut. Baris bernomor di dalam paragraf tidak otomatis dianggap soal baru; pemisahan nomor soal tetap perlu diperiksa pada preview.

## Skema JSON kanonis

```json
{
  "title": "Latihan Matematika",
  "subject": "Matematika",
  "questions": [
    {
      "number": 1,
      "type": "multiple_choice",
      "content": "Hitung $2 + 3$.",
      "options": [
        { "key": "A", "content": "4" },
        { "key": "B", "content": "5" }
      ],
      "correct_option": "B",
      "explanation": "Hasil penjumlahan adalah 5."
    }
  ]
}
```

Untuk esai, gunakan `"type": "essay"` dan `"options": []`. Kunci pilihan ganda dapat dikosongkan jika belum diketahui; preview akan menandai soal tersebut untuk diperiksa. Rumus berbentuk teks/LaTeX seperti `$x^2$` dipertahankan sebagai teks, tetapi rendering matematika khusus belum termasuk dalam parser ini. Gambar rumus dan diagram tidak diekstrak.

## Aturan validasi

- Nomor harus bilangan bulat positif dan tidak boleh duplikat.
- Pilihan harus menggunakan label unik A–H dan berisi teks.
- Pilihan ganda harus memiliki sedikitnya dua opsi.
- Kunci harus cocok dengan salah satu label opsi.
- Setiap hasil tetap harus diperiksa pada halaman preview sebelum disimpan.
- Bila dokumen memiliki kolom, tabel kompleks, header/footer, atau tata letak multi-kolom, hasil ekstraksi bisa berbeda dari urutan visual sumber.

## Prasyarat lokal

- DOCX: pastikan `zip` dan `dom` muncul saat menjalankan `php -m`. Pada Laragon/Windows, aktifkan `extension=zip` dan ekstensi XML (`extension=xml`) pada `php.ini` yang benar, lalu restart Apache/PHP.
- PDF: instal Poppler dan pastikan `pdftotext` tersedia di PATH, atau pasang paket `smalot/pdfparser` melalui Composer pada lingkungan aplikasi.
- TXT/Markdown/JSON: tidak memerlukan layanan eksternal.


## Contoh metadata essay

Parser menerima metadata essay pada properti tingkat soal atau di dalam `essay_config`. Contoh berikut memakai bentuk tingkat soal:

```json
{
  "number": 2,
  "type": "essay",
  "content": "Jelaskan fungsi utama jantung.",
  "reference_answer": "Jantung memompa darah ke seluruh tubuh.",
  "keywords": ["jantung", "memompa darah", "seluruh tubuh"],
  "synonyms": {
    "memompa darah": ["mengalirkan darah"]
  },
  "rubric": [
    {
      "name": "Menjelaskan fungsi jantung",
      "weight": 100,
      "keywords": ["jantung", "memompa darah"]
    }
  ],
  "explanation": ""
}
```

Catatan penting:
- Nama properti rubrik adalah `name`, bukan `criterion`.
- `weight` harus berupa angka positif dan total seluruh bobot rubrik harus 100.
- Setiap kriteria rubrik harus memiliki array `keywords` yang tidak kosong.
- Jika jawaban referensi atau rubrik tidak ada, preview akan menandai soal essay untuk diperiksa.
- Jangan membuat jawaban referensi atau rubrik seolah-olah berasal dari dokumen jika sebenarnya tidak tersedia.
