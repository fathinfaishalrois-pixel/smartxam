<?php

namespace Tests\Feature;

use App\Models\Attempt;
use App\Models\AttemptAnswer;
use App\Models\Exam;
use App\Models\QuestionSet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EssayAutoGradingTest extends TestCase
{
    use RefreshDatabase;

    public function test_essay_answer_is_scored_from_saved_rubric_when_exam_is_submitted(): void
    {
        $user = User::factory()->create();
        $set = QuestionSet::create(['user_id' => $user->id, 'title' => 'Paket Essay']);
        $question = $set->questions()->create([
            'number' => 1, 'position' => 1, 'type' => 'essay',
            'content' => 'Jelaskan fungsi jantung.',
            'essay_config' => [
                'reference_answer' => 'Jantung memompa darah ke seluruh tubuh.',
                'keywords' => ['fungsi', 'jantung'],
                'synonyms' => ['memompa darah' => ['mengalirkan darah']],
                'rubric' => [
                    ['name' => 'Fungsi organ', 'weight' => 50, 'keywords' => ['fungsi jantung']],
                    ['name' => 'Proses dan tujuan', 'weight' => 50, 'keywords' => ['memompa darah', 'seluruh tubuh']],
                ],
            ],
        ]);
        $exam = Exam::create([
            'user_id' => $user->id, 'question_set_id' => $set->id,
            'title' => 'Ujian Essay', 'duration_minutes' => 30,
        ]);

        $this->actingAs($user)->get(route('exams.start', $exam))->assertOk();
        $attempt = Attempt::where('exam_id', $exam->id)->firstOrFail();

        $this->post(route('exams.submit', $exam), [
            'answers' => [$question->id => 'FUNGSI jantung adalah mengalirkan darah ke seluruh tubuh!!!'],
        ])->assertRedirect(route('attempts.result', $attempt));

        $answer = AttemptAnswer::where('attempt_id', $attempt->id)->where('question_id', $question->id)->firstOrFail();
        $this->assertSame('auto_graded', $answer->essay_status);
        $this->assertSame(100.0, (float) $answer->essay_score);
        $this->assertNotNull($answer->essay_evaluation);
    }

    public function test_owner_can_save_manual_essay_score_without_overwriting_automatic_score(): void
    {
        $user = User::factory()->create();
        $set = QuestionSet::create(['user_id' => $user->id, 'title' => 'Paket Essay Manual']);
        $question = $set->questions()->create([
            'number' => 1, 'position' => 1, 'type' => 'essay',
            'content' => 'Jelaskan fungsi jantung.',
            'essay_config' => ['rubric' => [
                ['name' => 'Konsep', 'weight' => 100, 'keywords' => ['jantung', 'darah']],
            ]],
        ]);
        $exam = Exam::create([
            'user_id' => $user->id, 'question_set_id' => $set->id,
            'title' => 'Ujian Essay Manual', 'duration_minutes' => 30,
        ]);
        $attempt = Attempt::create([
            'exam_id' => $exam->id, 'user_id' => $user->id,
            'started_at' => now()->subMinute(), 'submitted_at' => now(),
        ]);
        $answer = AttemptAnswer::create([
            'attempt_id' => $attempt->id, 'question_id' => $question->id,
            'answer' => 'Jantung memompa darah.', 'essay_score' => 80,
            'essay_status' => 'auto_graded', 'question_snapshot' => ['type' => 'essay'],
        ]);

        $this->actingAs($user)->post(route('attempt-answers.essay-review', $answer), [
            'essay_manual_score' => 95,
            'essay_manual_feedback' => 'Penjelasan sudah lengkap.',
        ])->assertRedirect(route('attempts.result', $attempt));

        $answer->refresh();
        $this->assertSame(80.0, (float) $answer->essay_score);
        $this->assertSame(95.0, (float) $answer->essay_manual_score);
        $this->assertSame('manually_graded', $answer->essay_status);
        $this->assertNotNull($answer->essay_reviewed_at);
    }
}
