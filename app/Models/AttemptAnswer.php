<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AttemptAnswer extends Model
{
    protected $fillable = [
        'attempt_id', 'question_id', 'answer', 'is_correct', 'question_snapshot',
        'essay_score', 'essay_status', 'essay_feedback', 'essay_evaluation', 'essay_manual_score', 'essay_manual_feedback', 'essay_reviewed_at',
    ];

    protected $casts = [
        'is_correct' => 'boolean',
        'question_snapshot' => 'array',
        'essay_score' => 'decimal:2',
        'essay_evaluation' => 'array',
        'essay_manual_score' => 'decimal:2',
        'essay_reviewed_at' => 'datetime',
    ];

    public function question()
    {
        return $this->belongsTo(Question::class);
    }

    public function attempt()
    {
        return $this->belongsTo(Attempt::class);
    }
}
