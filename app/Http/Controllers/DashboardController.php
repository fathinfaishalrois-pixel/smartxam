<?php

namespace App\Http\Controllers;

use App\Models\QuestionSet;
use App\Models\Exam;
use App\Models\Attempt;

class DashboardController extends Controller
{
    public function __invoke()
    {
        $userId = auth()->id();
        return view('dashboard', [
            'setsCount' => QuestionSet::where('user_id', $userId)->count(),
            'examsCount' => Exam::where('user_id', $userId)->count(),
            'attemptsCount' => Attempt::where('user_id', $userId)->count(),
            'recentAttempts' => Attempt::with('exam')->where('user_id', $userId)->latest()->take(5)->get(),
        ]);
    }
}
