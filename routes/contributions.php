<?php

use App\Http\Controllers\ContributionController;
use Illuminate\Support\Facades\Route;

Route::prefix('{tenant:slug}/contributions')->middleware(['auth:web', 'tenant.slug'])->name('contributions.')->group(function () {
    Route::get('/', [ContributionController::class, 'index'])->name('index');
    Route::get('/card', [ContributionController::class, 'card'])->name('card');
    Route::get('/card/booklet', [ContributionController::class, 'booklet'])->middleware('throttle.operations:30,1')->name('card.booklet');
    Route::post('/card/issue', [ContributionController::class, 'issueCard'])->middleware('throttle.operations:10,1')->name('card.issue');
    foreach (['settings', 'plan', 'revise', 'close', 'enroll', 'generate', 'stop', 'waive', 'receive', 'reverse'] as $action) {
        Route::post('/'.$action, [ContributionController::class, $action])->middleware('throttle.operations:30,1')->name($action);
    }
});

Route::get('{tenant:slug}/contributions/mine', [ContributionController::class, 'member'])
    ->middleware('associate.portal:membership')->name('contributions.member');
