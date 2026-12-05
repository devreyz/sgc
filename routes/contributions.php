<?php

use App\Http\Controllers\ContributionController;
use Illuminate\Support\Facades\Route;

Route::prefix('{tenant:slug}/contributions')->middleware(['auth:web', 'tenant.slug'])->name('contributions.')->group(function () {
    Route::get('/', [ContributionController::class, 'index'])->name('index');
    foreach (['settings', 'plan', 'close', 'enroll', 'generate', 'stop', 'waive', 'receive', 'reverse'] as $action) {
        Route::post('/'.$action, [ContributionController::class, $action])->middleware('throttle:30,1')->name($action);
    }
    Route::get('/mine', [ContributionController::class, 'member'])->name('member');
});
