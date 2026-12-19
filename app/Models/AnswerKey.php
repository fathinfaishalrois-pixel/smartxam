<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class AnswerKey extends Model {
    protected $fillable = ['question_id','correct_option'];
}
