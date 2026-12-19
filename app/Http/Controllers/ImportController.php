<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use App\Services\Import\QuestionImportService;
use App\Models\QuestionSet;
use RuntimeException;

class ImportController extends Controller
{
    public function create()
    {
        return view('imports.create');
    }

    public function preview(Request $request, QuestionImportService $service)
    {
        // Jangan memakai rule "mimes" untuk Markdown: deteksi MIME Windows
        // sering mengembalikan text/plain sehingga file .md yang valid ditolak.
        $request->validate([
            'file' => [
                'required',
                'file',
                'max:15360',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (!$value instanceof UploadedFile || !$value->isValid()) {
                        $fail('Upload file gagal. Silakan pilih file kembali.');
                        return;
                    }

                    $extension = strtolower($value->getClientOriginalExtension());
                    if (!in_array($extension, ['pdf', 'md', 'markdown', 'json', 'txt', 'docx'], true)) {
                        $fail('Format file harus PDF, DOCX, TXT, Markdown, atau JSON.');
                        return;
                    }

                    if ($extension === 'docx') {
                        $handle = @fopen($value->getRealPath(), 'rb');
                        $signature = $handle ? fread($handle, 2) : '';
                        if ($handle) fclose($handle);
                        if ($signature !== 'PK') {
                            $fail('File berekstensi DOCX tetapi bukan arsip Word yang valid.');
                        }
                    }

                    if ($extension === 'pdf') {
                        $handle = @fopen($value->getRealPath(), 'rb');
                        $signature = $handle ? fread($handle, 5) : '';
                        if ($handle) fclose($handle);
                        if ($signature !== '%PDF-') {
                            $fail('File berekstensi PDF tetapi isi file bukan dokumen PDF yang valid.');
                        }
                    }
                },
            ],
        ], [
            'file.required' => 'Pilih file PDF, DOCX, TXT, Markdown, atau JSON terlebih dahulu.',
            'file.file' => 'File tidak berhasil diunggah. Coba pilih ulang.',
            'file.max' => 'Ukuran file maksimal 15 MB.',
        ]);

        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension());
        $oldSource = session('aise_import_file');
        if ($oldSource) Storage::disk('local')->delete($oldSource);
        session()->forget(['aise_import_draft', 'aise_import_file']);
        $path = $file->store('imports', 'local');
        if (!$path) {
            return back()->withErrors(['file' => 'File gagal disimpan sementara. Periksa izin folder storage dan coba lagi.']);
        }
        $absolute = Storage::disk('local')->path($path);

        try {
            $parsed = $service->parse($absolute, $extension);
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path);
            report($e);
            return back()->withErrors([
                'file' => $e instanceof RuntimeException
                    ? $e->getMessage()
                    : 'File tidak dapat dibaca. Periksa format dan isi dokumen, lalu coba lagi.',
            ]);
        }

        session([
            'aise_import_draft' => $parsed,
            'aise_import_file' => $path,
        ]);

        return view('imports.preview', ['draft' => $parsed]);
    }

    public function approve(Request $request)
    {
        $draft = session('aise_import_draft');
        if (!$draft || empty($draft['questions'])) {
            return redirect()->route('imports.create')->withErrors([
                'file' => 'Sesi preview sudah berakhir. Silakan impor ulang.',
            ]);
        }

        $request->validate([
            'title' => ['required', 'string', 'max:190'],
            'questions' => ['required', 'array', 'min:1', 'max:500'],
        ]);

        $clean = [];
        $seenNumbers = [];
        foreach ($request->input('questions') as $i => $row) {
            if (!is_array($row)) {
                return back()->withErrors(["questions.$i" => 'Struktur soal tidak valid. Muat ulang preview dan coba lagi.'])->withInput();
            }
            if (!is_string($row['content'] ?? null) || strlen($row['content']) > 30000) {
                return back()->withErrors(["questions.$i.content" => 'Pertanyaan harus berupa teks dan maksimal 30.000 karakter.'])->withInput();
            }
            $content = trim($row['content']);
            $type = $row['type'] ?? 'essay';
            if ($content === '') {
                return back()->withErrors(["questions.$i.content" => 'Pertanyaan tidak boleh kosong.'])->withInput();
            }
            if (!in_array($type, ['multiple_choice', 'essay'], true)) {
                return back()->withErrors(["questions.$i.type" => 'Jenis soal tidak valid.'])->withInput();
            }

            $options = [];
            if (!is_array($row['options'] ?? [])) {
                return back()->withErrors(["questions.$i.options" => 'Struktur pilihan jawaban tidak valid.'])->withInput();
            }
            foreach (($row['options'] ?? []) as $opt) {
                if (!is_array($opt)) continue;
                if (!is_string($opt['content'] ?? null)) {
                    return back()->withErrors(["questions.$i.options" => 'Isi setiap pilihan harus berupa teks.'])->withInput();
                }
                if (trim($opt['content']) !== '') {
                    if (!is_string($opt['key'] ?? null)) {
                        return back()->withErrors(["questions.$i.options" => 'Label pilihan harus berupa huruf A sampai H.'])->withInput();
                    }
                    $options[] = [
                        'key' => strtoupper(trim($opt['key'])),
                        'content' => trim($opt['content']),
                    ];
                }
            }

            if (count($options) > 8) {
                return back()->withErrors(["questions.$i.options" => 'Maksimal delapan pilihan jawaban per soal.'])->withInput();
            }
            if ($type === 'multiple_choice' && count($options) < 2) {
                return back()->withErrors([
                    "questions.$i" => 'Soal pilihan ganda minimal memiliki dua opsi.',
                ])->withInput();
            }

            if (!is_string($row['correct_option'] ?? '')) {
                return back()->withErrors(["questions.$i.correct_option" => 'Kunci jawaban tidak valid.'])->withInput();
            }
            $correctOption = strtoupper(trim($row['correct_option'] ?? ''));
            $optionKeys = array_column($options, 'key');
            foreach ($optionKeys as $key) {
                if (!preg_match('/^[A-H]$/', $key)) {
                    return back()->withErrors(["questions.$i.options" => 'Label pilihan harus menggunakan huruf A sampai H.'])->withInput();
                }
            }
            if (count($optionKeys) !== count(array_unique($optionKeys))) {
                return back()->withErrors(["questions.$i" => 'Huruf opsi tidak boleh duplikat.'])->withInput();
            }
            if ($type === 'multiple_choice' && $correctOption !== '' && !in_array($correctOption, $optionKeys, true)) {
                return back()->withErrors(["questions.$i.correct_option" => 'Kunci jawaban harus sesuai dengan salah satu opsi yang tersedia.'])->withInput();
            }

            $defaultNumber = is_numeric($i) ? ((int) $i + 1) : 1;
            $number = filter_var($row['number'] ?? $defaultNumber, FILTER_VALIDATE_INT);
            if ($number === false || $number < 1 || $number > 2147483647 || isset($seenNumbers[$number])) {
                return back()->withErrors(["questions.$i.number" => 'Nomor soal harus berupa bilangan positif dan tidak boleh duplikat.'])->withInput();
            }
            $seenNumbers[$number] = true;
            $explanation = $row['explanation'] ?? '';
            if (!is_string($explanation) || strlen($explanation) > 30000) {
                return back()->withErrors(["questions.$i.explanation" => 'Pembahasan harus berupa teks dan maksimal 30.000 karakter.'])->withInput();
            }
            $essayConfig = null;
            if ($type === 'essay') {
                $essayConfig = $this->parseEssayConfigInput($row, $draft['questions'][$i]['essay_config'] ?? [], $i);
            }

            $clean[] = [
                'number' => $number,
                'type' => $type,
                'content' => $content,
                'options' => $options,
                'correct_option' => $type === 'multiple_choice' ? $correctOption : '',
                'explanation' => trim($explanation),
                'essay_config' => $essayConfig,
            ];
        }

        if (!$clean) {
            return back()->withErrors(['questions' => 'Tidak ada soal valid untuk disimpan.']);
        }

        $set = DB::transaction(function () use ($clean, $request, $draft) {
            $set = QuestionSet::create([
                'user_id' => auth()->id(),
                'title' => $request->title,
                'subject' => $draft['subject'] ?? null,
                'source_format' => 'uploaded',
            ]);

            foreach ($clean as $position => $q) {
                $question = $set->questions()->create([
                    'number' => $q['number'],
                    'position' => $position + 1,
                    'type' => $q['type'],
                    'content' => $q['content'],
                    'explanation' => $q['explanation'],
                    'essay_config' => $q['type'] === 'essay' ? $q['essay_config'] : null,
                ]);

                foreach ($q['options'] as $opt) {
                    $question->options()->create($opt);
                }

                if ($q['type'] === 'multiple_choice' && $q['correct_option'] !== '') {
                    $question->answerKey()->create(['correct_option' => $q['correct_option']]);
                }
            }

            return $set;
        });

        $source = session('aise_import_file');
        if ($source) {
            Storage::disk('local')->delete($source);
        }
        session()->forget(['aise_import_draft', 'aise_import_file']);

        return redirect()->route('question-sets.show', $set)
            ->with('success', 'Paket soal berhasil disimpan.');
    }

    private function parseEssayConfigInput(array $row, array $draftConfig, int|string $index): array
    {
        $reference = $row['essay_reference_answer'] ?? ($draftConfig['reference_answer'] ?? '');
        $keywordsInput = $row['essay_keywords'] ?? ($draftConfig['keywords'] ?? []);
        $synonymsInput = $row['essay_synonyms'] ?? ($draftConfig['synonyms'] ?? []);
        $rubricInput = $row['essay_rubric'] ?? ($draftConfig['rubric'] ?? []);

        if (!is_string($reference) || strlen($reference) > 10000) {
            throw \Illuminate\Validation\ValidationException::withMessages(["questions.$index.essay_reference_answer" => 'Kunci jawaban essay harus berupa teks maksimal 10.000 karakter.']);
        }

        $keywords = is_array($keywordsInput)
            ? array_values(array_filter(array_map(fn ($value) => is_string($value) ? trim($value) : '', $keywordsInput)))
            : array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n|[,;]+/', $keywordsInput) ?: [])));
        if (count($keywords) > 100 || array_filter($keywords, fn ($value) => strlen($value) > 250)) {
            throw \Illuminate\Validation\ValidationException::withMessages(["questions.$index.essay_keywords" => 'Maksimal 100 kata kunci, masing-masing maksimal 250 karakter.']);
        }

        $synonyms = [];
        if (is_array($synonymsInput)) {
            foreach ($synonymsInput as $canonical => $variants) {
                if (is_string($canonical) && is_array($variants)) {
                    $values = array_values(array_filter(array_map(fn ($value) => is_string($value) ? trim($value) : '', $variants)));
                    if (trim($canonical) !== '' && $values !== []) $synonyms[trim($canonical)] = $values;
                }
            }
        } elseif (is_string($synonymsInput)) {
            foreach (preg_split('/\r\n|\r|\n/', $synonymsInput) ?: [] as $line) {
                if (!str_contains($line, '=')) continue;
                [$canonical, $variants] = array_map('trim', explode('=', $line, 2));
                $values = array_values(array_filter(array_map('trim', preg_split('/[,;|]+/', $variants) ?: [])));
                if ($canonical !== '' && $values !== []) $synonyms[$canonical] = $values;
            }
        } else {
            throw \Illuminate\Validation\ValidationException::withMessages(["questions.$index.essay_synonyms" => 'Format sinonim tidak valid.']);
        }

        $rubric = [];
        if (is_array($rubricInput)) {
            foreach ($rubricInput as $criterion) {
                if (!is_array($criterion)) continue;
                $name = trim((string) ($criterion['name'] ?? ''));
                $weight = (float) ($criterion['weight'] ?? 0);
                $terms = is_array($criterion['keywords'] ?? null) ? array_values(array_filter(array_map(fn ($v) => is_string($v) ? trim($v) : '', $criterion['keywords']))) : [];
                if ($name !== '' && $weight > 0 && $terms !== []) $rubric[] = ['name' => $name, 'weight' => $weight, 'keywords' => $terms];
            }
        } elseif (is_string($rubricInput)) {
            foreach (preg_split('/\r\n|\r|\n/', $rubricInput) ?: [] as $line) {
                if (trim($line) === '') continue;
                $parts = array_map('trim', explode('|', $line, 3));
                if (count($parts) !== 3 || $parts[0] === '' || !is_numeric($parts[1])) {
                    throw \Illuminate\Validation\ValidationException::withMessages(["questions.$index.essay_rubric" => 'Format rubrik: Kriteria|Bobot|kata kunci, satu kriteria per baris.']);
                }
                $weight = (float) $parts[1];
                $terms = array_values(array_filter(array_map('trim', preg_split('/[,;]+/', $parts[2]) ?: [])));
                if ($weight <= 0 || $weight > 100 || $terms === []) {
                    throw \Illuminate\Validation\ValidationException::withMessages(["questions.$index.essay_rubric" => 'Bobot harus lebih dari 0 sampai 100 dan setiap kriteria harus memiliki kata kunci.']);
                }
                $rubric[] = ['name' => $parts[0], 'weight' => $weight, 'keywords' => $terms];
            }
        } else {
            throw \Illuminate\Validation\ValidationException::withMessages(["questions.$index.essay_rubric" => 'Format rubrik tidak valid.']);
        }

        $weightTotal = array_sum(array_column($rubric, 'weight'));
        if ($rubric !== [] && abs($weightTotal - 100) > 0.001) {
            throw \Illuminate\Validation\ValidationException::withMessages(["questions.$index.essay_rubric" => 'Total bobot rubrik essay harus tepat 100.']);
        }

        return [
            'reference_answer' => trim($reference),
            'keywords' => array_values(array_unique($keywords)),
            'synonyms' => $synonyms,
            'rubric' => $rubric,
            'rubric_suggested' => (bool) ($draftConfig['rubric_suggested'] ?? false),
            'needs_review' => trim($reference) === '' || $rubric === [],
        ];
    }

}
