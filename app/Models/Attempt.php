<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Attempt extends Model {
    protected $fillable = ['exam_id','user_id','started_at','submitted_at','score','correct_count','graded_count'];
    protected $casts = ['started_at'=>'datetime','submitted_at'=>'datetime'];
    public function exam() { return $this->belongsTo(Exam::class); }
    public function answers() { return $this->hasMany(AttemptAnswer::class); }
}
