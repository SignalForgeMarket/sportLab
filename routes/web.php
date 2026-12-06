<?php

use App\Analysis\AnalysisCenter;
use App\Http\Controllers\AnalysisCenterController;
use App\Http\Controllers\GameMarkController;
use App\Http\Middleware\EnsureAdmin;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/analysis')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::redirect('dashboard', '/analysis')->name('dashboard');
});

Route::middleware(['auth', 'verified', EnsureAdmin::class])->group(function () {
    Route::redirect('analysis', '/analysis/football')->name('analysis');
    Route::get('analysis/games', [AnalysisCenterController::class, 'games'])->name('analysis.games');
    Route::get('analysis/games/{espnId}', [AnalysisCenterController::class, 'show'])
        ->where('espnId', '\d+')
        ->name('analysis.show');
    Route::get('analysis/{category}', [AnalysisCenterController::class, 'page'])
        ->whereIn('category', AnalysisCenter::CATEGORIES)
        ->name('analysis.sport');
    Route::post('analysis/marks', [GameMarkController::class, 'store'])->name('analysis.marks.store');
    Route::delete('analysis/marks', [GameMarkController::class, 'destroy'])->name('analysis.marks.destroy');
});

require __DIR__.'/settings.php';
