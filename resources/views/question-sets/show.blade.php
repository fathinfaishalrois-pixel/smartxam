@extends('layouts.app')
@section('title', $questionSet->title . ' — AI Smart Exam')
@section('content')
<a class="back-link" href="{{ route('question-sets.index') }}">← Bank soal</a>
<section class="hero question-set-hero">
    <div class="question-set-title">
        <span class="eyebrow">QUESTION SET</span>
        <h1>{{ $questionSet->title }}</h1>
        <p>{{ $questionSet->subject ?: 'Tanpa mata pelajaran' }} · {{ $questionSet->questions->count() }} soal · Dibuat {{ $questionSet->created_at->format('d M Y') }}</p>
    </div>
    <a class="btn primary question-set-start" href="{{ route('exams.create', $questionSet) }}">Buat sesi latihan <span aria-hidden="true">→</span></a>
</section>
@if(session('success'))<div class="alert success">{{ session('success') }}</div>@endif
@if($errors->any())<div class="alert error"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
@php
    $multipleChoiceQuestions = $questionSet->questions->where('type', 'multiple_choice');
    $filledAnswerKeys = $multipleChoiceQuestions->filter(fn ($question) => filled($question->answerKey?->correct_option))->count();
@endphp
<section class="panel answer-key-panel" id="answer-key-panel">
    <div class="question-head answer-key-heading">
        <div class="answer-key-copy">
            <h2>Kunci jawaban pilihan ganda</h2>
            <p class="muted tiny">Lengkapi kunci jawaban agar sistem dapat menghitung nilai otomatis.</p>
            <div class="answer-key-progress" aria-live="polite">
                <span class="answer-key-progress-track"><span style="width: {{ $multipleChoiceQuestions->count() ? ($filledAnswerKeys / $multipleChoiceQuestions->count()) * 100 : 0 }}%"></span></span>
                <span class="answer-key-progress-label"><strong id="answer-key-filled">{{ $filledAnswerKeys }}</strong>/{{ $multipleChoiceQuestions->count() }} terisi</span>
            </div>
        </div>
        @if($multipleChoiceQuestions->isNotEmpty())
            <button class="compact-toggle" type="button" id="answer-key-compact-toggle" aria-expanded="true" aria-controls="answer-key-list">
                <span class="compact-toggle-icon" aria-hidden="true">⌃</span>
                <span class="compact-toggle-label">Mode ringkas</span>
            </button>
        @endif
    </div>
    <form method="POST" action="{{ route('question-sets.answer-keys', $questionSet) }}" id="answer-key-form">
        @csrf
        <div class="answer-key-list" id="answer-key-list">
            @forelse($multipleChoiceQuestions as $question)
                @php $selectedKey = strtoupper($question->answerKey?->correct_option ?? ''); @endphp
                <div class="key-row answer-key-row" data-question-number="{{ $question->number }}">
                    <div class="key-question-copy">
                        <span class="key-question-number">{{ str_pad($question->number, 2, '0', STR_PAD_LEFT) }}</span>
                        <span class="key-question-text"><strong>Nomor {{ $question->number }}.</strong> {{ \Illuminate\Support\Str::limit($question->content, 180) }}</span>
                    </div>
                    <div class="key-select-wrap">
                        <select class="key-select" name="keys[{{ $question->id }}]" aria-label="Kunci jawaban soal nomor {{ $question->number }}">
                            <option value="">Belum ditentukan</option>
                            @foreach($question->options as $option)
                                <option value="{{ strtoupper($option->key) }}" @selected($selectedKey === strtoupper($option->key))>{{ strtoupper($option->key) }}</option>
                            @endforeach
                        </select>
                        <span class="key-select-chevron" aria-hidden="true">⌄</span>
                    </div>
                    <div class="key-compact-summary" aria-live="polite">
                        <span>Nomor {{ $question->number }}</span>
                        <strong class="key-compact-value {{ $selectedKey ? 'is-filled' : 'is-empty' }}">{{ $selectedKey ?: 'Belum diisi' }}</strong>
                    </div>
                </div>
            @empty
                <p class="muted">Paket ini belum memiliki soal pilihan ganda.</p>
            @endforelse
        </div>
        @if($multipleChoiceQuestions->isNotEmpty())
            <div class="answer-key-footer">
                <span class="muted tiny">Perubahan kunci berlaku untuk sesi latihan berikutnya.</span>
                <button class="btn secondary answer-key-save" type="submit">Simpan kunci jawaban <span aria-hidden="true">→</span></button>
            </div>
        @endif
    </form>
</section>
<section class="panel question-list-panel" id="question-list-panel">
    <div class="question-head"><div><h2>Daftar soal</h2><p class="muted tiny">Seluruh pertanyaan dalam paket ini.</p></div><span class="pill neutral">{{ $questionSet->questions->count() }} soal</span></div>
    @foreach($questionSet->questions as $question)
        <article class="question-preview"><div class="question-head"><strong>Soal {{ $question->number }} <span class="pill neutral">{{ $question->type === 'multiple_choice' ? 'Pilihan ganda' : 'Esai' }}</span></strong><a class="btn secondary small" href="{{ route('question-sets.questions.edit', [$questionSet, $question]) }}">Edit soal</a></div><p>{{ $question->content }}</p>
            @if($question->options->isNotEmpty())<ol type="A">@foreach($question->options as $option)<li class="muted">{{ $option->content }}</li>@endforeach</ol>@endif
            @if($question->explanation)<p class="muted tiny"><strong>Pembahasan:</strong> {{ $question->explanation }}</p>@endif
        </article>
    @endforeach
</section>
<section class="danger-zone" aria-labelledby="danger-zone-title">
    <div class="danger-zone-copy"><span class="danger-zone-icon" aria-hidden="true">!</span><div><h2 id="danger-zone-title">Zona berbahaya</h2><p>Hapus paket ini dari Bank Soal. Riwayat sesi yang sudah selesai tetap dipertahankan.</p></div></div>
    <form method="POST" action="{{ route('question-sets.destroy', $questionSet) }}" onsubmit="return confirm('Hapus paket soal ini dari Bank Soal? Riwayat ujian tetap disimpan dan tindakan ini tidak dapat dibatalkan.')">
        @csrf @method('DELETE')
        <button class="btn danger danger-zone-button" type="submit">Hapus paket soal</button>
    </form>
</section>
@endsection
@push('scripts')
<script>
(() => {
    const panel = document.getElementById('answer-key-panel');
    const toggle = document.getElementById('answer-key-compact-toggle');
    const form = document.getElementById('answer-key-form');
    const filledCount = document.getElementById('answer-key-filled');
    if (!panel || !toggle || !form) return;

    const selects = [...form.querySelectorAll('.key-select')];
    const updateSummaries = () => {
        let filled = 0;
        selects.forEach((select) => {
            const row = select.closest('.answer-key-row');
            const summary = row?.querySelector('.key-compact-value');
            const value = select.value.trim().toUpperCase();
            if (value) filled++;
            if (summary) {
                summary.textContent = value || 'Belum diisi';
                summary.classList.toggle('is-filled', Boolean(value));
                summary.classList.toggle('is-empty', !value);
            }
        });
        if (filledCount) filledCount.textContent = String(filled);
    };

    selects.forEach((select) => select.addEventListener('change', updateSummaries));
    toggle.addEventListener('click', () => {
        const compact = panel.classList.toggle('is-compact');
        toggle.setAttribute('aria-expanded', String(!compact));
        toggle.querySelector('.compact-toggle-label').textContent = compact ? 'Mode normal' : 'Mode ringkas';
        toggle.querySelector('.compact-toggle-icon').textContent = compact ? '⌄' : '⌃';
    });
    updateSummaries();
})();
</script>
@endpush
