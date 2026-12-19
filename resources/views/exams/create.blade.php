@extends('layouts.app')
@section('title', 'Buat Sesi Latihan — AI Smart Exam')
@section('content')
<a class="back-link" href="{{ route('question-sets.show', $questionSet) }}">← Kembali ke paket soal</a>
<section class="panel narrow">
    <span class="eyebrow">BUILD A PRACTICE SESSION</span><h1>Buat sesi latihan</h1>
    <p class="muted">Paket soal: <strong>{{ $questionSet->title }}</strong></p>
    <div class="note-card"><div><strong>{{ $questionSet->questions->count() }} soal tersedia</strong><p>Pastikan kunci jawaban pilihan ganda sudah lengkap sebelum memulai.</p></div></div>
    <form method="POST" action="{{ route('exams.store', $questionSet) }}">
        @csrf
        <label>Nama sesi<input type="text" name="title" value="{{ old('title', 'Latihan — ' . $questionSet->title) }}" maxlength="190" required></label>
        <label>Durasi (menit)<input type="number" name="duration_minutes" min="1" max="300" value="{{ old('duration_minutes', 60) }}" required></label>
        <button class="btn primary full" type="submit">Buat dan mulai latihan →</button>
    </form>
</section>
@endsection
