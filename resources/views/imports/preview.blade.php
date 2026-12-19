@extends('layouts.app')
@section('title', 'Tinjau Impor — AI Smart Exam')
@section('content')
<a class="back-link" href="{{ route('imports.create') }}">← Kembali ke impor</a>
@php
    $questions = $draft['questions'] ?? [];
    $reviewCount = collect($questions)->filter(fn($q) => !empty($q['issues']))->count();
    $readyCount = count($questions) - $reviewCount;
@endphp
<section class="import-audit">
    <div class="import-audit-top"><div><span class="eyebrow">IMPORT REVIEW</span><h2>Periksa hasil pembacaan</h2><p>Periksa isi dan jenis setiap soal. Soal bertanda perlu ditinjau bisa diedit sebelum disimpan ke bank soal.</p></div><span class="pill info">Draft lokal</span></div>
    <div class="import-counts">
        <div class="import-count total-count"><strong>{{ count($questions) }}</strong><span>Total soal</span></div>
        <div class="import-count readable-count"><strong>{{ $readyCount }}</strong><span>Terbaca</span></div>
        <div class="import-count review-count"><strong>{{ $reviewCount }}</strong><span>Perlu ditinjau</span></div>
    </div>
    @if(!empty($draft['warnings']))<div class="issue-box">Catatan parser:<ul class="issue">@foreach($draft['warnings'] as $warning)<li>{{ $warning }}</li>@endforeach</ul></div>@endif
    <div class="import-filter"><strong>Filter:</strong><button type="button" class="filter-chip active" data-filter="all">Semua</button><button type="button" class="filter-chip" data-filter="review">Perlu ditinjau</button><button type="button" class="filter-chip" data-filter="ready">Terbaca</button></div>
    @if($reviewCount)
        <div class="issue-details"><div class="issue-details-head"><strong>Daftar yang perlu diperiksa</strong><span>{{ $reviewCount }} soal</span></div><ol class="issue-jump-list">@foreach($questions as $i => $question)@if(!empty($question['issues']))<li><a href="#question-{{ $i }}">Soal {{ $question['number'] ?? $i+1 }}<span>{{ implode(' ', $question['issues']) }}</span></a></li>@endif @endforeach</ol></div>
    @endif
</section>
<form method="POST" action="{{ route('imports.approve') }}" id="approve-form">
    @csrf
    <section class="panel"><label>Nama paket soal<input type="text" name="title" value="{{ old('title', $draft['title'] ?? 'Paket Soal Baru') }}" maxlength="190" required></label></section>
    @foreach($questions as $i => $question)
        @php $issues = $question['issues'] ?? []; $options = $question['options'] ?? []; $essay = $question['essay_config'] ?? []; $essayRubric = collect($essay['rubric'] ?? [])->map(fn($item) => ($item['name'] ?? '') . '|' . ($item['weight'] ?? '') . '|' . implode(', ', $item['keywords'] ?? []))->implode("\n"); $essaySynonyms = collect($essay['synonyms'] ?? [])->map(fn($variants, $word) => $word . '=' . implode(', ', $variants))->implode("\n"); @endphp
        <article class="panel import-question-card" id="question-{{ $i }}" data-review="{{ count($issues) ? 'review' : 'ready' }}" data-question-index="{{ $i }}">
            <div class="question-head"><div><span class="question-index">SOAL {{ $question['number'] ?? $i+1 }}</span><h3>Nomor {{ $question['number'] ?? $i+1 }}</h3></div><span class="pill {{ count($issues) ? 'warn' : 'ok' }}">{{ count($issues) ? 'Perlu ditinjau' : 'Terbaca' }}</span></div>
            @if($issues)<div class="issue-box"><strong>Catatan:</strong><ul class="issue">@foreach($issues as $issue)<li>{{ $issue }}</li>@endforeach</ul></div>@endif
            <label class="tiny">Nomor soal<input type="number" name="questions[{{ $i }}][number]" value="{{ $question['number'] ?? $i+1 }}" min="1" max="2147483647" required></label>
            <label>Jenis soal<select name="questions[{{ $i }}][type]"><option value="multiple_choice" @selected(($question['type'] ?? '') === 'multiple_choice')>Pilihan ganda</option><option value="essay" @selected(($question['type'] ?? 'essay') === 'essay')>Esai</option></select></label>
            <label>Pertanyaan<textarea name="questions[{{ $i }}][content]" rows="3" required>{{ $question['content'] ?? '' }}</textarea></label>
            <div data-multiple-choice-fields>
            <div class="options-grid" data-options-container>
                @foreach($options as $j => $option)
                    <div class="option-edit">
                        <label>Label opsi
                            <input type="text" name="questions[{{ $i }}][options][{{ $j }}][key]" value="{{ $option['key'] ?? chr(65+$j) }}" maxlength="1" pattern="[A-Ha-h]" required>
                            <textarea name="questions[{{ $i }}][options][{{ $j }}][content]" rows="2">{{ $option['content'] ?? '' }}</textarea>
                        </label>
                    </div>
                @endforeach
            </div>
            <button type="button" class="btn secondary" data-add-option>＋ Tambah opsi</button>
            <label>Kunci jawaban <span class="muted tiny">(opsional; periksa dengan dokumen asli)</span>
                <select name="questions[{{ $i }}][correct_option]">
                    <option value="">Belum ditentukan</option>
                    @foreach($options as $option)
                        <option value="{{ strtoupper((string) $option['key']) }}" @selected(strtoupper((string) ($question['correct_option'] ?? '')) === strtoupper((string) $option['key']))>{{ strtoupper((string) $option['key']) }}</option>
                    @endforeach
                </select>
            </label>
            </div>
            <label>Pembahasan (opsional)<textarea name="questions[{{ $i }}][explanation]" rows="2">{{ $question['explanation'] ?? '' }}</textarea></label>
            <div class="panel essay-import-config" data-essay-config>
                <strong>Konfigurasi koreksi essay</strong>
                <p class="muted tiny">Sistem mengambil kunci, kata kunci, sinonim, dan rubrik jika ditemukan. Saran hasil ekstraksi tetap perlu dicocokkan dengan dokumen asli.</p>
                @if(!empty($essay['rubric_suggested']))
                    <div class="issue-box">Rubrik di bawah merupakan saran otomatis dari kata kunci pada jawaban referensi. Periksa dan sesuaikan sebelum menyimpan.</div>
                @endif
                <label>Kunci jawaban / jawaban referensi<textarea name="questions[{{ $i }}][essay_reference_answer]" rows="3" maxlength="10000" placeholder="Belum ditemukan dari dokumen">{{ $essay['reference_answer'] ?? '' }}</textarea></label>
                <label>Kata kunci (satu per baris atau pisahkan dengan koma)<textarea name="questions[{{ $i }}][essay_keywords]" rows="3" maxlength="5000">{{ implode("\n", $essay['keywords'] ?? []) }}</textarea></label>
                <label>Sinonim (format istilah=alternatif 1, alternatif 2; satu per baris)<textarea name="questions[{{ $i }}][essay_synonyms]" rows="2" maxlength="5000">{{ $essaySynonyms }}</textarea></label>
                <label>Rubrik (format Kriteria|Bobot|kata kunci; satu per baris)<textarea name="questions[{{ $i }}][essay_rubric]" rows="4" maxlength="10000" placeholder="Pemahaman konsep|100|kata kunci 1, kata kunci 2">{{ $essayRubric }}</textarea></label>
                <p class="muted tiny">Rubrik harus memiliki total bobot 100. Jika kunci atau rubrik belum tersedia, soal tetap dapat disimpan tetapi belum bisa dinilai otomatis.</p>
            </div>
        </article>
    @endforeach
    <div class="import-submit-bar"><p><strong>{{ count($questions) }} soal</strong><br><span class="muted">Pastikan semua isi sudah benar sebelum disimpan.</span></p><button class="btn primary" type="submit" @disabled(!count($questions))>Simpan ke bank soal →</button></div>
</form>
@endsection
@push('scripts')
<script>
(() => {
    const buttons=[...document.querySelectorAll('[data-filter]')],cards=[...document.querySelectorAll('.import-question-card')];
    buttons.forEach(button=>button.addEventListener('click',()=>{buttons.forEach(b=>b.classList.toggle('active',b===button));const f=button.dataset.filter;cards.forEach(card=>card.hidden=f!=='all'&&card.dataset.review!==f)}));

    cards.forEach(card=>{
        const typeSelect=card.querySelector('select[name$="[type]"]');
        const essayConfig=card.querySelector('[data-essay-config]');
        const multipleChoiceFields=card.querySelector('[data-multiple-choice-fields]');
        const syncQuestionFields=()=>{
            if(!typeSelect)return;
            const isEssay=typeSelect.value==='essay';
            if(essayConfig){essayConfig.hidden=!isEssay;essayConfig.querySelectorAll('textarea,input,select').forEach(el=>el.disabled=!isEssay);}
            if(multipleChoiceFields){multipleChoiceFields.hidden=isEssay;multipleChoiceFields.querySelectorAll('textarea,input,select').forEach(el=>el.disabled=isEssay);}
        };
        if(typeSelect){typeSelect.addEventListener('change',syncQuestionFields);syncQuestionFields();}

        const container=card.querySelector('[data-options-container]');
        const addButton=card.querySelector('[data-add-option]');
        const answerSelect=card.querySelector('select[name$="[correct_option]"]');
        if(!container||!addButton||!answerSelect)return;
        const keyInputs=()=>[...container.querySelectorAll('input[name$="[key]"]')];
        const syncAnswerSelect=(selectedIndex=null)=>{
            const current=answerSelect.value;
            answerSelect.innerHTML='';
            const empty=document.createElement('option');empty.value='';empty.textContent='Belum ditentukan';answerSelect.appendChild(empty);
            keyInputs().forEach((input,i)=>{
                const option=document.createElement('option');option.value=input.value.trim().toUpperCase();option.textContent=option.value||('Opsi '+(i+1));answerSelect.appendChild(option);
            });
            if(selectedIndex!==null&&selectedIndex>=0&&selectedIndex<keyInputs().length)answerSelect.selectedIndex=selectedIndex+1;
            else if(current)answerSelect.value=current;
            addButton.disabled=keyInputs().length>=8;
        };
        const bindKeyInput=input=>input.addEventListener('input',()=>syncAnswerSelect(answerSelect.selectedIndex-1));
        keyInputs().forEach(bindKeyInput);
        addButton.addEventListener('click',()=>{
            const index=keyInputs().length;
            if(index>=8)return;
            const row=document.createElement('div');row.className='option-edit';
            const label=document.createElement('label');label.textContent='Label opsi';
            const key=document.createElement('input');key.type='text';key.name=`questions[${card.dataset.questionIndex}][options][${index}][key]`;key.value=String.fromCharCode(65+index);key.maxLength=1;key.pattern='[A-Ha-h]';key.required=true;
            const content=document.createElement('textarea');content.name=key.name.replace('[key]','[content]');content.rows=2;content.required=true;
            label.append(key,content);row.append(label);container.append(row);bindKeyInput(key);syncAnswerSelect();
        });
        syncAnswerSelect();
    });
})();
</script>
@endpush
