@extends('layouts.app')
@section('title', 'Hasil Latihan — AI Smart Exam')
@section('content')
<a class="back-link" href="{{ route('dashboard') }}">← Dashboard</a>
<section class="result-hero">
    <span class="eyebrow">SESSION COMPLETED</span><h1>{{ $attempt->exam->title }}</h1>
    @if(!is_null($attempt->score))<div class="score">{{ number_format($attempt->score, 2, ',', '.') }}<small> / 100</small></div><p>{{ $attempt->correct_count }} jawaban benar dari {{ $attempt->graded_count }} soal pilihan ganda yang dinilai otomatis.</p>
    @else<div class="score">—</div><p>Belum ada soal pilihan ganda yang dapat dinilai otomatis.</p>@endif
    <p style="margin-top:12px">Dikumpulkan {{ $attempt->submitted_at?->format('d M Y · H:i') ?? '—' }}</p>
</section>
<section class="stats">
    <article class="stat"><span class="muted tiny">BENAR PILIHAN GANDA</span><strong>{{ $attempt->correct_count }}</strong></article>
    <article class="stat"><span class="muted tiny">DINILAI PILIHAN GANDA</span><strong>{{ $attempt->graded_count }}</strong></article>
    <article class="stat"><span class="muted tiny">RATA-RATA NILAI ESSAY</span><strong>{{ is_null($essayAverage) ? '—' : number_format($essayAverage, 2, ',', '.') }}</strong></article>
</section>
@if($essayNeedsReview > 0)
    <div class="alert"><strong>{{ $essayNeedsReview }} jawaban essay perlu tinjauan manual.</strong> Jawaban tersebut belum dimasukkan ke rata-rata essay otomatis.</div>
@endif
<section class="panel"><h2>Tinjau jawaban</h2>
    @foreach($attempt->answers as $answer)
        @php
            $snapshot = $answer->question_snapshot ?? [];
            $questionType = $snapshot['type'] ?? $answer->question?->type;
            $questionNumber = $snapshot['number'] ?? $answer->question?->number;
            $questionContent = $snapshot['content'] ?? $answer->question?->content;
            $correctKey = $snapshot['correct_option'] ?? $answer->question?->answerKey?->correct_option;
            $snapshotOptions = $snapshot['options'] ?? $answer->question?->options?->map(fn($o)=>['key'=>$o->key,'content'=>$o->content])->all() ?? [];
            $correctOption = collect($snapshotOptions)->first(fn($o)=>strtoupper($o['key'])===strtoupper((string)$correctKey));
            $explanation = $snapshot['explanation'] ?? $answer->question?->explanation;
        @endphp
        <article class="question-preview"><strong>Soal {{ $questionNumber ?? '—' }} <span class="pill {{ is_null($answer->is_correct) ? 'neutral' : ($answer->is_correct ? 'ok' : 'bad') }}">{{ is_null($answer->is_correct) ? ($questionType === 'multiple_choice' ? 'Belum ada kunci' : 'Esai / belum dinilai') : ($answer->is_correct ? 'Benar' : 'Belum tepat') }}</span></strong>
            <p>{{ $questionContent ?? 'Konten soal tidak tersedia.' }}</p>
            <p class="muted tiny">Jawabanmu: {{ $answer->answer !== null && $answer->answer !== '' ? $answer->answer : 'Tidak dijawab' }}</p>
            @if($questionType === 'multiple_choice')
                @if($correctKey)
                    <p class="muted tiny">Kunci jawaban: {{ strtoupper($correctKey) }}{{ $correctOption ? ' — ' . $correctOption['content'] : '' }}</p>
                @else
                    <p class="muted tiny">Kunci jawaban belum ditentukan untuk soal ini.</p>
                @endif
            @endif
            @if($questionType === 'essay')
                <div class="essay-result">
                    <p><strong>Hasil koreksi essay:</strong>
                        @if($answer->essay_status === 'manually_graded')
                            <span class="pill ok">Dinilai manual</span>
                        @elseif($answer->essay_status === 'auto_graded')
                            <span class="pill ok">Dinilai otomatis</span>
                        @elseif($answer->essay_status === 'needs_review')
                            <span class="pill neutral">Perlu tinjauan manual</span>
                        @else
                            <span class="pill neutral">Belum dikonfigurasi</span>
                        @endif
                    </p>
                    @if(!is_null($answer->essay_manual_score ?? $answer->essay_score))
                        <p><strong>Nilai essay: {{ number_format((float) ($answer->essay_manual_score ?? $answer->essay_score), 2, ',', '.') }}/100</strong></p>
                    @endif
                    @if($answer->essay_manual_feedback || $answer->essay_feedback)
                        <p class="muted tiny">{{ $answer->essay_manual_feedback ?? $answer->essay_feedback }}</p>
                    @endif
                    @if(is_array($answer->essay_evaluation['details'] ?? null))
                        @foreach($answer->essay_evaluation['details'] as $detail)
                            <p class="muted tiny">{{ $detail['criterion'] ?? 'Kriteria' }}: {{ number_format((float) ($detail['score'] ?? 0), 2, ',', '.') }}/{{ number_format((float) ($detail['weight'] ?? 0), 2, ',', '.') }}</p>
                        @endforeach
                    @endif
                    <form method="POST" action="{{ route('attempt-answers.essay-review', $answer) }}" class="form-stack" style="margin-top:12px">
                        @csrf
                        <label>Nilai akhir / koreksi manual (0–100)
                            <input type="number" name="essay_manual_score" min="0" max="100" step="0.01" required value="{{ old('essay_manual_score', $answer->essay_manual_score ?? $answer->essay_score ?? '') }}">
                        </label>
                        <label>Catatan pemeriksaan manual
                            <textarea name="essay_manual_feedback" rows="2" maxlength="5000">{{ old('essay_manual_feedback', $answer->essay_manual_feedback ?? '') }}</textarea>
                        </label>
                        <button class="btn secondary" type="submit">Simpan nilai manual</button>
                    </form>
                </div>
            @endif
            @if($explanation)<p class="muted tiny"><strong>Pembahasan:</strong> {{ $explanation }}</p>@endif
        </article>
    @endforeach
</section>
<a class="btn primary" href="{{ route('question-sets.index') }}">Kembali ke bank soal</a>
@endsection
