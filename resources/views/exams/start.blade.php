@extends('layouts.app')
@section('title', 'Ruang Ujian — ' . $exam->title)
@section('content')
@php $questions = $exam->questionSet->questions; @endphp
<section class="exam-shell" id="exam-shell" data-theme="dark">
    <header class="exam-heading"><div><span class="eyebrow">FOCUS SESSION</span><h1>{{ $exam->title }}</h1><p>{{ $exam->questionSet->title }} · {{ $questions->count() }} soal</p></div><div class="exam-heading-actions"><span class="exam-status"><i class="status-dot"></i> Sesi berlangsung</span></div></header>
    <form method="POST" action="{{ route('exams.submit', $exam) }}" id="exam-form">
        @csrf
        <div class="exam-workspace">
            <aside class="exam-rail">
                <section class="timer-panel"><span class="eyebrow">SISA WAKTU</span><div class="timer" id="exam-timer" data-seconds="{{ $remainingSeconds }}" data-deadline="{{ $deadlineTimestamp }}">--:--</div><span class="muted tiny">Format menit dan detik · submit otomatis saat habis.</span></section>
                <section class="question-nav-panel"><div class="rail-heading"><strong>Navigasi soal</strong><span>{{ $questions->count() }} total</span></div><div class="question-nav-grid">@foreach($questions as $index => $question)<button type="button" class="question-nav-item {{ $index === 0 ? 'current' : '' }}" data-target="question-card-{{ $question->id }}" data-index="{{ $index }}">{{ $index + 1 }}</button>@endforeach</div><div class="nav-legend"><span><i class="legend-current"></i> Aktif</span><span><i class="legend-answered"></i> Dijawab</span></div></section>
                <div class="exam-rail-note"><span class="note-symbol">ⓘ</span><p>Scroll untuk berpindah soal atau pilih nomor. Saat waktu habis, jawaban otomatis dikumpulkan.</p></div>
            </aside>
            <div class="exam-main" id="exam-main">
                @foreach($questions as $index => $question)
                    <article class="panel exam-question" id="question-card-{{ $question->id }}" data-question-index="{{ $index }}">
                        <div class="question-meta"><span class="question-index">PERTANYAAN {{ str_pad($index + 1, 2, '0', STR_PAD_LEFT) }}</span><span class="pill neutral">{{ $question->type === 'multiple_choice' ? 'Pilihan ganda' : 'Esai' }}</span></div>
                        <h2>{{ $question->content }}</h2>
                        @if($question->type === 'multiple_choice')
                            <div class="choice-list">@foreach($question->options as $option)
                                <label class="choice"><input type="radio" name="answers[{{ $question->id }}]" value="{{ strtoupper($option->key) }}"><span class="choice-key">{{ strtoupper($option->key) }}</span><span class="choice-text">{{ $option->content }}</span><span class="choice-check">✓</span></label>
                            @endforeach</div>
                        @else
                            <label class="essay-field"><span>Tulis jawabanmu</span><textarea name="answers[{{ $question->id }}]" maxlength="10000" placeholder="Ketik jawaban di sini..."></textarea></label>
                        @endif
                        <div class="question-footer"><span class="answer-state" data-state-for="{{ $question->id }}">Belum dijawab</span><span class="muted tiny">{{ $index + 1 }} dari {{ $questions->count() }}</span></div>
                    </article>
                @endforeach
                <section class="exam-submit-panel" id="exam-submit-panel"><div><strong>Sudah selesai mengerjakan?</strong><p id="submit-status">Jawaban bisa dikumpulkan kapan saja sebelum waktu habis.</p></div><button class="btn primary" type="submit" id="submit-exam">Kumpulkan ujian →</button></section>
            </div>
        </div>
    </form>
</section>
@endsection
@push('scripts')
<script>
(() => {
 const form=document.getElementById('exam-form'),timer=document.getElementById('exam-timer'),shell=document.getElementById('exam-shell');
 if(!form||!timer||!shell)return;
 const nav=[...document.querySelectorAll('.question-nav-item')],cards=[...document.querySelectorAll('.exam-question')],submitButton=document.getElementById('submit-exam'),submitStatus=document.getElementById('submit-status');
 let current=0,submitting=false,allowSubmit=false;
 const deadline=Number(timer.dataset.deadline)||((Date.now()/1000)+(Number(timer.dataset.seconds)||0));
 const fmt=n=>String(Math.floor(Math.max(0,n)/60)).padStart(2,'0')+':'+String(Math.max(0,n)%60).padStart(2,'0');
 const answered=card=>!!card.querySelector('input:checked')||!!card.querySelector('textarea')?.value.trim();
 const countUnanswered=()=>cards.filter(card=>!answered(card)).length;
 const updateNav=()=>{
   nav.forEach((button,i)=>{const done=answered(cards[i]);button.classList.toggle('current',i===current);button.classList.toggle('answered',done);const state=cards[i].querySelector('.answer-state');if(state)state.textContent=done?'Sudah dijawab':'Belum dijawab';});
   const left=countUnanswered(); if(submitStatus)submitStatus.textContent=left?`Masih ada ${left} soal belum dijawab. Kamu tetap bisa mengumpulkan setelah konfirmasi.`:'Semua soal sudah dijawab. Kamu bisa mengumpulkan ujian sekarang.';
 };
 const doSubmit=()=>{if(submitting)return;submitting=true;allowSubmit=true;if(submitButton){submitButton.disabled=true;submitButton.textContent='Mengumpulkan...';}form.submit();};
 const requestSubmit=(reason='manual')=>{
   if(submitting)return;
   const left=countUnanswered();
   let message=reason==='exit'?'Keluar dari ujian akan langsung mengumpulkan jawaban dan sesi tidak bisa dilanjutkan.':reason==='timeout'?'Waktu habis. Jawaban akan dikumpulkan otomatis.':`Kumpulkan ujian sekarang?${left?` Masih ada ${left} soal yang belum dijawab.`:' Semua soal sudah dijawab.'} Setelah dikumpulkan, sesi tidak bisa dilanjutkan.`;
   if(reason==='timeout'){doSubmit();return;}
   if(window.confirm(message))doSubmit();
 };
 const updateTimer=()=>{const remaining=Math.max(0,Math.ceil(deadline-Date.now()/1000));timer.textContent=fmt(remaining);timer.classList.toggle('timer-low',remaining<=300);if(remaining===0)requestSubmit('timeout');};
 nav.forEach((button,i)=>button.addEventListener('click',()=>{current=i;cards[i]?.scrollIntoView({behavior:matchMedia('(prefers-reduced-motion: reduce)').matches?'auto':'smooth',block:'start'});updateNav();}));
 form.addEventListener('input',updateNav);form.addEventListener('change',updateNav);
 if('IntersectionObserver'in window){const observer=new IntersectionObserver(entries=>entries.forEach(entry=>{if(entry.isIntersecting){current=Number(entry.target.dataset.questionIndex)||0;updateNav();}}),{root:null,threshold:.5});cards.forEach(card=>observer.observe(card));}
 form.addEventListener('submit',e=>{if(allowSubmit)return;e.preventDefault();requestSubmit('manual');});
 document.getElementById('logout-form')?.addEventListener('submit',e=>{e.preventDefault();requestSubmit('exit');});
 const savedTheme=document.documentElement.dataset.theme==='light'?'light':'dark';
 shell.dataset.theme=savedTheme;
 window.addEventListener('beforeunload',e=>{if(!submitting){e.preventDefault();e.returnValue='Ujian masih berlangsung. Keluar dapat mengakhiri sesi.';}});
 updateTimer();const interval=setInterval(()=>{updateTimer();if(submitting)clearInterval(interval)},250);updateNav();
})();
</script>
@endpush
