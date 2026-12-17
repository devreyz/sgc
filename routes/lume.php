<?php

use App\Http\Controllers\DotAssistantController;
use App\Http\Middleware\DotScope;
use Illuminate\Support\Facades\Route;

// Supply names at registration time, including when using a compiled collection.
if (! Route::has('dot.turn')) {
    Route::post('/{tenant:slug}/dot', [
        'as' => 'dot.turn',
        'uses' => DotAssistantController::class,
        'middleware' => ['auth', DotScope::class, 'tenant.slug', 'throttle:90,1'],
    ]);
}

if (! Route::has('associate.dot')) {
    Route::post('/{tenant:slug}/associate/dot', [
        'as' => 'associate.dot',
        'uses' => DotAssistantController::class,
        'middleware' => ['associate.portal', 'throttle:90,1'],
    ]);
}
