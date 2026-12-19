@extends('layouts.app')
@section('title', 'Impor Soal — AI Smart Exam')
@section('content')
<a class="back-link" href="{{ route('dashboard') }}">← Dashboard</a>
<section class="panel import-panel">
    <div class="import-icon" aria-hidden="true">⇧</div>
    <div class="import-copy"><span class="eyebrow">PERSONAL QUESTION BANK</span><h2>Impor kumpulan soal</h2><p>Unggah dokumen untuk mengubahnya menjadi draft soal. Kamu tetap memeriksa dan mengedit hasilnya sebelum menyimpan.</p></div>
    <form method="POST" action="{{ route('imports.preview') }}" enctype="multipart/form-data" id="import-form">
        @csrf
        <label class="dropzone" id="dropzone" for="question-file">
            <span class="dropzone-mark">＋</span><strong id="file-name">Pilih atau jatuhkan file di sini</strong><span class="muted">PDF, Word (.docx), TXT, Markdown (.md), atau JSON · Maksimal 15 MB</span>
            <input id="question-file" type="file" name="file" accept=".pdf,.docx,.txt,.md,.markdown,.json,application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document,application/json,text/markdown,text/plain" required>
        </label>
        <div class="import-footer"><span class="hint">PDF harus berisi teks yang dapat diseleksi. PDF hasil scan dan gambar/diagram belum didukung. DOCX membaca teks paragraf/tabel; gambar tidak diekstrak.</span><button class="btn primary" type="submit">Baca dan tinjau soal →</button></div>
    </form>
</section>
<div class="import-notes">
    <article class="note-card"><span class="note-number">01</span><div><strong>PDF & Word</strong><p>Ekstraksi teks lokal. Scan/gambar tidak dibaca.</p></div></article>
    <article class="note-card"><span class="note-number">02</span><div><strong>TXT & Markdown</strong><p>Gunakan nomor soal dan label opsi A–H yang konsisten.</p></div></article>
    <article class="note-card"><span class="note-number">03</span><div><strong>JSON terstruktur</strong><p>Validasi nomor, jenis soal, opsi, dan kunci.</p></div></article>
</div>
@endsection
@push('scripts')
<script>
(() => { const input=document.getElementById('question-file'), zone=document.getElementById('dropzone'), name=document.getElementById('file-name'); if(!input||!zone)return; const show=()=>{name.textContent=input.files?.[0]?.name||'Pilih atau jatuhkan file di sini';zone.classList.toggle('has-file',!!input.files?.length)};input.addEventListener('change',show);['dragenter','dragover'].forEach(e=>zone.addEventListener(e,ev=>{ev.preventDefault();zone.classList.add('is-dragging')}));['dragleave','drop'].forEach(e=>zone.addEventListener(e,ev=>{ev.preventDefault();zone.classList.remove('is-dragging')}));zone.addEventListener('drop',ev=>{if(ev.dataTransfer?.files?.length){input.files=ev.dataTransfer.files;show()}}); })();
</script>
@endpush
