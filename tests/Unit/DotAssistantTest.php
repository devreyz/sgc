<?php

namespace Tests\Unit;

use App\Services\DotAssistant\ActionRegistry;
use App\Services\DotAssistant\CatalogActions;
use App\Services\DotAssistant\DeliveryActions;
use App\Services\DotAssistant\IntentResolver;
use App\Services\DotAssistant\LotPlanner;
use App\Services\DotAssistant\ServiceActions;
use Tests\TestCase;

class DotAssistantTest extends TestCase
{
    public function test_words_dates_and_units(): void
    {
        $parser = new IntentResolver;
        $input = $parser->parse('Bia entregou noventa e cinco vírgula cinco quilos de polpa de manga ontem', '2026-12-17');
        self::assertSame('95.5', $input['quantity']);
        self::assertSame('kg', $input['unit']);
        self::assertSame('2026-12-16', $input['day']);
        self::assertStringContainsString('polpa de manga', $input['text']);
        $last = $parser->parse('Mostre a semana passada', '2026-12-17');
        self::assertNull($last['day']);
        self::assertSame(['2026-12-07', '2026-12-13'], $last['range']);
        self::assertSame('maco', $parser->parse('2,5 maços', '2026-12-17')['unit']);
    }

    public function test_exact_lots_are_preferred_and_remaining_stock_is_used_once(): void
    {
        $plan = LotPlanner::plan([1 => '50', 2 => '35', 3 => '25'], [
            ['customer_id' => 1, 'quantity' => '60'], ['customer_id' => 2, 'quantity' => null],
        ]);
        self::assertSame(2, $plan[1][0]['customer_id']);
        self::assertSame('50.0000', $plan[1][0]['quantity']);
        self::assertSame(1, $plan[2][0]['customer_id']);
        self::assertSame(1, $plan[3][0]['customer_id']);
    }

    public function test_units_are_checked_for_each_destination(): void
    {
        $parser = new IntentResolver;
        $parts = $parser->destinations('60 kg para a creche e 30 macos para a escola');
        self::assertSame(['kg', 'maco'], array_column($parts, 'unit'));
        self::assertSame(['creche', 'escola'], array_column($parts, 'term'));
        self::assertSame('distributions.allocate', $this->intent('veja o saldo de ontem e prepare a distribuição do que sobrou para a creche'));
        self::assertSame('products.price', $this->intent('Quanto custa a banana?'));
        self::assertSame('services.today', $this->intent('Quais são minhas ordens da semana?'));
        self::assertSame('deliveries.summary', $this->intent('Quanto ela entregou?'));
    }

    public function test_spoken_project_and_farmer_filters_are_independent(): void
    {
        $resolver = new IntentResolver;
        foreach (['Liste as entregas do P A A do agricultor João ontem', 'Entregas do João no projeto PAA', 'Entregas do PAA do João'] as $command) {
            $parsed = $resolver->parse($command, '2026-12-17');
            self::assertSame(['projectTerm'=>'paa','associateTerm'=>'joao'], $resolver->filters($parsed['text']));
        }
        self::assertSame('deliveries.summary',$this->intent('Buscar as entregas do produtor José'));
        self::assertSame('distributions.move',$this->intent('Trocar destino da distribuição'));
        self::assertSame('deliveries.project',$this->intent('Ir para o projeto PNAE'));
    }

    private function intent(string $text): ?string
    {
        $actions = [];
        foreach ([CatalogActions::class, ServiceActions::class, DeliveryActions::class] as $module) {
            foreach ($module::ACTIONS as $key => $definition) {
                $actions[$key] = ['pattern' => $definition[1]];
            }
        }

        return app(ActionRegistry::class)->resolve($actions,IntentResolver::normalize($text));
    }
}
