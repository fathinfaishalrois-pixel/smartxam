<?php

namespace App\Http\Controllers;

use App\Models\Attempt;
use App\Models\AttemptAnswer;
use App\Models\Exam;
use App\Models\QuestionSet;
use App\Services\Essay\EssayScoringService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ExamController extends Controller
{
    public function create(QuestionSet $questionSet)
    {
        $this->ensureOwnedQuestionSet($questionSet);

        return view('exams.create', compact('questionSet'));
    }

    public function store(Request $request, QuestionSet $questionSet)
    {
        $this->ensureOwnedQuestionSet($questionSet);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:190'],
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:300'],
        ]);

        $questionSet->load('questions.options', 'questions.answerKey');
        $this->ensureReadyForExam($questionSet);

        $exam = Exam::create([
            'user_id' => auth()->id(),
            'question_set_id' => $questionSet->id,
            'title' => $data['title'],
            'duration_minutes' => $data['duration_minutes'],
        ]);

        return redirect()->route('exams.start', $exam);
    }

    public function start(Exam $exam)
    {
        $this->ensureOwnedExam($exam);

        $exam->load('questionSet.questions.options', 'questionSet.questions.answerKey');
        $this->ensureReadyForExam($exam->questionSet);

        $attempt = Attempt::where('exam_id', $exam->id)
            ->where('user_id', auth()->id())
            ->whereNull('submitted_at')
            ->latest('id')
            ->first();

        if (!$attempt) {
            $attempt = Attempt::create([
                'exam_id' => $exam->id,
                'user_id' => auth()->id(),
                'started_at' => now(),
            ]);
        }

        $deadline = $attempt->started_at->copy()->addMinutes($exam->duration_minutes);
        if (now()->greaterThanOrEqualTo($deadline)) {
            $this->finalizeAttempt($exam, $attempt, []);
            return redirect()->route('attempts.result', $attempt);
        }

        $remainingSeconds = max(0, (int) now()->diffInSeconds($deadline, false));
        $deadlineTimestamp = $deadline->timestamp;

        return view('exams.start', compact('exam', 'attempt', 'remainingSeconds', 'deadlineTimestamp'));
    }

    public function submit(Request $request, Exam $exam)
    {
        $this->ensureOwnedExam($exam);

        // Prioritaskan sesi aktif. Tanpa filter submitted_at, attempt yang
        // sudah selesai dapat terpilih ketika ada beberapa riwayat ujian.
        $attempt = Attempt::where('exam_id', $exam->id)
            ->where('user_id', auth()->id())
            ->whereNull('submitted_at')
            ->latest('id')
            ->first();

        if (!$attempt) {
            $completedAttempt = Attempt::where('exam_id', $exam->id)
                ->where('user_id', auth()->id())
                ->whereNotNull('submitted_at')
                ->latest('id')
                ->first();

            if ($completedAttempt) {
                return redirect()->route('attempts.result', $completedAttempt);
            }

            abort(404);
        }

        $answers = $request->input('answers', []);
        if (!is_array($answers)) {
            throw ValidationException::withMessages(['answers' => 'Format jawaban tidak valid.']);
        }

        $exam->load('questionSet.questions.options', 'questionSet.questions.answerKey');
        // Deadline ditentukan server dari started_at, bukan dari timer browser.
        // Jika request tiba pada/ setelah deadline, abaikan seluruh payload yang
        // baru dikirim pada request terlambat agar jawaban tidak bisa disisipkan
        // setelah waktu ujian habis.
        $deadline = $attempt->started_at->copy()->addMinutes($exam->duration_minutes);
        if (now()->greaterThanOrEqualTo($deadline)) {
            $answers = [];
        }

        $this->finalizeAttempt($exam, $attempt, $answers);

        return redirect()->route('attempts.result', $attempt);
    }

    private function finalizeAttempt(Exam $exam, Attempt $attempt, array $answers): void
    {
        DB::transaction(function () use ($exam, $attempt, $answers) {
            $lockedAttempt = Attempt::whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            if ($lockedAttempt->submitted_at) {
                return;
            }

            $correct = 0;
            $graded = 0;

            foreach ($exam->questionSet->questions as $question) {
                $value = $answers[$question->id] ?? null;
                if (!is_scalar($value)) {
                    $value = null;
                }
                $isCorrect = null;

                if ($question->type === 'multiple_choice') {
                    $allowedKeys = $question->options->map(fn ($option) => strtoupper(trim((string) $option->key)))->all();
                    if ($value !== null && !in_array(strtoupper(trim((string) $value)), $allowedKeys, true)) {
                        $value = null;
                    } elseif ($value !== null) {
                        $value = strtoupper(trim((string) $value));
                    }

                    $correctOption = $question->answerKey?->correct_option;
                    $correctOption = $correctOption !== null ? strtoupper(trim((string) $correctOption)) : null;
                    if ($correctOption !== null && in_array($correctOption, $allowedKeys, true)) {
                        $graded++;
                        $isCorrect = $value !== null && $value === $correctOption;
                        if ($isCorrect) {
                            $correct++;
                        }
                    }
                } elseif ($value !== null) {
                    $value = mb_substr((string) $value, 0, 10000);
                }

                $essayEvaluation = null;
                if ($question->type === 'essay') {
                    $essayEvaluation = app(EssayScoringService::class)->evaluate(
                        is_string($value) ? $value : null,
                        $question->essay_config ?? []
                    );
                }

                $snapshot = [
                    'number' => $question->number,
                    'type' => $question->type,
                    'content' => $question->content,
                    'options' => $question->options->map(fn ($option) => [
                        'key' => strtoupper(trim((string) $option->key)),
                        'content' => $option->content,
                    ])->values()->all(),
                    'correct_option' => $question->type === 'multiple_choice'
                        ? (isset($correctOption) ? $correctOption : null)
                        : null,
                    'explanation' => $question->explanation,
                    'essay_config' => $question->type === 'essay' ? $question->essay_config : null,
                ];

                AttemptAnswer::updateOrCreate(
                    ['attempt_id' => $lockedAttempt->id, 'question_id' => $question->id],
                    [
                        'answer' => is_string($value) ? $value : null,
                        'is_correct' => $isCorrect,
                        'question_snapshot' => $snapshot,
                        'essay_score' => $essayEvaluation['score'] ?? null,
                        'essay_status' => $essayEvaluation['status'] ?? null,
                        'essay_feedback' => $essayEvaluation['feedback'] ?? null,
                        'essay_evaluation' => $essayEvaluation,
                    ]
                );
            }

            $lockedAttempt->update([
                'submitted_at' => now(),
                'score' => $graded > 0 ? round(($correct / $graded) * 100, 2) : null,
                'correct_count' => $correct,
                'graded_count' => $graded,
            ]);
        });
    }

    public function result(Attempt $attempt)
    {
        abort_unless($attempt->user_id === auth()->id(), 404);
        abort_unless($attempt->submitted_at !== null, 404);

        $attempt->load('exam', 'answers.question.options', 'answers.question.answerKey');

        $essayAnswers = $attempt->answers->filter(fn ($answer) => ($answer->question_snapshot['type'] ?? $answer->question?->type) === 'essay');
        $gradedEssays = $essayAnswers->filter(fn ($answer) => in_array($answer->essay_status, ['auto_graded', 'manually_graded'], true)
            && ($answer->essay_manual_score !== null || $answer->essay_score !== null));
        $essayScores = $gradedEssays->map(fn ($answer) => (float) ($answer->essay_manual_score ?? $answer->essay_score));
        $essayAverage = $essayScores->isNotEmpty() ? round($essayScores->avg(), 2) : null;
        $essayNeedsReview = $essayAnswers->where('essay_status', 'needs_review')->count();

        return view('exams.result', compact('attempt', 'essayAnswers', 'essayAverage', 'essayNeedsReview'));
    }


    public function reviewEssay(Request $request, AttemptAnswer $attemptAnswer)
    {
        $attempt = $attemptAnswer->attempt;
        abort_unless($attempt && $attempt->user_id === auth()->id(), 404);
        abort_unless($attempt->submitted_at !== null, 404);

        $snapshot = $attemptAnswer->question_snapshot ?? [];
        abort_unless(($snapshot['type'] ?? $attemptAnswer->question?->type) === 'essay', 404);

        $data = $request->validate([
            'essay_manual_score' => ['required', 'numeric', 'min:0', 'max:100'],
            'essay_manual_feedback' => ['nullable', 'string', 'max:5000'],
        ]);

        $attemptAnswer->update([
            'essay_manual_score' => round((float) $data['essay_manual_score'], 2),
            'essay_manual_feedback' => $data['essay_manual_feedback'] ?? null,
            'essay_reviewed_at' => now(),
            'essay_status' => 'manually_graded',
        ]);

        return redirect()->route('attempts.result', $attempt)->with('success', 'Nilai essay manual berhasil disimpan.');
    }

    private function ensureOwnedQuestionSet(QuestionSet $questionSet): void
    {
        abort_unless($questionSet->user_id === auth()->id(), 404);
    }

    private function ensureOwnedExam(Exam $exam): void
    {
        abort_unless($exam->user_id === auth()->id(), 404);
    }

    private function ensureReadyForExam(QuestionSet $questionSet): void
    {
        $questions = $questionSet->questions;

        if ($questions->isEmpty()) {
            throw ValidationException::withMessages([
                'question_set' => 'Paket soal masih kosong. Tambahkan soal sebelum membuat ujian.',
            ]);
        }

        foreach ($questions as $question) {
            if (trim((string) $question->content) === '') {
                throw ValidationException::withMessages([
                    'question_set' => "Soal nomor {$question->number} belum memiliki pertanyaan.",
                ]);
            }

            if ($question->type === 'multiple_choice') {
                if ($question->options->count() < 2) {
                    throw ValidationException::withMessages([
                        'question_set' => "Soal nomor {$question->number} belum memiliki minimal dua opsi.",
                    ]);
                }
            }
        }
    }
}
