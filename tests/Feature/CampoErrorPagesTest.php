<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class CampoErrorPagesTest extends TestCase
{
    public function test_http_errors_show_campo_pages_and_keep_the_http_status(): void
    {
        config(['app.debug' => false]);
        Route::get('/test-campo-error/{status}', function (int $status): never {
            abort($status, 'Detalhe interno do erro', $status === 503 ? ['Retry-After' => '120'] : []);
        });

        foreach ([401, 402, 403, 404, 405, 408, 409, 410, 413, 415, 419, 422, 423, 429, 451, 500, 502, 503, 504, 418, 507] as $status) {
            $response = $this->get('/test-campo-error/'.$status)
                ->assertStatus($status)
                ->assertSee('campo-error-page')
                ->assertSee('Erro '.$status)
                ->assertDontSee('Detalhe interno do erro');

            if ($status === 503) {
                $response->assertHeader('Retry-After', '120');
            }
        }
    }

    public function test_an_unexpected_exception_still_uses_json_for_json_clients(): void
    {
        config(['app.debug' => false]);
        Route::get('/test-campo-server-error', fn () => throw new \RuntimeException('Detalhe interno do erro'));

        $this->get('/test-campo-server-error')
            ->assertStatus(500)
            ->assertSee('Ocorreu um erro no servidor')
            ->assertDontSee('Detalhe interno do erro');
        $this->getJson('/test-campo-server-error')
            ->assertStatus(500)
            ->assertJson(['message' => 'Server Error'])
            ->assertDontSee('campo-error-page');
    }
}
