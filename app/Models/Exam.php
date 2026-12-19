<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Exam extends Model {
    protected $fillable = ['user_id','question_set_id','title','duration_minutes'];
    public function questionSet() { return $this->belongsTo(QuestionSet::class); }
}
