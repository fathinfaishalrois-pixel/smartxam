<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Auth\LocalAuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\QuestionSetController;
use App\Http\Controllers\ExamController;

Route::get('/', fn () => auth()->check()
    ? redirect()->route('dashboard')
    : redirect()->route('login'));

Route::middleware('guest')->group(function () {
    Route::get('/register', [LocalAuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [LocalAuthController::class, 'register'])->name('register.store');
    Route::get('/login', [LocalAuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [LocalAuthController::class, 'login'])->name('login.store');
});

Route::post('/logout', [LocalAuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::get('/imports/create', [ImportController::class, 'create'])->name('imports.create');
    Route::post('/imports/preview', [ImportController::class, 'preview'])->name('imports.preview');
    Route::post('/imports/approve', [ImportController::class, 'approve'])->name('imports.approve');

    Route::get('/question-sets', [QuestionSetController::class, 'index'])->name('question-sets.index');
    Route::get('/question-sets/{questionSet}', [QuestionSetController::class, 'show'])->name('question-sets.show');
    Route::delete('/question-sets/{questionSet}', [QuestionSetController::class, 'destroy'])->name('question-sets.destroy');
    Route::get('/question-sets/{questionSet}/questions/{question}/edit', [QuestionSetController::class, 'edit'])->name('question-sets.questions.edit');
    Route::put('/question-sets/{questionSet}/questions/{question}', [QuestionSetController::class, 'update'])->name('question-sets.questions.update');
    Route::post('/question-sets/{questionSet}/answer-keys', [QuestionSetController::class, 'saveAnswerKeys'])->name('question-sets.answer-keys');

    Route::get('/exams/create/{questionSet}', [ExamController::class, 'create'])->name('exams.create');
    Route::post('/exams/{questionSet}', [ExamController::class, 'store'])->name('exams.store');
    Route::get('/exams/{exam}/start', [ExamController::class, 'start'])->name('exams.start');
    Route::post('/exams/{exam}/submit', [ExamController::class, 'submit'])->name('exams.submit');
    Route::get('/attempts/{attempt}', [ExamController::class, 'result'])->name('attempts.result');
    Route::post('/attempt-answers/{attemptAnswer}/essay-review', [ExamController::class, 'reviewEssay'])->name('attempt-answers.essay-review');
});
