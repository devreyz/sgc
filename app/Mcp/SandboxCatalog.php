<?php

namespace App\Mcp;

final class SandboxCatalog
{
    private const DATA = [
        'demo-paa' => [
            'project' => ['id' => 'demo-paa', 'name' => 'PAA Horizonte (fictício)', 'program' => 'PAA'],
            'producers' => [
                ['id' => 'demo-producer-lia', 'name' => 'Produtora Lia (fictícia)'],
                ['id' => 'demo-producer-noa', 'name' => 'Produtor Noa (fictício)'],
            ],
            'products' => [
                ['id' => 'demo-banana', 'name' => 'Banana', 'unit' => 'kg'],
                ['id' => 'demo-alface', 'name' => 'Alface', 'unit' => 'un'],
            ],
            'recipients' => [
                ['id' => 'demo-cedro', 'name' => 'Escola Cedro (fictícia)'],
                ['id' => 'demo-ipe', 'name' => 'Escola Ipê (fictícia)'],
            ],
            'deliveries' => [
                ['id' => 'demo-delivery-a', 'producer_id' => 'demo-producer-lia', 'product_id' => 'demo-banana', 'date' => '2026-11-20', 'quantity' => 40],
                ['id' => 'demo-delivery-b', 'producer_id' => 'demo-producer-noa', 'product_id' => 'demo-alface', 'date' => '2026-11-20', 'quantity' => 20],
            ],
            'distributions' => [
                ['id' => 'demo-distribution-a', 'delivery_id' => 'demo-delivery-a', 'recipient_id' => 'demo-cedro', 'quantity' => 25],
                ['id' => 'demo-distribution-b', 'delivery_id' => 'demo-delivery-a', 'recipient_id' => 'demo-ipe', 'quantity' => 10],
                ['id' => 'demo-distribution-c', 'delivery_id' => 'demo-delivery-b', 'recipient_id' => 'demo-cedro', 'quantity' => 12],
            ],
        ],
        'demo-pnae' => [
            'project' => ['id' => 'demo-pnae', 'name' => 'PNAE Estrela (fictício)', 'program' => 'PNAE'],
            'producers' => [['id' => 'demo-producer-ari', 'name' => 'Produtora Ari (fictícia)']],
            'products' => [['id' => 'demo-abobora', 'name' => 'Abóbora', 'unit' => 'kg']],
            'recipients' => [['id' => 'demo-lago', 'name' => 'Escola Lago (fictícia)']],
            'deliveries' => [
                ['id' => 'demo-delivery-d', 'producer_id' => 'demo-producer-ari', 'product_id' => 'demo-abobora', 'date' => '2026-11-21', 'quantity' => 30],
            ],
            'distributions' => [
                ['id' => 'demo-distribution-d', 'delivery_id' => 'demo-delivery-d', 'recipient_id' => 'demo-lago', 'quantity' => 30],
            ],
        ],
    ];

    public function projects(): array
    {
        return ['dataset' => 'synthetic', 'projects' => array_values(array_column(self::DATA, 'project'))];
    }

    public function project(string $projectId): ?array
    {
        $data = self::DATA[$projectId] ?? null;
        if ($data === null) {
            return null;
        }

        $products = array_column($data['products'], null, 'id');
        $deliveredByProduct = array_fill_keys(array_keys($products), 0);
        $distributedByProduct = $deliveredByProduct;
        $deliveries = array_column($data['deliveries'], null, 'id');
        foreach ($deliveries as $delivery) {
            $deliveredByProduct[$delivery['product_id']] += $delivery['quantity'];
        }
        foreach ($data['distributions'] as $distribution) {
            $productId = $deliveries[$distribution['delivery_id']]['product_id'];
            $distributedByProduct[$productId] += $distribution['quantity'];
        }
        $totals = [];
        foreach ($products as $id => $product) {
            $totals[] = [
                'product_id' => $id,
                'unit' => $product['unit'],
                'received' => $deliveredByProduct[$id],
                'distributed' => $distributedByProduct[$id],
                'remaining' => $deliveredByProduct[$id] - $distributedByProduct[$id],
            ];
        }

        return ['dataset' => 'synthetic'] + $data + ['totals' => $totals];
    }
}
