<?php

namespace Database\Seeders;

use App\Support\CampoProductIcons;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class GlobalProductCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $rows = json_decode(file_get_contents(__DIR__.'/global-products-v1.json'), true, flags: JSON_THROW_ON_ERROR);
        $added = DB::transaction(function () use ($rows) {
            $existing = DB::table('global_products')->select('name', 'code')->lockForUpdate()->get();
            $codes = $existing->pluck('code')->flip();
            $names = $existing->mapWithKeys(fn ($entry) => [mb_strtolower(trim($entry->name)) => true]);
            $pending = [];
            $now = now();
            foreach ($rows as $row) {
                $name = mb_strtolower(trim($row['name']));
                if ($codes->has($row['code']) || $names->has($name)) continue;
                if (CampoProductIcons::resolve($row['icon_key']) === 'produto') {
                    throw new RuntimeException('SVG ausente para '.$row['code']);
                }
                $pending[] = $row + ['active' => true, 'created_at' => $now, 'updated_at' => $now];
                $names->put($name, true);
                $codes->put($row['code'], true);
            }
            foreach (array_chunk($pending, 100) as $batch) DB::table('global_products')->insert($batch);
            return count($pending);
        });
        $this->command?->info("Produtos globais adicionados: {$added}");
    }
}
