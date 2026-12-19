@extends('layouts.app')
@section('title', 'Edit soal — AI Smart Exam')
@section('content')
<a class="back-link" href="{{ route('question-sets.show', $questionSet) }}">← Kembali ke paket</a>
<section class="page-head"><div><span class="eyebrow">EDIT QUESTION</span><h1>Edit soal {{ $question->number }}</h1><p>Perubahan kunci digunakan untuk sesi ujian berikutnya. Hasil ujian yang sudah selesai tetap tersimpan.</p></div></section>
@if($errors->any())<div class="alert error"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<form class="panel form-stack" method="POST" action="{{ route('question-sets.questions.update', [$questionSet, $question]) }}">
    @csrf @method('PUT')
    <label>Jenis soal<select name="type" id="question-type"><option value="multiple_choice" @selected(old('type', $question->type)==='multiple_choice')>Pilihan ganda</option><option value="essay" @selected(old('type', $question->type)==='essay')>Esai</option></select></label>
    <label>Pertanyaan<textarea name="content" rows="4" required>{{ old('content', $question->content) }}</textarea></label>
    <div id="option-editor" class="form-stack">
        <strong>Pilihan jawaban</strong>
        @php $options = old('options', $question->options->map(fn($o)=>['key'=>$o->key,'content'=>$o->content])->all()); @endphp
        @foreach($options as $i => $option)
            <div class="edit-option-row"><label>Huruf opsi<input name="options[{{ $i }}][key]" value="{{ $option['key'] }}" maxlength="5"></label><label>Isi opsi<input name="options[{{ $i }}][content]" value="{{ $option['content'] }}"></label></div>
        @endforeach
        <label>Kunci jawaban<select name="correct_option"><option value="">Belum ditentukan</option>@foreach($options as $option)<option value="{{ strtoupper($option['key']) }}" @selected(strtoupper(old('correct_option', $question->answerKey?->correct_option ?? ''))===strtoupper($option['key']))>{{ strtoupper($option['key']) }}</option>@endforeach</select></label>
    </div>
    <div id="essay-config" class="form-stack">
        @php
            $essayConfig = $question->essay_config ?? [];
            $rubricText = collect(old('essay_rubric') ? preg_split('/\r\n|\r|\n/', old('essay_rubric')) : ($essayConfig['rubric'] ?? []))
                ->map(fn($item) => is_array($item) ? (($item['name'] ?? '') . '|' . ($item['weight'] ?? '') . '|' . implode(', ', $item['keywords'] ?? [])) : $item)
                ->implode("\n");
            $synonymText = collect($essayConfig['synonyms'] ?? [])->map(fn($variants, $word) => $word . '=' . implode(', ', $variants))->implode("\n");
        @endphp
        <div class="panel">
            <strong>Pengaturan koreksi essay otomatis</strong>
            <p class="muted tiny">Gunakan rubrik berbobot 100. Mesin lokal mencocokkan istilah dan frasa yang kamu tentukan; jawaban ambigu tetap perlu pemeriksaan manual.</p>
            <label>Kunci jawaban / referensi (opsional)<textarea name="essay_reference_answer" rows="3" maxlength="10000">{{ old('essay_reference_answer', $essayConfig['reference_answer'] ?? '') }}</textarea></label>
            <label>Kosakata tambahan untuk toleransi typo (satu per baris)<textarea name="essay_keywords" rows="3" maxlength="5000">{{ old('essay_keywords', implode("\n", $essayConfig['keywords'] ?? [])) }}</textarea></label>
            <label>Sinonim (format: istilah utama=alternatif 1, alternatif 2; satu per baris)<textarea name="essay_synonyms" rows="3" maxlength="5000">{{ old('essay_synonyms', $synonymText) }}</textarea></label>
            <label>Rubrik (format: Kriteria|Bobot|kata kunci 1, kata kunci 2; satu kriteria per baris)<textarea name="essay_rubric" rows="5" maxlength="10000" placeholder="Fungsi organ|40|fungsi jantung, organ pemompa&#10;Proses|35|memompa darah, mengalirkan darah&#10;Tujuan|25|seluruh tubuh, peredaran darah">{{ old('essay_rubric', $rubricText) }}</textarea></label>
            <p class="muted tiny">Contoh total bobot: 40 + 35 + 25 = 100. Sistem tidak mengirim jawaban atau kunci ke layanan luar.</p>
        </div>
    </div>
    <label>Pembahasan (opsional)<textarea name="explanation" rows="3">{{ old('explanation', $question->explanation) }}</textarea></label>
    <div class="inline-actions"><button class="btn primary" type="submit">Simpan perubahan</button><a class="btn secondary" href="{{ route('question-sets.show', $questionSet) }}">Batal</a></div>
</form>
@endsection
@push('scripts')
<script>
(() => {
 const type=document.getElementById('question-type'), options=document.getElementById('option-editor'), essay=document.getElementById('essay-config');
 const sync=()=>{
   options.hidden=type.value!=='multiple_choice';
   options.querySelectorAll('input,select').forEach(el=>el.disabled=options.hidden);
   essay.hidden=type.value!=='essay';
   essay.querySelectorAll('input,textarea,select').forEach(el=>el.disabled=essay.hidden);
 };
 type.addEventListener('change',sync);sync();
})();
</script>
@endpush
