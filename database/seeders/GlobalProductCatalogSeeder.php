<?php

namespace Database\Seeders;

use App\Support\CampoProductIcons;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class GlobalProductCatalogSeeder extends Seeder
{
    private const FISCAL_COLUMNS = [
        'default_ncm',
        'default_cest',
        'default_cfop',
        'default_fiscal_origin',
        'default_unit',
    ];

    public function run(): void
    {
        $rows = json_decode(file_get_contents(__DIR__.'/global-products-v1.json'), true, flags: JSON_THROW_ON_ERROR);
        $availableFiscalCols = array_values(array_filter(
            self::FISCAL_COLUMNS,
            static fn (string $col): bool => Schema::hasColumn('global_products', $col)
        ));

        $result = DB::transaction(function () use ($rows, $availableFiscalCols) {
            $select = array_merge(['id', 'name', 'code'], $availableFiscalCols);
            $existing = DB::table('global_products')->select($select)->lockForUpdate()->get();
            $byCode = $existing->whereNotNull('code')->keyBy('code');
            $names = $existing->mapWithKeys(fn ($entry) => [mb_strtolower(trim($entry->name)) => true]);
            $pending = [];
            $backfilled = 0;
            $now = now();

            foreach ($rows as $row) {
                $name = mb_strtolower(trim($row['name']));
                $code = $row['code'];

                if ($byCode->has($code)) {
                    if ($availableFiscalCols !== []) {
                        $current = $byCode->get($code);
                        $updates = [];
                        foreach ($availableFiscalCols as $col) {
                            if (array_key_exists($col, $row) && $row[$col] !== null && ($current->$col ?? null) === null) {
                                $updates[$col] = $row[$col];
                            }
                        }
                        if ($updates !== []) {
                            $updates['updated_at'] = $now;
                            DB::table('global_products')->where('id', $current->id)->update($updates);
                            $backfilled++;
                        }
                    }
                    continue;
                }

                if ($names->has($name)) {
                    continue;
                }

                if (CampoProductIcons::resolve($row['icon_key']) === 'produto') {
                    throw new RuntimeException('SVG ausente para '.$code);
                }

                $insert = [
                    'code' => $code,
                    'name' => $row['name'],
                    'category' => $row['category'],
                    'icon_key' => $row['icon_key'],
                    'active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                foreach ($availableFiscalCols as $col) {
                    if (array_key_exists($col, $row)) {
                        $insert[$col] = $row[$col];
                    }
                }

                $pending[] = $insert;
                $names->put($name, true);
            }

            foreach (array_chunk($pending, 100) as $batch) {
                DB::table('global_products')->insert($batch);
            }

            return ['added' => count($pending), 'backfilled' => $backfilled];
        });

        $this->command?->info("Produtos globais adicionados: {$result['added']} | padrões fiscais preenchidos: {$result['backfilled']}");
    }
}
