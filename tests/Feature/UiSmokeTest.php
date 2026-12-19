<?php

namespace Tests\Feature;

use App\Models\Attempt;
use App\Models\Exam;
use App\Models\Question;
use App\Models\QuestionSet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class UiSmokeTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private QuestionSet $set;

    private Exam $exam;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['name' => 'Rina Putri']);
        $this->set = QuestionSet::create([
            'user_id' => $this->user->id,
            'title' => 'Latihan Matematika Dasar',
            'subject' => 'Matematika',
            'source_format' => 'uploaded',
        ]);

        $q1 = $this->makeQuestion(1, 'multiple_choice', 'Berapakah 2 + 2?', ['A' => '3', 'B' => '4']);
        $q1->answerKey()->create(['correct_option' => 'B']);
        $q2 = $this->makeQuestion(2, 'multiple_choice', 'Berapakah 3 x 3?', ['A' => '9', 'B' => '6']);
        $q2->answerKey()->create(['correct_option' => 'A']);
        $this->makeQuestion(3, 'essay', 'Jelaskan langkah penjumlahan pecahan.');

        $this->exam = Exam::create([
            'user_id' => $this->user->id,
            'question_set_id' => $this->set->id,
            'title' => 'Simulasi Matematika',
            'duration_minutes' => 45,
        ]);
    }

    private function makeQuestion(int $number, string $type, string $content, array $options = []): Question
    {
        $question = $this->set->questions()->create([
            'number' => $number,
            'position' => $number,
            'type' => $type,
            'content' => $content,
        ]);

        foreach ($options as $key => $option) {
            $question->options()->create(['key' => $key, 'content' => $option]);
        }

        return $question;
    }

    public function test_guest_auth_pages_render(): void
    {
        $this->get(route('login'))->assertOk()->assertSee('Selamat datang kembali');
        $this->get(route('register'))->assertOk()->assertSee('Buat akun lokal');
    }

    public function test_app_pages_render_for_owner(): void
    {
        $this->actingAs($this->user);

        $this->get(route('dashboard'))->assertOk()->assertSee('Ruang belajarmu.')->assertSee('Riwayat pengerjaan');
        $this->get(route('imports.create'))->assertOk()->assertSee('id="dropzone"', false);
        $this->get(route('question-sets.index'))->assertOk()->assertSee('Latihan Matematika Dasar');
        $this->get(route('question-sets.show', $this->set))->assertOk()->assertSee('Kunci jawaban');
        $this->get(route('exams.create', $this->set))->assertOk()->assertSee('Latihan Matematika Dasar')->assertSee('Buat dan mulai latihan');
    }

    public function test_dashboard_links_unsubmitted_attempts_to_resume_and_submitted_attempts_to_result(): void
    {
        $this->actingAs($this->user);

        $activeAttempt = Attempt::create([
            'exam_id' => $this->exam->id,
            'user_id' => $this->user->id,
            'started_at' => now(),
        ]);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Belum dikumpulkan · Lanjutkan sesi')
            ->assertSee(route('exams.start', $this->exam), false)
            ->assertDontSee(route('attempts.result', $activeAttempt), false);

        $activeAttempt->update(['submitted_at' => now()]);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('attempts.result', $activeAttempt), false);
    }

    public function test_exam_room_and_result_flow(): void
    {
        $this->actingAs($this->user);

        $this->get(route('exams.start', $this->exam))
            ->assertOk()
            ->assertSee('Berapakah 2 + 2?')
            ->assertSee('data-question-index', false)
            ->assertDontSee('Kunci jawaban:');

        $answers = $this->set->questions
            ->where('type', 'multiple_choice')
            ->mapWithKeys(fn ($q) => [$q->id => $q->answerKey->correct_option])
            ->all();

        $this->post(route('exams.submit', $this->exam), ['answers' => $answers])
            ->assertRedirect();

        $attempt = Attempt::first();
        $this->assertNotNull($attempt);
        $this->assertSame(100.0, (float) $attempt->score);

        $this->get(route('attempts.result', $attempt))
            ->assertOk()
            ->assertSee('Simulasi Matematika')
            ->assertSee('Tinjau jawaban');
    }

    public function test_import_preview_and_approve_flow(): void
    {
        $this->actingAs($this->user);

        $file = UploadedFile::fake()->createWithContent('soal.md', "1. Apa ibu kota Indonesia?\nA. Jakarta\nB. Bandung\n2. Jelaskan proses fotosintesis.");

        $this->post(route('imports.preview'), ['file' => $file])
            ->assertOk()
            ->assertSee('Periksa hasil pembacaan')
            ->assertSee('Apa ibu kota Indonesia?');

        $this->post(route('imports.approve'), [
            'title' => 'Paket Hasil Impor',
            'questions' => [
                ['number' => 1, 'type' => 'multiple_choice', 'content' => 'Apa ibu kota Indonesia?', 'options' => [
                    ['key' => 'A', 'content' => 'Jakarta'],
                    ['key' => 'B', 'content' => 'Bandung'],
                ]],
                ['number' => 2, 'type' => 'essay', 'content' => 'Jelaskan proses fotosintesis.', 'options' => []],
            ],
        ])->assertRedirect();

        $this->assertDatabaseHas('question_sets', ['title' => 'Paket Hasil Impor', 'user_id' => $this->user->id]);
    }
}
