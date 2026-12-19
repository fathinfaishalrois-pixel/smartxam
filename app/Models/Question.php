<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Question extends Model
{
    protected $fillable = ['question_set_id', 'number', 'position', 'type', 'content', 'explanation', 'essay_config'];

    protected $casts = ['essay_config' => 'array'];

    public function options()
    {
        return $this->hasMany(QuestionOption::class)->orderBy('key');
    }

    public function answerKey()
    {
        return $this->hasOne(AnswerKey::class);
    }
}
