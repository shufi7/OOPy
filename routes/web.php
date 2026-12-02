<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\GoogleLoginController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Coding\CodingController;
use App\Http\Controllers\Coding\EditorController;
use App\Http\Controllers\Evaluation\EvaluasiAkhirController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\Learning\DashboardController;
use App\Http\Controllers\Learning\MateriController;
use App\Http\Controllers\Learning\QuizController;
use App\Http\Middleware\EnsureChapterUnlocked;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/materi', [MateriController::class, 'index'])->name('materi.index');
Route::middleware(EnsureChapterUnlocked::class)->group(function () {
    Route::get('/materi/evaluasi-akhir', [EvaluasiAkhirController::class, 'index'])->name('evaluasi.index');
    Route::get('/materi/evaluasi-akhir/ujian', [EvaluasiAkhirController::class, 'exam'])->name('evaluasi.exam');
    Route::get('/materi/evaluasi-akhir/hasil', [EvaluasiAkhirController::class, 'results'])->name('evaluasi.results');
    Route::get('/materi/{slug}', [MateriController::class, 'show'])->name('materi.show');
});
Route::get('/editor', [EditorController::class, 'index'])->name('editor.index');
Route::get('/coding', [CodingController::class, 'index'])->name('coding.index');
Route::get('/coding/{slug}', [CodingController::class, 'show'])->where('slug', 'latihan-[12]')->name('coding.show');
Route::post('/coding/{slug}/submit', [CodingController::class, 'submit'])
    ->where('slug', 'latihan-[12]')->middleware(['auth', 'throttle:6,1'])->name('coding.submit');

Route::middleware('guest')->group(function () {
    Route::get('/auth/google', [GoogleLoginController::class, 'redirect'])->middleware('throttle:10,1')->name('auth.google.redirect');
    Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('/register', [RegisteredUserController::class, 'store'])->name('register.store');
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login.store');
});
Route::get('/auth/google/callback', [GoogleLoginController::class, 'callback'])
    ->middleware('throttle:20,1')->block(30, 10)->name('auth.google.callback');

Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->middleware('auth')->name('logout');

Route::get('/dashboard', [DashboardController::class, 'index'])->middleware('auth')->name('dashboard');

Route::middleware(['auth', EnsureChapterUnlocked::class])->group(function () {
    Route::post('/materi/{slug}/kuis/attempts', [QuizController::class, 'start'])->name('quiz.start');
    Route::post('/materi/{slug}/kuis/attempts/{attempt}/submit', [QuizController::class, 'submit'])->name('quiz.submit');
    Route::get('/materi/{slug}/kuis/progress', [QuizController::class, 'progress'])->name('quiz.progress');
});

require __DIR__.'/admin.php';
require __DIR__.'/final-evaluation.php';
require __DIR__.'/certification.php';
require __DIR__.'/payments.php';
