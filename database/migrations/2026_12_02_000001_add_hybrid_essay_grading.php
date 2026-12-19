<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->json('essay_config')->nullable();
        });

        Schema::table('attempt_answers', function (Blueprint $table) {
            $table->decimal('essay_score', 5, 2)->nullable();
            $table->string('essay_status', 30)->nullable();
            $table->text('essay_feedback')->nullable();
            $table->json('essay_evaluation')->nullable();
            $table->decimal('essay_manual_score', 5, 2)->nullable();
            $table->text('essay_manual_feedback')->nullable();
            $table->timestamp('essay_reviewed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('attempt_answers', function (Blueprint $table) {
            $table->dropColumn(['essay_score', 'essay_status', 'essay_feedback', 'essay_evaluation', 'essay_manual_score', 'essay_manual_feedback', 'essay_reviewed_at']);
        });

        Schema::table('questions', function (Blueprint $table) {
            $table->dropColumn('essay_config');
        });
    }
};
