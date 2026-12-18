<?php

namespace App\Services\DotAssistant;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

final class IntentResolver
{
    private const NUMBERS = [
        'zero' => 0, 'um' => 1, 'uma' => 1, 'dois' => 2, 'duas' => 2, 'tres' => 3, 'quatro' => 4, 'cinco' => 5, 'seis' => 6, 'sete' => 7, 'oito' => 8, 'nove' => 9,
        'dez' => 10, 'onze' => 11, 'doze' => 12, 'treze' => 13, 'quatorze' => 14, 'catorze' => 14, 'quinze' => 15, 'dezesseis' => 16, 'dezessete' => 17, 'dezoito' => 18, 'dezenove' => 19,
        'vinte' => 20, 'trinta' => 30, 'quarenta' => 40, 'cinquenta' => 50, 'sessenta' => 60, 'setenta' => 70, 'oitenta' => 80, 'noventa' => 90,
        'cem' => 100, 'cento' => 100, 'duzentos' => 200, 'trezentos' => 300, 'quatrocentos' => 400, 'quinhentos' => 500, 'seiscentos' => 600, 'setecentos' => 700, 'oitocentos' => 800, 'novecentos' => 900, 'mil' => 1000,
    ];

    public static function normalize(string $text): string
    {
        $text = Str::lower(Str::ascii($text));
        $text = preg_replace('/(?<=\d),(?=\d)/', '.', $text);

        return trim(preg_replace('/\s+/', ' ', preg_replace('/[^a-z0-9.\/]+|[.](?!\d)/', ' ', $text)));
    }

    public function parse(string $text, string $today): array
    {
        $t = self::normalize($text);
        $t = preg_replace('/^(?:ei |oi )?(?:lume|dot|dote|doti|dodge) /', '', $t);
        $t = preg_replace(['/\bp a a\b/', '/\bp n a e\b/'], ['paa', 'pnae'], $t);
        $date = CarbonImmutable::parse($today);
        $range = null;
        $day = null;
        if (preg_match('/\b(anteontem|ontem|hoje|amanha|\d{1,2}\/\d{1,2}(?:\/\d{4})?)\b/', $t, $m)) {
            $day = match ($m[1]) {
                'anteontem' => $date->subDays(2), 'ontem' => $date->subDay(), 'amanha' => $date->addDay(), 'hoje' => $date,
                default => $this->date($m[1], $date),
            };
            $t = trim(str_replace($m[1], '', $t));
            $day = $day->toDateString();
            $range = [$day, $day];
        } elseif (str_contains($t, 'semana') || str_contains($t, 'mes')) {
            $month = preg_match('/\bmes\b/', $t);
            if ($month || str_contains($t, 'semana')) {
                $start = $month ? $date->startOfMonth() : $date->startOfWeek(CarbonImmutable::MONDAY);
                if (str_contains($t, 'passad')) {
                    $start = $month ? $start->subMonth() : $start->subWeek();
                }
                $range = [$start->toDateString(), ($month ? $start->endOfMonth() : $start->endOfWeek(CarbonImmutable::SUNDAY))->toDateString()];
            }
        }
        $pattern = '(?:'.implode('|', array_keys(self::NUMBERS)).')';
        $t = preg_replace_callback('/\b'.$pattern.'(?: (?:e )?'.$pattern.')*\b/', function ($m) {
            $sum = 0;
            foreach (explode(' ', $m[0]) as $word) {
                if ($word === 'e') {
                    continue;
                }
                $sum = $word === 'mil' ? max(1, $sum) * 1000 : $sum + self::NUMBERS[$word];
            }

            return (string) $sum;
        }, $t);
        $t = preg_replace('/(\d+) virgula (\d+)/', '$1.$2', $t);
        $t = preg_replace('/(\d+) (?:quilos? |kg )?e mei[ao]\b/', '$1.5 kg', $t);
        $t = preg_replace('/\b(?:quilos?|kilos?|quilogramas?|k g)\b/', 'kg', $t);
        $t = preg_replace('/\b(?:pra|pro|pros)\b/', 'para', $t);
        preg_match('/\b(\d+(?:\.\d+)?)\s*(kg|macos?|pes?|unidades?|litros?|caixas?|un|cx|g|l)?\b/', $t, $amount);
        $unit = $this->unit($amount[2] ?? null);

        return ['text' => $t, 'day' => $day, 'range' => $range, 'quantity' => $amount[1] ?? null, 'unit' => $unit];
    }

    public function filters(string $text): array
    {
        $filters = [];
        $text = trim(preg_replace('/\b(?:n?ess[ae]|nest[ae]|dest[ae]|est[ae]|da|do)?\s*\b(?:semana|mes)(?: passad[ao])?\b/', '', $text));
        $text = preg_replace('/\b(paa|pnae) (?:do|da) (?!agricultor|produtor|associad)([a-z])/', '$1 do agricultor $2', $text);
        if (preg_match('/\b(?:projeto (?!s\b)|(?=paa\b|pnae\b))(.+?)(?= (?:do |da |de )?(?:produtor|agricultor|associad[oa]|para |entregas|distribuicoes)|$)/', $text, $m)) {
            $filters['projectTerm'] = trim($m[1]);
            $text = trim(preg_replace('/\s+/', ' ', str_replace($m[0], '', $text)));
            $text = preg_replace('/\b(?:do|da|de|no|na) (d[aoe] )/', '$1', $text);
        }
        if (preg_match('/\b(?:agricultor[a]?|produtor[a]?|associad[oa]|(?:entregas|distribuicoes)(?: pendentes| aprovadas)? d[aoe]) (.+)$/', $text, $m)) {
            $m[1] = preg_replace('/^(?:produtor[a]?|agricultor[a]?|associad[ao]) /', '', $m[1]);
            $name = trim(preg_replace('/ (?:d[aoe]|n[oa]|em|para)$/', '', $m[1]));
            if (! in_array($name, ['', 'semana', 'mes', 'todos', 'projeto', 'dia', 'ontem', 'hoje'], true)) {
                $filters['associateTerm'] = $name;
            }
        }

        return $filters;
    }

    private function unit(?string $unit): ?string
    {
        return match ($unit) {
            'macos','maco' => 'maco', 'pes','pe' => 'pe','unidade','unidades','un' => 'un',
            'litro','litros','l' => 'l','caixa','caixas','cx' => 'cx',default => $unit,
        };
    }

    private function date(string $value, CarbonImmutable $today): CarbonImmutable
    {
        [$d,$m,$y] = array_pad(explode('/', $value), 3, $today->year);
        abort_unless(checkdate((int) $m, (int) $d, (int) $y), 422, 'Confira a data informada.');

        return $today->setDate((int) $y, (int) $m, (int) $d);
    }

    public function destinations(string $text): array
    {
        $parts = preg_split('/\s+e\s+(?=(?:o |a )?(?:\d|rest|saldo|sobra))/', $text);
        $rows = [];
        foreach ($parts as $part) {
            if (! preg_match('/(?:(\d+(?:\.\d+)?)\s*(kg|macos?|pes?|unidades?|litros?|caixas?|un|l|cx|g)?|restante|resto|sobrou|saldo|sobra)\s+(?:para|na|no)\s+(?:(?:o|a) )?(.+)$/', $part, $m)) {
                abort_if(count($parts) > 1, 422, 'Informe a quantidade e o destino de cada parte.');

                continue;
            }
            $rows[] = ['unit' => $this->unit($m[2] ?: null), 'quantity' => $m[1] !== '' ? $m[1] : null, 'term' => trim($m[3])];
        }

        return $rows;
    }
}
