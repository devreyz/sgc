<?php

namespace Tests\Feature;

use App\Models\Associate;
use App\Models\Tenant;
use App\Services\MemberCardPdf;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class MemberCardBookletAndErrorViewTest extends TestCase
{
    public function test_booklet_falls_back_to_blank_12_months_when_member_has_no_planned_charges(): void
    {
        $tenant = new Tenant([
            'name' => 'Associação Teste',
            'slug' => 'associacao-teste',
            'active' => true,
        ]);
        $tenant->id = 1;

        $associate = new Associate([
            'nickname' => 'João Teste',
            'member_code' => '000001',
        ]);
        $associate->forceFill(['tenant_id' => 1, 'id' => 1]);

        $pdf = app(MemberCardPdf::class)->booklet($tenant, $associate, 2026, false);

        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertGreaterThan(1000, strlen($pdf));
    }

    public function test_campo_error_view_shows_friendly_422_message_and_hides_500_details(): void
    {
        $html422 = view('errors.campo', [
            'status' => 422,
            'exception' => new HttpException(422, 'Mensagem clara de validação'),
        ])->render();

        $this->assertStringContainsString('Mensagem clara de validação', $html422);

        $html500 = view('errors.campo', [
            'status' => 500,
            'exception' => new HttpException(500, 'SQLSTATE secret stack detail'),
        ])->render();

        $this->assertStringNotContainsString('SQLSTATE secret stack detail', $html500);
        $this->assertStringContainsString('Não conseguimos concluir a operação', $html500);
    }
}
