<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('question_sets', function (Blueprint $table) {
            $table->softDeletes();
        });

        Schema::table('questions', function (Blueprint $table) {
            $table->longText('explanation')->nullable();
        });

        Schema::table('attempt_answers', function (Blueprint $table) {
            $table->json('question_snapshot')->nullable();
        });

        // Bekukan data historis yang sudah ada sebelum bank soal dapat diedit.
        DB::table('attempt_answers')->orderBy('id')->chunkById(200, function ($answers) {
            foreach ($answers as $answer) {
                $question = DB::table('questions')->where('id', $answer->question_id)->first();
                if (!$question) {
                    continue;
                }
                $options = DB::table('question_options')->where('question_id', $question->id)->orderBy('key')->get();
                $key = DB::table('answer_keys')->where('question_id', $question->id)->value('correct_option');
                DB::table('attempt_answers')->where('id', $answer->id)->update([
                    'question_snapshot' => json_encode([
                        'number' => $question->number,
                        'type' => $question->type,
                        'content' => $question->content,
                        'options' => $options->map(fn ($option) => [
                            'key' => strtoupper(trim((string) $option->key)),
                            'content' => $option->content,
                        ])->values()->all(),
                        'correct_option' => $key !== null ? strtoupper(trim((string) $key)) : null,
                        'explanation' => $question->explanation,
                    ], JSON_UNESCAPED_UNICODE),
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('attempt_answers', function (Blueprint $table) {
            $table->dropColumn('question_snapshot');
        });
        Schema::table('questions', function (Blueprint $table) {
            $table->dropColumn('explanation');
        });
        Schema::table('question_sets', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};
