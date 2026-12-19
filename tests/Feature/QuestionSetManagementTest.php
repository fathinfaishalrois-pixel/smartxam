<?php

namespace Tests\Feature;

use App\Models\Attempt;
use App\Models\Exam;
use App\Models\QuestionSet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuestionSetManagementTest extends TestCase
{
    use RefreshDatabase;

    private function makeSet(User $user): array
    {
        $set = QuestionSet::create(['user_id' => $user->id, 'title' => 'Paket Uji']);
        $question = $set->questions()->create([
            'number' => 1, 'position' => 1, 'type' => 'multiple_choice', 'content' => 'Pertanyaan lama',
        ]);
        $question->options()->createMany([
            ['key' => 'A', 'content' => 'Pilihan A lama'],
            ['key' => 'B', 'content' => 'Pilihan B lama'],
        ]);
        $question->answerKey()->create(['correct_option' => 'B']);
        $exam = Exam::create([
            'user_id' => $user->id, 'question_set_id' => $set->id, 'title' => 'Latihan', 'duration_minutes' => 30,
        ]);

        return [$set, $question, $exam];
    }

    public function test_lowercase_option_and_answer_key_are_graded_consistently(): void
    {
        $user = User::factory()->create();
        [$set, $question, $exam] = $this->makeSet($user);
        $question->options()->delete();
        $question->options()->createMany([
            ['key' => 'a', 'content' => 'Pilihan A'],
            ['key' => 'b', 'content' => 'Pilihan B'],
        ]);
        $question->answerKey()->update(['correct_option' => 'b']);

        $this->actingAs($user)->get(route('exams.start', $exam))->assertOk();
        $attempt = Attempt::where('exam_id', $exam->id)->firstOrFail();

        $this->post(route('exams.submit', $exam), ['answers' => [$question->id => 'b']])
            ->assertRedirect(route('attempts.result', $attempt));

        $this->assertSame(1, $attempt->fresh()->correct_count);
        $this->assertSame(100.0, (float) $attempt->fresh()->score);
    }

    public function test_editing_question_does_not_change_completed_attempt_snapshot(): void
    {
        $user = User::factory()->create();
        [$set, $question, $exam] = $this->makeSet($user);
        $this->actingAs($user)->get(route('exams.start', $exam))->assertOk();
        $attempt = Attempt::where('exam_id', $exam->id)->firstOrFail();
        $this->post(route('exams.submit', $exam), ['answers' => [$question->id => 'B']])->assertRedirect();

        $this->put(route('question-sets.questions.update', [$set, $question]), [
            'type' => 'multiple_choice',
            'content' => 'Pertanyaan baru',
            'options' => [
                ['key' => 'A', 'content' => 'A baru'],
                ['key' => 'B', 'content' => 'B baru'],
            ],
            'correct_option' => 'A',
            'explanation' => 'Pembahasan baru',
        ])->assertRedirect(route('question-sets.show', $set));

        $this->get(route('attempts.result', $attempt))
            ->assertOk()
            ->assertSee('Pertanyaan lama')
            ->assertSee('Pilihan B lama')
            ->assertSee('Kunci jawaban: B')
            ->assertDontSee('Pertanyaan baru');
    }

    public function test_deleting_question_set_archives_it_without_deleting_completed_history(): void
    {
        $user = User::factory()->create();
        [$set, $question, $exam] = $this->makeSet($user);
        $this->actingAs($user)->get(route('exams.start', $exam))->assertOk();
        $attempt = Attempt::where('exam_id', $exam->id)->firstOrFail();
        $this->post(route('exams.submit', $exam), ['answers' => [$question->id => 'B']])->assertRedirect();

        $this->delete(route('question-sets.destroy', $set))->assertRedirect(route('question-sets.index'));
        $this->assertSoftDeleted('question_sets', ['id' => $set->id]);
        $this->assertDatabaseHas('attempts', ['id' => $attempt->id]);
        $this->get(route('attempts.result', $attempt))->assertOk()->assertSee('Pertanyaan lama');
    }

    public function test_question_set_cannot_be_archived_while_attempt_is_active(): void
    {
        $user = User::factory()->create();
        [$set, $question, $exam] = $this->makeSet($user);
        $this->actingAs($user)->get(route('exams.start', $exam))->assertOk();

        $this->from(route('question-sets.show', $set))
            ->delete(route('question-sets.destroy', $set))
            ->assertSessionHasErrors('question_set');

        $this->assertDatabaseHas('question_sets', ['id' => $set->id, 'deleted_at' => null]);
    }
}
