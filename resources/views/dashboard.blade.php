@extends('layouts.app')
@section('title', 'Dashboard — AI Smart Exam')
@section('content')
<section class="hero">
    <div><span class="eyebrow">PERSONAL LEARNING SPACE</span><h1>Ruang belajarmu.</h1><p>Kelola kumpulan soal, susun sesi latihan, lalu pantau progres dari satu tempat.</p></div>
    <a class="btn primary" href="{{ route('imports.create') }}">＋ Impor soal</a>
</section>
<div class="stats">
    <article class="stat"><span class="muted tiny">BANK SOAL</span><strong>{{ $setsCount }}</strong><p class="muted tiny">Kumpulan soal tersimpan</p></article>
    <article class="stat"><span class="muted tiny">SESI UJIAN</span><strong>{{ $examsCount }}</strong><p class="muted tiny">Sesi latihan yang dibuat</p></article>
    <article class="stat"><span class="muted tiny">PERCOBAAN</span><strong>{{ $attemptsCount }}</strong><p class="muted tiny">Riwayat pengerjaan</p></article>
</div>
<div class="page-head"><div><span class="eyebrow">MULAI BELAJAR</span><h2>Apa yang ingin kamu lakukan?</h2></div></div>
<div class="stats">
    <a class="note-card" href="{{ route('imports.create') }}"><span class="note-number">01</span><div><strong>Impor kumpulan soal</strong><p>Masukkan PDF, Markdown, atau JSON dan tinjau hasilnya sebelum disimpan.</p></div></a>
    <a class="note-card" href="{{ route('question-sets.index') }}"><span class="note-number">02</span><div><strong>Buka bank soal</strong><p>Lihat paket soal dan lengkapi kunci jawaban pilihan ganda.</p></div></a>
</div>
<section class="panel">
    <div class="question-head"><div><span class="eyebrow">AKTIVITAS TERBARU</span><h2>Riwayat pengerjaan</h2></div><a href="{{ route('question-sets.index') }}">Lihat bank soal →</a></div>
    @forelse($recentAttempts as $attempt)
        <a class="set-item" href="{{ $attempt->submitted_at ? route('attempts.result', $attempt) : ($attempt->exam ? route('exams.start', $attempt->exam) : route('dashboard')) }}">
            <div><strong>{{ $attempt->exam?->title ?? 'Sesi ujian' }}</strong><small>{{ $attempt->submitted_at ? $attempt->submitted_at->format('d M Y · H:i') : 'Belum dikumpulkan · Lanjutkan sesi' }}</small></div>
            <span>{{ $attempt->submitted_at ? (is_null($attempt->score) ? 'Perlu penilaian' : number_format($attempt->score, 2, ',', '.') . '/100') : 'Berlangsung' }} →</span>
        </a>
    @empty
        <p class="muted">Belum ada riwayat. Impor soal pertamamu untuk mulai berlatih.</p>
    @endforelse
</section>
@endsection
