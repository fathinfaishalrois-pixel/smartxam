<?php

namespace Tests\Feature;

use App\Models\Attempt;
use App\Models\Exam;
use App\Models\QuestionSet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnswerKeyFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_exam_can_be_taken_with_questions_that_have_no_answer_key(): void
    {
        $user = User::factory()->create();
        $set = QuestionSet::create(['user_id' => $user->id, 'title' => 'Paket Campuran']);
        $keyed = $set->questions()->create(['number' => 1, 'position' => 1, 'type' => 'multiple_choice', 'content' => 'Soal berkunci']);
        $keyed->options()->createMany([
            ['key' => 'A', 'content' => 'Salah'],
            ['key' => 'B', 'content' => 'Benar'],
        ]);
        $keyed->answerKey()->create(['correct_option' => 'B']);

        $unkeyed = $set->questions()->create(['number' => 2, 'position' => 2, 'type' => 'multiple_choice', 'content' => 'Soal tanpa kunci']);
        $unkeyed->options()->createMany([
            ['key' => 'A', 'content' => 'Pilihan A'],
            ['key' => 'B', 'content' => 'Pilihan B'],
        ]);

        $exam = Exam::create(['user_id' => $user->id, 'question_set_id' => $set->id, 'title' => 'Ujian Campuran', 'duration_minutes' => 30]);
        $this->actingAs($user);

        $this->get(route('exams.start', $exam))->assertOk()->assertDontSee('Kunci jawaban:');
        $attempt = Attempt::where('exam_id', $exam->id)->firstOrFail();
        $this->get(route('attempts.result', $attempt))->assertNotFound();

        $this->post(route('exams.submit', $exam), ['answers' => [$keyed->id => 'B', $unkeyed->id => 'A']])
            ->assertRedirect(route('attempts.result', $attempt));

        $attempt->refresh();
        $this->assertSame(1, $attempt->graded_count);
        $this->assertSame(1, $attempt->correct_count);
        $this->assertSame(100.0, (float) $attempt->score);
        $this->get(route('attempts.result', $attempt))
            ->assertOk()
            ->assertSee('Kunci jawaban: B')
            ->assertSee('Kunci jawaban belum ditentukan');
    }

    public function test_wrong_answer_is_scored_against_available_key_only(): void
    {
        $user = User::factory()->create();
        $set = QuestionSet::create(['user_id' => $user->id, 'title' => 'Paket Uji']);
        $question = $set->questions()->create(['number' => 1, 'position' => 1, 'type' => 'multiple_choice', 'content' => 'Pilih jawaban']);
        $question->options()->createMany([
            ['key' => 'A', 'content' => 'A'],
            ['key' => 'B', 'content' => 'B'],
        ]);
        $question->answerKey()->create(['correct_option' => 'A']);
        $exam = Exam::create(['user_id' => $user->id, 'question_set_id' => $set->id, 'title' => 'Ujian', 'duration_minutes' => 30]);
        $this->actingAs($user);
        $this->get(route('exams.start', $exam))->assertOk();
        $attempt = Attempt::where('exam_id', $exam->id)->firstOrFail();

        $this->post(route('exams.submit', $exam), ['answers' => [$question->id => 'B']])->assertRedirect();
        $this->assertSame(0, $attempt->fresh()->correct_count);
        $this->assertSame(1, $attempt->fresh()->graded_count);
        $this->assertSame(0.0, (float) $attempt->fresh()->score);
    }

    public function test_import_approval_saves_optional_correct_option(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->withSession([
            'aise_import_draft' => ['title' => 'Draft JSON', 'subject' => 'IPA', 'questions' => [['number' => 1]]],
        ]);
        $this->post(route('imports.approve'), [
            'title' => 'Paket Impor Berkunci',
            'questions' => [[
                'number' => 1,
                'type' => 'multiple_choice',
                'content' => 'Pilih jawaban benar',
                'options' => [
                    ['key' => 'A', 'content' => 'Pilihan A'],
                    ['key' => 'B', 'content' => 'Pilihan B'],
                ],
                'correct_option' => 'b',
                'explanation' => 'Karena pilihan B benar.',
            ]],
        ])->assertRedirect();

        $this->assertDatabaseHas('answer_keys', ['correct_option' => 'B']);
        $this->assertDatabaseHas('questions', ['content' => 'Pilih jawaban benar', 'explanation' => 'Karena pilihan B benar.']);
    }

    public function test_expired_session_is_finalized_without_accepting_late_answers(): void
    {
        $user = User::factory()->create();
        $set = QuestionSet::create(['user_id' => $user->id, 'title' => 'Paket Waktu']);
        $question = $set->questions()->create(['number' => 1, 'position' => 1, 'type' => 'multiple_choice', 'content' => 'Soal bertimer']);
        $question->options()->createMany([
            ['key' => 'A', 'content' => 'A'],
            ['key' => 'B', 'content' => 'B'],
        ]);
        $question->answerKey()->create(['correct_option' => 'A']);
        $exam = Exam::create(['user_id' => $user->id, 'question_set_id' => $set->id, 'title' => 'Ujian Waktu', 'duration_minutes' => 1]);
        $this->actingAs($user);
        $this->get(route('exams.start', $exam))->assertOk();
        $attempt = Attempt::where('exam_id', $exam->id)->firstOrFail();

        $attempt->update(['started_at' => now()->subMinutes(2)]);
        $this->post(route('exams.submit', $exam), ['answers' => [$question->id => 'A']])
            ->assertRedirect(route('attempts.result', $attempt));

        $attempt->refresh();
        $this->assertNotNull($attempt->submitted_at);
        $this->assertSame(0, $attempt->correct_count);
        $this->assertSame(1, $attempt->graded_count);
        $this->assertSame(0.0, (float) $attempt->score);
    }
}
