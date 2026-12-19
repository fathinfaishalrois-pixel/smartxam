# Hybrid Essay Auto-Correction + Automatic Import (Local)

## Ringkasan

Fitur ini menambahkan penilaian essay lokal berbasis rubrik, pencocokan frasa, sinonim yang dikonfigurasi, normalisasi teks, dan toleransi typo terbatas. Tidak ada API atau layanan AI eksternal.

Mesin ini bukan model bahasa dan tidak memahami semua variasi semantik. Kualitas penilaian bergantung pada kunci referensi dan rubrik yang diperiksa pemilik soal.

## Impor essay otomatis

1. Buka menu impor dan unggah PDF berbasis teks, JSON, DOCX, TXT, atau Markdown sesuai dukungan parser project.
2. Parser mengenali soal essay dan mencari kunci jawaban, kata kunci, sinonim, rubrik, serta pembahasan.
3. Jika JSON menyediakan `reference_answer` atau `expected_answer`, informasi tersebut disimpan sebagai jawaban referensi. Metadata juga dapat diletakkan di dalam `essay_config`.
4. Untuk teks/PDF/DOCX/Markdown, label yang dikenali meliputi `Kunci Jawaban Essay:`, `Jawaban Referensi:`, `Reference Answer:`, `Kata Kunci:`, `Sinonim:`, `Rubrik:`, dan `Pembahasan:`. Bagian `KUNCI JAWABAN` di akhir dokumen juga dapat berisi jawaban essay bernomor.
5. Jika jawaban referensi tersedia tetapi kata kunci tidak tersedia, parser membuat saran kata kunci sederhana dari token jawaban dan satu rubrik awal berbobot 100. Saran tersebut ditandai perlu ditinjau di preview.
6. Jika jawaban referensi tidak ditemukan, sistem tidak mengarangnya. Soal dapat disimpan, tetapi tidak akan mendapat nilai otomatis sampai konfigurasi dilengkapi.
7. Pada preview, periksa kunci referensi, kata kunci, sinonim, dan rubrik. Rubrik aktif harus memiliki total bobot tepat 100.
8. Setelah disimpan ke Bank Soal, konfigurasi digunakan untuk penilaian sesi ujian berikutnya.

### Contoh JSON

```json
{
  "title": "Paket Essay",
  "questions": [
    {
      "number": 1,
      "type": "essay",
      "content": "Jelaskan fungsi jantung pada manusia.",
      "reference_answer": "Jantung memompa darah ke seluruh tubuh.",
      "keywords": ["jantung", "memompa darah", "seluruh tubuh"],
      "synonyms": {
        "memompa darah": ["mengalirkan darah"]
      },
      "rubric": [
        {"name": "Fungsi organ", "weight": 40, "keywords": ["jantung", "fungsi organ"]},
        {"name": "Proses", "weight": 35, "keywords": ["memompa darah"]},
        {"name": "Tujuan", "weight": 25, "keywords": ["seluruh tubuh"]}
      ]
    }
  ]
}
```

### Contoh format teks

```text
1. Jelaskan fungsi jantung.
Kunci Jawaban Essay:
Jantung memompa darah ke seluruh tubuh.
Kata Kunci: jantung, memompa darah, seluruh tubuh
Sinonim: memompa darah=mengalirkan darah
Rubrik:
Fungsi organ|40|jantung, fungsi organ
Proses|35|memompa darah
Tujuan|25|seluruh tubuh
Pembahasan:
Jantung merupakan organ pemompa darah.
```

## Mengatur soal essay secara manual

1. Buka **Bank Soal**.
2. Pilih paket soal lalu edit soal bertipe **Esai**.
3. Isi bagian **Pengaturan koreksi essay otomatis**.
4. Isi rubrik dengan format satu kriteria per baris:

   `Nama kriteria|Bobot|frasa yang dicari, frasa alternatif`

   Total bobot harus tepat 100.
5. Sinonim ditulis satu per baris dengan format:

   `istilah utama=alternatif 1, alternatif 2`

6. Simpan soal. Jawaban essay akan dievaluasi ketika ujian dikumpulkan.

## Normalisasi

- Kapitalisasi dan spasi berlebih dinormalisasi.
- Tanda baca umum diperlakukan sebagai pemisah; titik di tengah kata seperti `ja.ntung` dihapus.
- Desimal seperti `2,5` / `2.5` dan token yang mengandung angka tidak diubah oleh fuzzy matching.
- Kata negasi tidak dihapus.
- Typo satu karakter dan pola digit-ke-huruf yang umum hanya ditoleransi jika kata hasil koreksi cocok dengan kosakata yang dikonfigurasi.
- Contoh `fungs1` dapat dipetakan menjadi `fungsi` jika `fungsi` ada dalam kosakata rubrik.

## Hasil

- `auto_graded`: rubrik valid dan skor dihitung otomatis.
- `needs_review`: rubrik tidak tersedia/valid; jawaban tidak diberi nilai otomatis.
- `manually_graded`: pemilik akun menyimpan nilai manual.

Nilai otomatis tetap disimpan terpisah dari nilai manual. Nilai manual menjadi nilai akhir yang ditampilkan. Nilai essay diringkas terpisah dari nilai pilihan ganda yang sudah ada.

## Migrasi

Jalankan dari folder project:

```bash
php artisan migrate
```

## Catatan

- Konfigurasi essay disimpan sebagai snapshot bersama jawaban saat ujian dikumpulkan.
- Mengubah soal setelahnya tidak mengubah evaluasi historis.
- Jawaban kosong mendapat nilai 0.
- Kunci referensi dan rubrik tidak dikirim ke halaman ruang ujian.
- PDF scan/gambar belum didukung tanpa OCR.
- Ini adalah penilaian berbasis aturan lokal, bukan AI generatif.
