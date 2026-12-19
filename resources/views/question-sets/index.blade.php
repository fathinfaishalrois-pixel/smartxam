@extends('layouts.app')
@section('title', 'Bank Soal — AI Smart Exam')
@section('content')
<section class="page-head"><div><span class="eyebrow">YOUR QUESTION LIBRARY</span><h1>Bank soal</h1><p>Semua kumpulan soal pribadi yang sudah kamu impor.</p></div><a class="btn primary" href="{{ route('imports.create') }}">＋ Impor soal</a></section>
<section class="panel">
    @forelse($sets as $set)
        <a class="set-item" href="{{ route('question-sets.show', $set) }}"><div><strong>{{ $set->title }}</strong><small>{{ $set->subject ?: 'Tanpa mata pelajaran' }} · {{ $set->created_at->format('d M Y') }}</small></div><span>{{ $set->questions_count }} soal →</span></a>
    @empty
        <div class="note-card"><span class="note-symbol">✦</span><div><strong>Bank soal masih kosong</strong><p>Impor PDF, Markdown, atau JSON untuk membuat paket soal pertamamu.</p><a href="{{ route('imports.create') }}">Mulai impor →</a></div></div>
    @endforelse
</section>
@endsection
