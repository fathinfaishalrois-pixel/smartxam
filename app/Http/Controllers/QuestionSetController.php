<?php

namespace App\Http\Controllers;

use App\Models\Question;
use Illuminate\Http\Request;
use App\Models\QuestionSet;
use App\Models\Attempt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class QuestionSetController extends Controller
{
    public function index()
    {
        $sets = QuestionSet::withCount('questions')->where('user_id', auth()->id())->latest()->get();
        return view('question-sets.index', compact('sets'));
    }

    public function show(QuestionSet $questionSet)
    {
        $this->ensureOwned($questionSet);
        $questionSet->load('questions.options', 'questions.answerKey');
        return view('question-sets.show', compact('questionSet'));
    }

    public function edit(QuestionSet $questionSet, Question $question)
    {
        $this->ensureOwnedQuestion($questionSet, $question);
        $question->load('options', 'answerKey');
        return view('question-sets.edit', compact('questionSet', 'question'));
    }

    public function update(Request $request, QuestionSet $questionSet, Question $question)
    {
        $this->ensureOwnedQuestion($questionSet, $question);
        $this->ensureNoActiveAttempts($questionSet);

        $data = $request->validate([
            'content' => ['required', 'string', 'max:30000'],
            'type' => ['required', 'in:multiple_choice,essay'],
            'explanation' => ['nullable', 'string', 'max:30000'],
            'options' => ['nullable', 'array'],
            'options.*.key' => ['required_with:options', 'string', 'max:5'],
            'options.*.content' => ['required_with:options', 'string', 'max:10000'],
            'correct_option' => ['nullable', 'string', 'max:5'],
            'essay_reference_answer' => ['nullable', 'string', 'max:10000'],
            'essay_keywords' => ['nullable', 'string', 'max:5000'],
            'essay_synonyms' => ['nullable', 'string', 'max:5000'],
            'essay_rubric' => ['nullable', 'string', 'max:10000'],
        ]);

        $options = collect($data['options'] ?? [])
            ->map(fn ($option) => [
                'key' => strtoupper(trim($option['key'])),
                'content' => trim($option['content']),
            ])->values();

        if ($data['type'] === 'multiple_choice') {
            if ($options->count() < 2) {
                throw ValidationException::withMessages(['options' => 'Pilihan ganda harus memiliki minimal dua opsi.']);
            }
            $keys = $options->pluck('key');
            if ($keys->contains('') || $keys->unique()->count() !== $keys->count()) {
                throw ValidationException::withMessages(['options' => 'Huruf opsi wajib unik dan tidak boleh kosong.']);
            }
            $correct = strtoupper(trim((string) ($data['correct_option'] ?? '')));
            if ($correct !== '' && !$keys->contains($correct)) {
                throw ValidationException::withMessages(['correct_option' => 'Kunci jawaban harus sesuai dengan salah satu opsi.']);
            }
        } else {
            $options = collect();
            $correct = '';
        }

        $essayConfig = null;
        if ($data['type'] === 'essay') {
            $essayConfig = $this->buildEssayConfig($data);
        }

        DB::transaction(function () use ($question, $data, $options, $correct, $essayConfig) {
            $question->update([
                'content' => $data['content'],
                'type' => $data['type'],
                'explanation' => $data['explanation'] ?? null,
                'essay_config' => $essayConfig,
            ]);

            $question->options()->delete();
            foreach ($options as $option) {
                $question->options()->create($option);
            }

            if ($question->type === 'multiple_choice' && $correct !== '') {
                $question->answerKey()->updateOrCreate([], ['correct_option' => $correct]);
            } else {
                $question->answerKey()->delete();
            }
        });

        return redirect()->route('question-sets.show', $questionSet)->with('success', 'Soal berhasil diperbarui. Kunci terbaru digunakan untuk ujian berikutnya.');
    }

    public function destroy(QuestionSet $questionSet)
    {
        $this->ensureOwned($questionSet);

        $this->ensureNoActiveAttempts($questionSet, 'Paket tidak dapat dihapus selama masih ada sesi ujian yang berlangsung. Selesaikan sesi terlebih dahulu.');

        // Soft delete paket: soal, ujian, dan riwayat tidak dihapus dari database.
        $questionSet->delete();

        return redirect()->route('question-sets.index')->with('success', 'Paket soal berhasil dihapus dari Bank Soal. Riwayat ujian tetap dipertahankan.');
    }

    public function saveAnswerKeys(Request $request, QuestionSet $questionSet)
    {
        $this->ensureOwned($questionSet);
        $this->ensureNoActiveAttempts($questionSet);
        $questionSet->load('questions.options');
        $keys = $request->input('keys', []);
        if (!is_array($keys)) {
            throw ValidationException::withMessages(['keys' => 'Format kunci jawaban tidak valid.']);
        }

        DB::transaction(function () use ($questionSet, $keys) {
            foreach ($questionSet->questions as $question) {
                if ($question->type !== 'multiple_choice') continue;

                $key = strtoupper(trim((string) ($keys[$question->id] ?? '')));
                $allowed = $question->options->map(fn ($option) => strtoupper(trim((string) $option->key)))->all();
                if ($key === '') {
                    $question->answerKey()->delete();
                    continue;
                }
                if (!in_array($key, $allowed, true)) {
                    throw ValidationException::withMessages([
                        "keys.{$question->id}" => "Kunci soal nomor {$question->number} tidak sesuai dengan opsi.",
                    ]);
                }
                $question->answerKey()->updateOrCreate([], ['correct_option' => $key]);
            }
        });

        return back()->with('success', 'Kunci jawaban berhasil disimpan.');
    }


    private function buildEssayConfig(array $data): ?array
    {
        $rubric = [];
        foreach (preg_split('/\r\n|\r|\n/', (string) ($data['essay_rubric'] ?? '')) as $line) {
            $parts = array_map('trim', explode('|', $line, 3));
            if (trim($line) === '') {
                continue;
            }
            if (count($parts) !== 3 || $parts[0] === '' || !is_numeric($parts[1])) {
                throw ValidationException::withMessages(['essay_rubric' => 'Format rubrik tidak valid. Gunakan Nama kriteria|Bobot|kata kunci, satu kriteria per baris.']);
            }
            $weight = (float) $parts[1];
            $keywords = array_values(array_filter(array_map('trim', explode(',', $parts[2]))));
            if ($weight <= 0 || $weight > 100) {
                throw ValidationException::withMessages(['essay_rubric' => 'Bobot setiap kriteria harus lebih dari 0 dan maksimal 100.']);
            }
            if ($keywords === []) {
                throw ValidationException::withMessages(['essay_rubric' => 'Setiap kriteria rubrik harus memiliki minimal satu kata kunci atau frasa.']);
            }
            if ($keywords !== []) {
                $rubric[] = [
                    'name' => $parts[0],
                    'weight' => $weight,
                    'keywords' => $keywords,
                ];
            }
        }

        $synonyms = [];
        foreach (preg_split('/\r\n|\r|\n/', (string) ($data['essay_synonyms'] ?? '')) as $line) {
            if (!str_contains($line, '=')) {
                continue;
            }
            [$canonical, $variants] = array_map('trim', explode('=', $line, 2));
            $values = array_values(array_filter(array_map('trim', explode(',', $variants))));
            if ($canonical !== '' && $values !== []) {
                $synonyms[$canonical] = $values;
            }
        }

        $keywords = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string) ($data['essay_keywords'] ?? '')))));
        if (trim((string) ($data['essay_reference_answer'] ?? '')) === '' && $rubric === [] && $keywords === [] && $synonyms === []) {
            return null;
        }

        $weightTotal = array_sum(array_column($rubric, 'weight'));
        if ($rubric !== [] && abs($weightTotal - 100) > 0.001) {
            throw ValidationException::withMessages([
                'essay_rubric' => 'Total bobot rubrik harus tepat 100. Format: Nama kriteria|Bobot|kata kunci, pisahkan setiap kriteria dengan baris baru.',
            ]);
        }

        return [
            'reference_answer' => trim((string) ($data['essay_reference_answer'] ?? '')),
            'keywords' => $keywords,
            'synonyms' => $synonyms,
            'rubric' => $rubric,
        ];
    }

    private function ensureOwned(QuestionSet $questionSet): void
    {
        abort_unless($questionSet->user_id === auth()->id(), 404);
    }

    private function ensureOwnedQuestion(QuestionSet $questionSet, Question $question): void
    {
        $this->ensureOwned($questionSet);
        abort_unless((int) $question->question_set_id === (int) $questionSet->id, 404);
    }

    private function ensureNoActiveAttempts(QuestionSet $questionSet, string $message = 'Soal dan kunci tidak dapat diubah selama masih ada sesi ujian yang berlangsung. Selesaikan sesi terlebih dahulu.'): void
    {
        $hasActiveAttempt = Attempt::query()
            ->where('user_id', auth()->id())
            ->whereNull('submitted_at')
            ->whereHas('exam', fn ($query) => $query->where('question_set_id', $questionSet->id))
            ->exists();

        if ($hasActiveAttempt) {
            throw ValidationException::withMessages(['question_set' => $message]);
        }
    }
}
