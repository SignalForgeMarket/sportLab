<?php

use App\Analysis\AnalysisCenter;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\AnalysisCenterController;
use App\Http\Controllers\GameBetController;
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
    Route::get('analysis/favorites', [AnalysisCenterController::class, 'favoritesPage'])->name('analysis.favorites');
    Route::get('analysis/favorites/games', [AnalysisCenterController::class, 'favoriteGames'])->name('analysis.favorites.games');
    Route::get('analysis/export', [AnalysisCenterController::class, 'exportPage'])->name('analysis.export');
    Route::get('analysis/export/leagues', [AnalysisCenterController::class, 'exportLeagues'])->name('analysis.export.leagues');
    Route::get('analysis/export/download', [AnalysisCenterController::class, 'exportDownload'])->name('analysis.export.download');
    Route::get('analysis/{category}', [AnalysisCenterController::class, 'page'])
        ->whereIn('category', AnalysisCenter::CATEGORIES)
        ->name('analysis.sport');
    Route::post('analysis/marks', [GameMarkController::class, 'store'])->name('analysis.marks.store');
    Route::delete('analysis/marks', [GameMarkController::class, 'destroy'])->name('analysis.marks.destroy');
    Route::get('analysis/bets', [GameBetController::class, 'index'])->name('analysis.bets.index');
    Route::post('analysis/bets', [GameBetController::class, 'store'])->name('analysis.bets.store');
    Route::delete('analysis/bets', [GameBetController::class, 'destroy'])->name('analysis.bets.destroy');

    Route::get('admin/users', [UserController::class, 'index'])->name('admin.users.index');
    Route::post('admin/users', [UserController::class, 'store'])->name('admin.users.store');
    Route::put('admin/users/{user}', [UserController::class, 'update'])->name('admin.users.update');
    Route::put('admin/users/{user}/password', [UserController::class, 'password'])->name('admin.users.password');
    Route::delete('admin/users/{user}', [UserController::class, 'destroy'])->name('admin.users.destroy');
});

require __DIR__.'/settings.php';
