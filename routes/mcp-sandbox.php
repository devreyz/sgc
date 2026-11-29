<?php

use App\Http\Controllers\Mcp\SandboxController;
use Illuminate\Support\Facades\Route;

Route::match(['GET', 'POST', 'DELETE'], '/mcp/sandbox', SandboxController::class)
    ->name('mcp.sandbox');

Route::get('/integracoes/mcp-teste', [SandboxController::class, 'panel'])
    ->name('mcp.sandbox.panel');
