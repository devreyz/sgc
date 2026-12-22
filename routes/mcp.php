<?php

use App\Http\Controllers\Mcp\McpArtifactController;
use App\Http\Controllers\Mcp\McpOAuthController;
use App\Http\Controllers\Mcp\McpServerController;
use Illuminate\Support\Facades\Route;

// OAuth 2.1 Discovery (RFC 9728 & RFC 8414)
Route::get('/.well-known/oauth-protected-resource', [McpOAuthController::class, 'protectedResourceMetadata'])
    ->name('mcp.oauth.protected-resource');
Route::get('/.well-known/oauth-protected-resource/mcp', [McpOAuthController::class, 'protectedResourceMetadata'])
    ->name('mcp.oauth.protected-resource.mcp');
Route::get('/.well-known/oauth-authorization-server', [McpOAuthController::class, 'authorizationServerMetadata'])
    ->name('mcp.oauth.authorization-server');

// Dynamic Client Registration, Token Exchange & Revocation
Route::options('/mcp/oauth/{any}', [McpOAuthController::class, 'preflight'])
    ->where('any', 'register|token|revoke');
Route::post('/mcp/oauth/register', [McpOAuthController::class, 'register'])
    ->name('mcp.oauth.register');
Route::post('/mcp/oauth/token', [McpOAuthController::class, 'token'])
    ->name('mcp.oauth.token');
Route::post('/mcp/oauth/revoke', [McpOAuthController::class, 'revoke'])
    ->name('mcp.oauth.revoke');

// Ephemeral private report previews, downloads, and single-use proof uploads
Route::get('/mcp/preview/{token}', [McpArtifactController::class, 'preview'])
    ->where('token', 'mcpf_[a-f0-9]{64}')
    ->name('mcp.artifacts.preview');
Route::get('/mcp/files/{token}', [McpArtifactController::class, 'download'])
    ->where('token', 'mcpf_[a-f0-9]{64}')
    ->name('mcp.artifacts.download');
Route::get('/mcp/upload/{token}', [McpArtifactController::class, 'uploadForm'])
    ->where('token', 'mcpu_[a-f0-9]{64}')
    ->name('mcp.artifacts.upload.form');
Route::post('/mcp/upload/{token}', [McpArtifactController::class, 'handleUpload'])
    ->where('token', 'mcpu_[a-f0-9]{64}')
    ->name('mcp.artifacts.upload.store');

// Main MCP Streamable HTTP endpoint (stateless, Bearer OAuth 2.1)
Route::match(['GET', 'POST', 'DELETE', 'OPTIONS'], '/mcp', McpServerController::class)
    ->name('mcp.server');
