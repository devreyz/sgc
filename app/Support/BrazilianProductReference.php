<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Base de referência brasileira para gestão de produtos agrícolas e da agricultura familiar:
 * - Predefinições de unidades de medida comerciais (NF-e / PNAE / PAA)
 * - Códigos fiscais (NCM, CEST, CFOP e Tabela A de Origem da Mercadoria)
 * - Calendário de sazonalidade por macrorregião do Brasil (padrão CONAB / CEAGESP)
 */
final class BrazilianProductReference
{
    public static function units(): array
    {
        return [
            'kg' => 'kg — Quilograma',
            'g' => 'g — Grama',
            'L' => 'L — Litro',
            'mL' => 'mL — Mililitro',
            'un' => 'un — Unidade',
            'maço' => 'maço — Maço',
            'pé' => 'pé — Pé',
            'dz' => 'dz — Dúzia',
            'cx' => 'cx — Caixa',
            'pct' => 'pct — Pacote',
            'Pct 500g' => 'Pct 500g — Pacote 500g',
            'Pct 250g' => 'Pct 250g — Pacote 250g',
            'Pct 100g' => 'Pct 100g — Pacote 100g',
            'sc' => 'sc — Saca / Saco',
            'bd' => 'bd — Bandeja',
            'pt' => 'pt — Pote',
            'lt' => 'lt — Lata',
            'fr' => 'fr — Frasco',
            'fd' => 'fd — Fardo',
        ];
    }

    public static function fiscalOrigins(): array
    {
        return [
            0 => '0 — Nacional (exceto códigos 3, 4, 5 e 8)',
            1 => '1 — Estrangeira (importação direta)',
            2 => '2 — Estrangeira (adquirida no mercado interno)',
            3 => '3 — Nacional com conteúdo de importação > 40% e ≤ 70%',
            4 => '4 — Nacional (processos produtivos básicos)',
            5 => '5 — Nacional com conteúdo de importação ≤ 40%',
            6 => '6 — Estrangeira (sem similar nacional, CAMEX)',
            7 => '7 — Estrangeira (mercado interno, sem similar nacional)',
            8 => '8 — Nacional com conteúdo de importação > 70%',
        ];
    }

    public static function commonCfops(): array
    {
        return [
            '5101' => '5101 — Venda de produção própria (no estado)',
            '5102' => '5102 — Venda de mercadoria adquirida (no estado)',
            '5103' => '5103 — Venda de produção efetuada fora do estabelecimento',
            '5104' => '5104 — Venda de mercadoria adquirida efetuada fora do estabelecimento',
            '5405' => '5405 — Venda com ST já retida anteriormente',
            '5910' => '5910 — Remessa em bonificação, doação ou brinde',
            '5949' => '5949 — Outra saída de mercadoria não especificada',
            '6101' => '6101 — Venda de produção própria (outro estado)',
            '6102' => '6102 — Venda de mercadoria adquirida (outro estado)',
        ];
    }

    public static function normalizeDigits(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $digits = preg_replace('/\D+/', '', $value);

        return ($digits !== null && $digits !== '') ? $digits : null;
    }

    public static function normalizeGtin(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }
        if (mb_strtoupper($trimmed) === 'SEM GTIN') {
            return 'SEM GTIN';
        }
        $cleaned = preg_replace('/[\s\-]+/', '', $trimmed);

        return ($cleaned !== null && $cleaned !== '') ? $cleaned : null;
    }

    /**
     * Valida GTIN/EAN (8, 12, 13 ou 14 dígitos) pelo dígito verificador GS1 Módulo 10,
     * aceitando também vazio ou "SEM GTIN" (regra NF-e 4.00 / NT 2021.003).
     */
    public static function isValidGtin(?string $value): bool
    {
        $normalized = self::normalizeGtin($value);
        if ($normalized === null || $normalized === 'SEM GTIN') {
            return true;
        }
        if (! preg_match('/^\d{8}$|^\d{12}$|^\d{13}$|^\d{14}$/', $normalized)) {
            return false;
        }
        $length = strlen($normalized);
        $checkDigit = (int) $normalized[$length - 1];
        $sum = 0;
        $weight = 3;
        for ($i = $length - 2; $i >= 0; $i--) {
            $sum += ((int) $normalized[$i]) * $weight;
            $weight = $weight === 3 ? 1 : 3;
        }
        $expected = (10 - ($sum % 10)) % 10;

        return $checkDigit === $expected;
    }

    public static function regions(): array
    {
        return [
            'N' => 'Norte',
            'NE' => 'Nordeste',
            'CO' => 'Centro-Oeste',
            'SE' => 'Sudeste',
            'S' => 'Sul',
        ];
    }

    public static function regionForState(?string $uf): string
    {
        $state = mb_strtoupper(trim((string) $uf));

        return match (true) {
            in_array($state, ['AC', 'AM', 'AP', 'PA', 'RO', 'RR', 'TO'], true) => 'N',
            in_array($state, ['AL', 'BA', 'CE', 'MA', 'PB', 'PE', 'PI', 'RN', 'SE'], true) => 'NE',
            in_array($state, ['DF', 'GO', 'MS', 'MT'], true) => 'CO',
            in_array($state, ['PR', 'RS', 'SC'], true) => 'S',
            default => 'SE',
        };
    }

    public static function months(): array
    {
        return [
            1 => 'Jan', 2 => 'Fev', 3 => 'Mar', 4 => 'Abr',
            5 => 'Mai', 6 => 'Jun', 7 => 'Jul', 8 => 'Ago',
            9 => 'Set', 10 => 'Out', 11 => 'Nov', 12 => 'Dez',
        ];
    }

    /**
     * Base curada de códigos NCM reais brasileiros para agricultura familiar, hortifruti,
     * laticínios, panificação, polpas, grãos, temperos, carnes, ovos e mel.
     */
    public static function ncmPresets(): array
    {
        return [
            // Folhosas e ervas (Capítulo 07 — TIPI Decreto 11.158/2022)
            ['keys' => ['alface'], 'ncm' => '07051100', 'cest' => null, 'cfop' => '5101', 'unit' => 'maço', 'label' => 'Alface fresca ou refrigerada'],
            ['keys' => ['almeirao', 'escarola'], 'ncm' => '07052900', 'cest' => null, 'cfop' => '5101', 'unit' => 'maço', 'label' => 'Almeirão / escarola fresca'],
            ['keys' => ['rucula'], 'ncm' => '07051900', 'cest' => null, 'cfop' => '5101', 'unit' => 'maço', 'label' => 'Rúcula e outras folhosas'],
            ['keys' => ['espinafre'], 'ncm' => '07097000', 'cest' => null, 'cfop' => '5101', 'unit' => 'maço', 'label' => 'Espinafre fresco'],
            ['keys' => ['couve flor', 'couve-flor', 'brocolis'], 'ncm' => '07041000', 'cest' => null, 'cfop' => '5101', 'unit' => 'un', 'label' => 'Couve-flor / brócolis fresco', 'priority' => 2],
            ['keys' => ['repolho'], 'ncm' => '07049000', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Repolho fresco'],
            ['keys' => ['couve'], 'ncm' => '07049000', 'cest' => null, 'cfop' => '5101', 'unit' => 'maço', 'label' => 'Couve e outras brássicas frescas'],
            ['keys' => ['coentro', 'cebolinha', 'cheiro verde', 'cheiro-verde', 'salsa', 'salsinha', 'hortela', 'agriao'], 'ncm' => '07099990', 'cest' => null, 'cfop' => '5101', 'unit' => 'maço', 'label' => 'Ervas e hortaliças frescas'],
            ['keys' => ['salsao'], 'ncm' => '07094000', 'cest' => null, 'cfop' => '5101', 'unit' => 'maço', 'label' => 'Aipo / salsão fresco'],

            // Legumes e raízes (Capítulo 07)
            ['keys' => ['tomate'], 'ncm' => '07020000', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Tomate fresco ou refrigerado'],
            ['keys' => ['cebola'], 'ncm' => '07031019', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Cebola fresca'],
            ['keys' => ['alho poro', 'alho-poro'], 'ncm' => '07039090', 'cest' => null, 'cfop' => '5101', 'unit' => 'maço', 'label' => 'Alho-poró fresco', 'priority' => 2],
            ['keys' => ['alho'], 'ncm' => '07032090', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Alho fresco ou refrigerado'],
            ['keys' => ['cenoura', 'nabo'], 'ncm' => '07061000', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Cenoura / nabo fresco'],
            ['keys' => ['beterraba', 'rabanete'], 'ncm' => '07069000', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Beterraba / rabanete fresco'],
            ['keys' => ['batata doce', 'batata-doce'], 'ncm' => '07142000', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Batata-doce fresca', 'priority' => 2],
            ['keys' => ['batata inglesa', 'batata'], 'ncm' => '07019000', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Batata fresca ou refrigerada'],
            ['keys' => ['mandioca', 'aipim', 'macaxeira'], 'ncm' => '07141000', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Raiz de mandioca'],
            ['keys' => ['inhame', 'cara'], 'ncm' => '07143000', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Inhame / cará'],
            ['keys' => ['mandioquinha', 'araruta', 'mangarito', 'yacon'], 'ncm' => '07149000', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Outras raízes e tubérculos'],
            ['keys' => ['abobora', 'moranga', 'jerimum', 'abobrinha'], 'ncm' => '07099300', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Abóbora, moranga e abobrinha'],
            ['keys' => ['chuchu', 'quiabo', 'jilo', 'maxixe'], 'ncm' => '07099990', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Hortaliça fresca'],
            ['keys' => ['pepino'], 'ncm' => '07070000', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Pepino fresco'],
            ['keys' => ['pimentao', 'pimenta biquinho', 'pimenta-biquinho', 'pimenta de cheiro', 'pimenta-de-cheiro'], 'ncm' => '07096000', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Pimentão / pimenta fresca'],
            ['keys' => ['berinjela'], 'ncm' => '07093000', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Berinjela fresca'],
            ['keys' => ['vagem', 'feijao-verde', 'feijao verde'], 'ncm' => '07082000', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Vagem / feijão-verde fresco'],
            ['keys' => ['milho verde'], 'ncm' => '07099911', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Milho verde fresco'],

            // Frutas frescas (Capítulo 08 — TIPI Decreto 11.158/2022, sem código extinto 08109000)
            ['keys' => ['banana da terra', 'banana-da-terra'], 'ncm' => '08031000', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Banana-da-terra fresca', 'priority' => 2],
            ['keys' => ['banana'], 'ncm' => '08039000', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Banana fresca'],
            ['keys' => ['figo'], 'ncm' => '08042010', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Figo fresco'],
            ['keys' => ['abacaxi'], 'ncm' => '08043000', 'cest' => null, 'cfop' => '5101', 'unit' => 'un', 'label' => 'Abacaxi fresco'],
            ['keys' => ['abacate'], 'ncm' => '08044000', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Abacate fresco'],
            ['keys' => ['goiaba'], 'ncm' => '08045010', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Goiaba fresca'],
            ['keys' => ['manga'], 'ncm' => '08045020', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Manga fresca'],
            ['keys' => ['laranja'], 'ncm' => '08051000', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Laranja fresca'],
            ['keys' => ['tangerina', 'mexerica', 'bergamota', 'pokan', 'ponkan'], 'ncm' => '08052100', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Tangerina / mexerica fresca'],
            ['keys' => ['limao'], 'ncm' => '08055000', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Limão fresco'],
            ['keys' => ['uva'], 'ncm' => '08061000', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Uva fresca'],
            ['keys' => ['melancia'], 'ncm' => '08071100', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Melancia fresca'],
            ['keys' => ['melao'], 'ncm' => '08071900', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Melão fresco'],
            ['keys' => ['mamao'], 'ncm' => '08072000', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Mamão fresco'],
            ['keys' => ['maca'], 'ncm' => '08081000', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Maçã fresca'],
            ['keys' => ['pera'], 'ncm' => '08083000', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Pera fresca'],
            ['keys' => ['cereja'], 'ncm' => '08092900', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Cereja fresca'],
            ['keys' => ['pessego', 'nectarina'], 'ncm' => '08093000', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Pêssego / nectarina fresca'],
            ['keys' => ['ameixa'], 'ncm' => '08094000', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Ameixa fresca'],
            ['keys' => ['morango'], 'ncm' => '08101000', 'cest' => null, 'cfop' => '5101', 'unit' => 'bd', 'label' => 'Morango fresco'],
            ['keys' => ['amora', 'framboesa'], 'ncm' => '08102000', 'cest' => null, 'cfop' => '5101', 'unit' => 'bd', 'label' => 'Amora / framboesa fresca'],
            ['keys' => ['groselha'], 'ncm' => '08103000', 'cest' => null, 'cfop' => '5101', 'unit' => 'bd', 'label' => 'Groselha fresca'],
            ['keys' => ['mirtilo'], 'ncm' => '08104000', 'cest' => null, 'cfop' => '5101', 'unit' => 'bd', 'label' => 'Mirtilo fresco'],
            ['keys' => ['kiwi'], 'ncm' => '08105000', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Kiwi fresco'],
            ['keys' => ['caqui'], 'ncm' => '08107000', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Caqui fresco'],
            ['keys' => ['carambola'], 'ncm' => '08109011', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Carambola fresca'],
            ['keys' => ['graviola', 'pinha', 'araticum'], 'ncm' => '08109012', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Anonas frescas (graviola/pinha/araticum)'],
            ['keys' => ['jaca'], 'ncm' => '08109013', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Jaca fresca'],
            ['keys' => ['lichia'], 'ncm' => '08109014', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Lichia fresca'],
            ['keys' => ['maracuja'], 'ncm' => '08109015', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Maracujá fresco'],
            ['keys' => ['pitaya', 'pitaia'], 'ncm' => '08109016', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Pitaya fresca'],
            ['keys' => ['tamarindo'], 'ncm' => '08109017', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Tamarindo fresco'],
            ['keys' => ['acerola', 'caju', 'acai', 'cupuacu', 'pitanga', 'jabuticaba', 'pequi', 'pupunha', 'tucuma', 'umbu', 'caja', 'seriguela', 'roma', 'murici', 'mangaba', 'buriti', 'bacuri', 'bacaba', 'cagaita', 'cambuci', 'camu-camu', 'abiu', 'jucara', 'sapoti', 'jenipapo', 'pitomba', 'uvaia', 'inga', 'jambo', 'grumixama', 'guabiroba', 'macauba'], 'ncm' => '08109090', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Outras frutas frescas'],
            ['keys' => ['coco verde', 'coco'], 'ncm' => '08011900', 'cest' => null, 'cfop' => '5101', 'unit' => 'un', 'label' => 'Coco verde / seco'],

            // Polpas e frutas congeladas (entendimento RFB Cosit: 0811)
            ['keys' => ['polpa de morango', 'morango congelado'], 'ncm' => '08111000', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Morango / polpa congelada', 'priority' => 3],
            ['keys' => ['polpa de amora', 'polpa de framboesa', 'polpa de frutas vermelhas', 'amora congelada', 'framboesa congelada', 'frutas vermelhas congeladas'], 'ncm' => '08112000', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Frutas vermelhas / polpa congelada', 'priority' => 3],
            ['keys' => ['polpa'], 'ncm' => '08119000', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Polpa de fruta congelada (não pasteurizada)', 'priority' => 2],
            ['keys' => ['congelado', 'congelada'], 'ncm' => '08119000', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Fruta congelada', 'priority' => 2],

            // Laticínios (Convênio ICMS 142/2018 Anexo XVII)
            ['keys' => ['leite uht', 'leite longa vida'], 'ncm' => '04012010', 'cest' => '1701600', 'cfop' => '5101', 'unit' => 'L', 'label' => 'Leite UHT / longa vida', 'priority' => 2],
            ['keys' => ['leite em po'], 'ncm' => '04022110', 'cest' => '1701200', 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Leite em pó integral', 'priority' => 2],
            ['keys' => ['creme de leite'], 'ncm' => '04014029', 'cest' => '1701900', 'cfop' => '5101', 'unit' => 'un', 'label' => 'Creme de leite', 'priority' => 2],
            ['keys' => ['leite'], 'ncm' => '04012090', 'cest' => null, 'cfop' => '5101', 'unit' => 'L', 'label' => 'Leite pasteurizado / in natura'],
            ['keys' => ['iogurte', 'bebida lactea'], 'ncm' => '04032000', 'cest' => '1702100', 'cfop' => '5101', 'unit' => 'L', 'label' => 'Iogurte / bebida láctea', 'priority' => 2],
            ['keys' => ['coalhada'], 'ncm' => '04039000', 'cest' => '1702200', 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Coalhada', 'priority' => 2],
            ['keys' => ['requeijao'], 'ncm' => '04061090', 'cest' => '1702300', 'cfop' => '5101', 'unit' => 'pt', 'label' => 'Requeijão e similares', 'priority' => 2],
            ['keys' => ['mucarela', 'mussarela'], 'ncm' => '04061010', 'cest' => '1702401', 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Queijo muçarela', 'priority' => 3],
            ['keys' => ['queijo minas frescal'], 'ncm' => '04061090', 'cest' => '1702402', 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Queijo minas frescal', 'priority' => 3],
            ['keys' => ['ricota'], 'ncm' => '04061090', 'cest' => '1702403', 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Queijo ricota', 'priority' => 3],
            ['keys' => ['queijo'], 'ncm' => '04069090', 'cest' => '1702400', 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Queijos em geral', 'priority' => 2],
            ['keys' => ['manteiga de garrafa'], 'ncm' => '04059090', 'cest' => '1702502', 'cfop' => '5101', 'unit' => 'fr', 'label' => 'Manteiga de garrafa', 'priority' => 3],
            ['keys' => ['manteiga'], 'ncm' => '04051000', 'cest' => '1702500', 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Manteiga', 'priority' => 2],
            ['keys' => ['doce de leite'], 'ncm' => '19019020', 'cest' => '1702900', 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Doce de leite', 'priority' => 3],

            // Grãos, farinhas e panificação
            ['keys' => ['feijao preto'], 'ncm' => '07133319', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Feijão preto em grão', 'priority' => 2],
            ['keys' => ['feijao branco'], 'ncm' => '07133329', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Feijão branco em grão', 'priority' => 2],
            ['keys' => ['feijao'], 'ncm' => '07133399', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Feijão comum em grão'],
            ['keys' => ['arroz'], 'ncm' => '10063021', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Arroz beneficiado'],
            ['keys' => ['farinha de trigo'], 'ncm' => '11010010', 'cest' => '1704400', 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Farinha de trigo', 'priority' => 3],
            ['keys' => ['farinha de mandioca', 'farinha d agua', 'farinha de puba', 'farinha'], 'ncm' => '11062000', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Farinha de mandioca', 'priority' => 2],
            ['keys' => ['fuba', 'farinha de milho'], 'ncm' => '11022000', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Fubá / farinha de milho', 'priority' => 2],
            ['keys' => ['polvilho', 'goma de tapioca', 'fecula'], 'ncm' => '11081400', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Polvilho / fécula de mandioca', 'priority' => 2],
            ['keys' => ['flocao de milho', 'cuscuz'], 'ncm' => '11041900', 'cest' => null, 'cfop' => '5101', 'unit' => 'pct', 'label' => 'Flocão / cuscuz de milho', 'priority' => 2],
            ['keys' => ['macarrao'], 'ncm' => '19021900', 'cest' => '1704900', 'cfop' => '5101', 'unit' => 'pct', 'label' => 'Massas alimentícias secas', 'priority' => 2],
            ['keys' => ['pao de queijo congelado'], 'ncm' => '19012000', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Massa crua congelada de pão de queijo', 'priority' => 4],
            ['keys' => ['pao de forma'], 'ncm' => '19059010', 'cest' => '1706200', 'cfop' => '5101', 'unit' => 'pct', 'label' => 'Pão de forma', 'priority' => 3],
            ['keys' => ['biscoito', 'bolacha', 'sequilho'], 'ncm' => '19053100', 'cest' => '1705300', 'cfop' => '5101', 'unit' => 'pct', 'label' => 'Biscoitos e bolachas', 'priority' => 2],
            ['keys' => ['pao', 'broa', 'bolo', 'rosca'], 'ncm' => '19059090', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Panificação / bolo caseiro', 'priority' => 2],

            // Carnes, ovos e pescados
            ['keys' => ['carne bovina', 'costela bovina', 'carne moida'], 'ncm' => '02013000', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Carne bovina fresca/resfriada', 'priority' => 2],
            ['keys' => ['carne suina'], 'ncm' => '02031900', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Carne suína fresca/resfriada', 'priority' => 2],
            ['keys' => ['carne caprina'], 'ncm' => '02045000', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Carne caprina', 'priority' => 2],
            ['keys' => ['carne ovina'], 'ncm' => '02042200', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Carne ovina', 'priority' => 2],
            ['keys' => ['carne seca'], 'ncm' => '02102000', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Carne bovina seca/salgada', 'priority' => 2],
            ['keys' => ['figado bovino'], 'ncm' => '02062200', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Fígado bovino', 'priority' => 2],
            ['keys' => ['peito de frango'], 'ncm' => '02071300', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Peito de frango fresco/resfriado', 'priority' => 2],
            ['keys' => ['frango', 'galinha'], 'ncm' => '02071100', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Carne de ave (frango)'],
            ['keys' => ['linguica'], 'ncm' => '16010000', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Enchidos / linguiça', 'priority' => 2],
            ['keys' => ['ovo de codorna'], 'ncm' => '04072900', 'cest' => null, 'cfop' => '5101', 'unit' => 'dz', 'label' => 'Ovos frescos de codorna', 'priority' => 2],
            ['keys' => ['ovo', 'ovos'], 'ncm' => '04072100', 'cest' => null, 'cfop' => '5101', 'unit' => 'dz', 'label' => 'Ovos frescos de galinha'],
            ['keys' => ['file de tilapia'], 'ncm' => '03043100', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Filé de tilápia fresco/resfriado', 'priority' => 3],
            ['keys' => ['tilapia'], 'ncm' => '03027100', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Tilápia fresca/resfriada', 'priority' => 2],
            ['keys' => ['file de peixe', 'file de tambaqui'], 'ncm' => '03043900', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Filé de peixe de água doce', 'priority' => 3],
            ['keys' => ['sardinha em lata'], 'ncm' => '16041310', 'cest' => '1708000', 'cfop' => '5101', 'unit' => 'lt', 'label' => 'Sardinha em conserva (lata)', 'priority' => 3],
            ['keys' => ['peixe', 'tambaqui', 'pacu', 'pintado', 'pirarucu', 'dourado', 'matrinxa'], 'ncm' => '03027900', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Peixe fresco de água doce'],

            // Bebidas, doces e despensa
            ['keys' => ['agua de coco'], 'ncm' => '20098921', 'cest' => '1701100', 'cfop' => '5101', 'unit' => 'L', 'label' => 'Água de coco (Brix <= 7,4)', 'priority' => 3],
            ['keys' => ['suco de laranja'], 'ncm' => '20091200', 'cest' => '1701000', 'cfop' => '5101', 'unit' => 'L', 'label' => 'Suco de laranja', 'priority' => 3],
            ['keys' => ['suco de uva'], 'ncm' => '20096100', 'cest' => '1701000', 'cfop' => '5101', 'unit' => 'L', 'label' => 'Suco de uva', 'priority' => 3],
            ['keys' => ['suco de maca'], 'ncm' => '20097100', 'cest' => '1701000', 'cfop' => '5101', 'unit' => 'L', 'label' => 'Suco de maçã', 'priority' => 3],
            ['keys' => ['suco de abacaxi'], 'ncm' => '20094100', 'cest' => '1701000', 'cfop' => '5101', 'unit' => 'L', 'label' => 'Suco de abacaxi', 'priority' => 3],
            ['keys' => ['suco'], 'ncm' => '20098990', 'cest' => '1701000', 'cfop' => '5101', 'unit' => 'L', 'label' => 'Suco de fruta', 'priority' => 2],
            ['keys' => ['geleia', 'goiabada', 'bananada', 'doce de'], 'ncm' => '20079910', 'cest' => '1709400', 'cfop' => '5101', 'unit' => 'pt', 'label' => 'Geleia / doce de fruta', 'priority' => 2],
            ['keys' => ['acucar cristal', 'acucar demerara', 'acucar mascavo'], 'ncm' => '17011400', 'cest' => '1709900', 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Açúcar de cana', 'priority' => 2],
            ['keys' => ['cafe'], 'ncm' => '09012100', 'cest' => '1709600', 'cfop' => '5101', 'unit' => 'pct', 'label' => 'Café torrado e moído', 'priority' => 2],
            ['keys' => ['extrato de tomate', 'molho de tomate'], 'ncm' => '21032010', 'cest' => null, 'cfop' => '5101', 'unit' => 'un', 'label' => 'Extrato / molho de tomate', 'priority' => 2],
            ['keys' => ['palmito em conserva'], 'ncm' => '20089100', 'cest' => null, 'cfop' => '5101', 'unit' => 'fr', 'label' => 'Palmito em conserva', 'priority' => 2],
            ['keys' => ['mel'], 'ncm' => '04090000', 'cest' => null, 'cfop' => '5101', 'unit' => 'kg', 'label' => 'Mel natural de abelha'],
            ['keys' => ['rapadura'], 'ncm' => '17011400', 'cest' => null, 'cfop' => '5101', 'unit' => 'un', 'label' => 'Rapadura de cana', 'priority' => 2],
            ['keys' => ['colorau', 'corante', 'urucum'], 'ncm' => '09109900', 'cest' => null, 'cfop' => '5101', 'unit' => 'pct', 'label' => 'Colorau / tempero seco', 'priority' => 2],
        ];
    }

    public static function suggestFiscalByName(string $name): ?array
    {
        $normalized = self::normalize($name);
        if ($normalized === '') {
            return null;
        }

        // Produtos beneficiados/processados (maior prioridade) vencem o nome da fruta/raiz crua;
        // em empate de prioridade, vence a frase mais específica (maior comprimento).
        $presets = self::ncmPresets();
        $best = null;
        $bestPriority = 0;
        $bestLength = 0;

        foreach ($presets as $preset) {
            $priority = (int) ($preset['priority'] ?? 1);
            foreach ($preset['keys'] as $keyword) {
                $needle = self::normalize($keyword);
                if (! str_contains($normalized, $needle)) {
                    continue;
                }
                $length = mb_strlen($needle);
                if ($priority > $bestPriority || ($priority === $bestPriority && $length > $bestLength)) {
                    $best = $preset;
                    $bestPriority = $priority;
                    $bestLength = $length;
                }
            }
        }

        return $best;
    }

    /**
     * Sazonalidade mensal (1..12) para agricultura brasileira:
     * Valores: 'high' (Safra/Alta oferta), 'medium' (Oferta regular), 'low' (Entressafra/Preço tende a subir).
     * Padrão base = Sudeste (SE), com ajuste regional climático para N, NE, CO e S.
     */
    public static function seasonalityForProduct(string $name, string $region = 'SE'): ?array
    {
        $normalized = self::normalize($name);
        if ($normalized === '') {
            return null;
        }

        $region = array_key_exists($region, self::regions()) ? $region : 'SE';

        $profiles = [
            // H = high (safra), M = medium (regular), L = low (entressafra)
            ['keys' => ['alface', 'rucula', 'coentro', 'cebolinha', 'cheiro verde', 'salsa'], 'base' => 'MLMMHHHHHHMM', 'tip' => 'Folhosas têm melhor qualidade e menor preço no outono/inverno.'],
            ['keys' => ['couve', 'repolho', 'brocolis', 'couve flor', 'espinafre', 'agriao'], 'base' => 'LLMMHHHHHHMM', 'tip' => 'Brássicas rendem mais em clima ameno; atenção à irrigação no verão.'],
            ['keys' => ['tomate'], 'base' => 'LLMMHHHHHMMM', 'tip' => 'Pico de oferta entre maio e outubro; chuvas elevam custos e perdas.'],
            ['keys' => ['cenoura'], 'base' => 'MMHHHHHHMMMM', 'tip' => 'Melhor oferta no inverno e primavera; estável com irrigação.'],
            ['keys' => ['beterraba'], 'base' => 'MMHHHHHHMMML', 'tip' => 'Boa disponibilidade entre março e setembro.'],
            ['keys' => ['batata doce', 'batata-doce'], 'base' => 'MMHHHHHHMMMM', 'tip' => 'Alta oferta no outono/inverno, ótima para estoques curtos.'],
            ['keys' => ['batata inglesa', 'batata'], 'base' => 'HHMMHHHHHHMM', 'tip' => 'Três safras anuais (águas, seca e inverno) mantêm oferta regular.'],
            ['keys' => ['mandioca', 'aipim', 'macaxeira', 'inhame', 'cara'], 'base' => 'HHHHHHMMMMHH', 'tip' => 'Colheita mais forte no período seco; boa conservação em campo.'],
            ['keys' => ['abobora', 'moranga', 'jerimum'], 'base' => 'HHHHHHMMMMMM', 'tip' => 'Safra principal no primeiro semestre; ótima durabilidade pós-colheita.'],
            ['keys' => ['abobrinha', 'chuchu', 'pepino'], 'base' => 'MHHHMMMHHHMM', 'tip' => 'Boa oferta quase o ano todo, com leve queda no frio intenso.'],
            ['keys' => ['quiabo', 'maxixe'], 'base' => 'HHHHLLLLMHHH', 'tip' => 'Prefere calor; queda acentuada de oferta no inverno.'],
            ['keys' => ['pimentao'], 'base' => 'HHMMMMMHHHHH', 'tip' => 'Alta oferta no verão e primavera.'],
            ['keys' => ['cebola'], 'base' => 'MMMMMHHHHHHL', 'tip' => 'Pico entre junho e novembro com boa estabilidade de preço.'],
            ['keys' => ['alho'], 'base' => 'MMLLLHHHHHMM', 'tip' => 'Safra nacional concentrada no segundo semestre.'],
            ['keys' => ['milho verde'], 'base' => 'HHHMMMMMHHHH', 'tip' => 'Maior oferta no verão e início do outono.'],
            ['keys' => ['feijao'], 'base' => 'HHMMMHHHMMHH', 'tip' => 'Safras escalonadas garantem oferta o ano todo.'],
            ['keys' => ['banana'], 'base' => 'HHHHHMMMMHHH', 'tip' => 'Oferta contínua; leve retração nos meses mais secos/frios.'],
            ['keys' => ['laranja'], 'base' => 'MMMLHHHHHHMM', 'tip' => 'Safra plena entre maio e outubro.'],
            ['keys' => ['limao'], 'base' => 'HHHHHHMMMLHH', 'tip' => 'Alta oferta no verão/outono; preço sobe entre setembro e novembro.'],
            ['keys' => ['tangerina', 'mexerica', 'bergamota', 'pokan'], 'base' => 'LLLHHHHHHMLL', 'tip' => 'Safra concentrada de abril a setembro.'],
            ['keys' => ['abacate'], 'base' => 'MHHHHHMMMLLL', 'tip' => 'Melhor disponibilidade de fevereiro a julho.'],
            ['keys' => ['manga'], 'base' => 'HHLLLLLLLHHH', 'tip' => 'Safra forte no verão e primavera; preços mais baixos de out a jan.'],
            ['keys' => ['goiaba'], 'base' => 'HHHHMMLLLMMH', 'tip' => 'Pico entre janeiro e abril.'],
            ['keys' => ['abacaxi'], 'base' => 'HHMMLLLMMMHH', 'tip' => 'Pico nos meses quentes; mais doce e barato no verão.'],
            ['keys' => ['mamao'], 'base' => 'HHHHMMMMHHHH', 'tip' => 'Produção contínua, mais forte em meses quentes.'],
            ['keys' => ['melancia'], 'base' => 'HHMLLLLLMMHH', 'tip' => 'Safra forte entre novembro e março.'],
            ['keys' => ['melao'], 'base' => 'HHMMLLLLHHHH', 'tip' => 'Alta oferta na primavera/verão, especialmente no Nordeste.'],
            ['keys' => ['maracuja'], 'base' => 'HHHHMMMMLLHH', 'tip' => 'Boa oferta no verão; menor oferta entre julho e outubro.'],
            ['keys' => ['acerola'], 'base' => 'HHHMMMMMMHHH', 'tip' => 'Maior frutificação em períodos quentes e chuvosos.'],
            ['keys' => ['caju'], 'base' => 'MMLLLLLLHHHH', 'tip' => 'Safra concentrada no segundo semestre (setembro a dezembro).'],
            ['keys' => ['morango'], 'base' => 'LLLMMHHHHMML', 'tip' => 'Safra forte no inverno/primavera em regiões frias ou serranas.'],
            ['keys' => ['uva'], 'base' => 'HHMLLLLLMHHH', 'tip' => 'Pico de verão no Sul/Sudeste; oferta estendida no Vale do São Francisco.'],
            ['keys' => ['maca'], 'base' => 'MHHHHHMMMLLL', 'tip' => 'Colheita concentrada entre fevereiro e maio no Sul.'],
            ['keys' => ['coco'], 'base' => 'HHHHMMMMHHHH', 'tip' => 'Alta demanda no verão; boa oferta contínua no Litoral/NE.'],
            ['keys' => ['mel'], 'base' => 'MMHHHHHMMMMM', 'tip' => 'Colheita principal ligada às floradas do outono e primavera.'],
            ['keys' => ['leite', 'queijo', 'iogurte', 'manteiga'], 'base' => 'HHHMMLLLMMHH', 'tip' => 'Safra das águas no verão reduz custo; seca exige suplementação.'],
            ['keys' => ['ovo', 'ovos'], 'base' => 'HHHHHHHHHHHH', 'tip' => 'Produção regular ao longo de todo o ano.'],
            ['keys' => ['polpa', 'farinha', 'colorau', 'corante', 'feijao', 'arroz', 'rapadura'], 'base' => 'HHHHHHHHHHHH', 'tip' => 'Produto beneficiado/seco com oferta estável o ano inteiro.', 'priority' => 2],
        ];

        $matched = null;
        $bestPriority = 0;
        $bestLen = 0;
        foreach ($profiles as $profile) {
            $priority = (int) ($profile['priority'] ?? 1);
            foreach ($profile['keys'] as $key) {
                $needle = self::normalize($key);
                if (! str_contains($normalized, $needle)) {
                    continue;
                }
                $len = mb_strlen($needle);
                if ($priority > $bestPriority || ($priority === $bestPriority && $len > $bestLen)) {
                    $matched = $profile;
                    $bestPriority = $priority;
                    $bestLen = $len;
                }
            }
        }

        if (! $matched) {
            return null;
        }

        // Deslocamento sazonal aproximado conforme região climática brasileira
        $shift = match ($region) {
            'N' => -1,
            'NE' => -2,
            'CO' => 0,
            'S' => 1,
            default => 0,
        };

        $pattern = $matched['base'];
        $monthsMap = [];
        for ($month = 1; $month <= 12; $month++) {
            $idx = (($month - 1) + $shift + 12) % 12;
            $code = $pattern[$idx] ?? 'M';
            $monthsMap[$month] = match ($code) {
                'H' => 'high',
                'L' => 'low',
                default => 'medium',
            };
        }

        // Produtos estáveis não sofrem deslocamento climático
        if ($pattern === 'HHHHHHHHHHHH') {
            $monthsMap = array_fill(1, 12, 'high');
        }

        $currentMonth = (int) now()->month;
        $currentStatus = $monthsMap[$currentMonth] ?? 'medium';

        return [
            'region' => $region,
            'region_label' => self::regions()[$region] ?? $region,
            'months' => $monthsMap,
            'current_month' => $currentMonth,
            'current_status' => $currentStatus,
            'current_label' => match ($currentStatus) {
                'high' => 'Safra',
                'low' => 'Entressafra',
                default => 'Regular',
            },
            'tip' => $matched['tip'],
        ];
    }

    public static function normalize(string $value): string
    {
        return trim(Str::lower(Str::ascii($value)));
    }
}
