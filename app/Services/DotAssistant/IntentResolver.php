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

        return self::compact(preg_replace('/[^a-z0-9.\/]+|[.](?!\d)/', ' ', $text));
    }

    private static function compact(string $text): string
    {
        return trim(preg_replace('/\s+/', ' ', $text));
    }

    // Only repair query vocabulary. Never approximate a name, quantity or operation.
    private function queryWords(string $text): string
    {
        if (! preg_match('/\b(?:liste|listar|mostre|mostrar|consultar|buscar|veja|ver|quais|qual|quanto|resumo)\b/', $text)
            || preg_match('/\b(?:entregou|trouxe|recebi|registr\w*|distribu[ai]r?|aprovar|editar|excluir|apagar|remover|alterar|rejeitar|devolver)\b/', $text)) {
            return $text;
        }
        return preg_replace_callback('/\b(liste|listar|mostre|mostrar|consultar|buscar|veja|ver|quais|qual|quanto|resumo) ((?:(?:sao|as|os|meus|minhas|a|o|de|das|dos|do|da) )*)([a-z]{5,15})\b/', static function ($m) {
            $word = $m[3];
            $terms = ['entregas','distribuicoes','projetos','produtos','agenda','ordens','servicos','preco'];
            if (in_array($word, $terms, true) || in_array($word.'s', $terms, true)) return $m[0];
            $matches = [];
            foreach ($terms as $term) {
                if ($word[0] !== $term[0]) continue;
                $distance = levenshtein($term, $word);
                $offset = 0;
                while (isset($word[$offset], $term[$offset]) && $word[$offset] === $term[$offset]) {
                    $offset++;
                }
                $swapped = $distance === 2 && strlen($word) === strlen($term) &&
                    substr_replace($word, strrev(substr($word, $offset, 2)), $offset, 2) === $term;
                if ($distance === 1 || $swapped) $matches[] = $term;
            }

            return count($matches) === 1 ? $m[1].' '.$m[2].$matches[0] : $m[0];
        }, $text);
    }

    public function parse(string $text, string $today): array
    {
        $t = self::normalize($text);
        $t = preg_replace('/^(?:ei |oi )?(?:lume|dot|dote|doti|dodge) /', '', $t);
        $t = self::compact(preg_replace('/\b(?:por favor|por gentileza|pra mim|para mim|faz favor)\b/', ' ', $t));
        $t = preg_replace('/^(?:(?:voce )?(?:poderia|pode|consegue|quero|gostaria de|preciso de|preciso|me|saber|dizer|lume) )+/', '', $t);
        $t = preg_replace('/\b(?:pode|poderia) (listar|mostrar|consultar|buscar|exibir)\b/', '$1', $t);
        $t = preg_replace('/\b(?:me leve|me leva|leve|leva|ir|navegar|va) (?:ate|pra|pro|para) (?:a |o )?/', 'abrir ', $t);
        $t = preg_replace('/^(.+?) (?:abrir|abra|acesse)$/', 'abrir $1', $t);
        $t = preg_replace('/\b(?:distribuicoes|distribuicao) (?:feitas?|realizadas?)\b/', 'distribuicoes', $t);
        $t = preg_replace(['/\bp a a\b/', '/\bp n a e\b/'], ['paa', 'pnae'], $t);
        $t = $this->queryWords($t);
        $date = CarbonImmutable::parse($today);
        $range = null;
        $day = null;
        if (preg_match('/\b(anteontem|ontem|hoje|amanha|\d{1,2}\/\d{1,2}(?:\/\d{4})?)\b/', $t, $m)) {
            $day = match ($m[1]) {
                'anteontem' => $date->subDays(2), 'ontem' => $date->subDay(), 'amanha' => $date->addDay(), 'hoje' => $date,
                default => $this->date($m[1], $date),
            };
            $t = self::compact(preg_replace('/\b(?:de |no dia |do dia |para o dia )?'.preg_quote($m[1], '/').'\b/', ' ', $t));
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
        $t = preg_replace('/\b(?:um|uma) (?=entrega|distribuicao|produto|projeto|ordem|servico|resumo|lista|consulta|registro|busca)/', '', $t);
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
        $t = preg_replace('/\b(?:pra|pro|pros|pras)\b/', 'para', $t);
        $t = preg_replace('/\bpara (?:a |o )?([a-z ]+?) (\d+(?:\.\d+)?(?: ?(?:kg|macos?|pes?|unidades?|litros?|caixas?|un|cx|g|l))?|o restante|o resto)(?= e para |$)/', '$2 para $1', $t);
        preg_match('/\b(\d+(?:\.\d+)?)\s*(kg|macos?|pes?|unidades?|litros?|caixas?|un|cx|g|l)?\b/', $t, $amount);
        $unit = $this->unit($amount[2] ?? null);

        return ['text' => $t, 'day' => $day, 'range' => $range, 'quantity' => $amount[1] ?? null, 'unit' => $unit];
    }

    public function projectParts(string $text): array
    {
        if (preg_match('/\b(?:(?:no|do|para o|pelo|da|na|em) )?(?:projeto )?((?:paa|pnae)\b(?: (?:janeiro|fevereiro|marco|abril|maio|junho|julho|agosto|setembro|outubro|novembro|dezembro))?(?: 20\d\d)?)(?= (?:.+? )?(?:entregou|trouxe)| \d+ kg)/', $text, $m)) {
            return [$m[1], self::compact(str_replace($m[0], ' ', $text))];
        }
        $stop = 'd[aoe] |n[oa] |para |em |agricultor|produtor|associad|entrega|distribu|pendente|aprovad|liste|listar|mostr|consult|veja|buscar|resumo|saldo|quanto|registre|registrar|recebi|lancar|edite|editar|aprovar|aprove|remover|excluir|abra|abrir|semana|mes';
        if (! preg_match('/\b(?:(?:no|do|para o|pelo|da|na|em) )?(?:projeto (?![dn][aoe] )|(?=paa\b|pnae\b))(.+?)(?= (?:'.$stop.')|$)/', $text, $m)) {
            return [null, $text];
        }

        return [trim($m[1]), self::compact(str_replace($m[0], ' ', $text))];
    }

    public function filters(string $text): array
    {
        $filters = [];
        $text = trim(preg_replace('/\b(?:n?ess[ae]|nest[ae]|dest[ae]|est[ae]|da|do)?\s*\b(?:semana|mes)(?: passad[ao])?\b/', '', $text));
        [$project, $text] = $this->projectParts(self::compact($text));
        if ($project) {
            $filters['projectTerm'] = $project;
        }
        $text = self::compact(preg_replace('/\b(?:pendentes?|aprovadas?|realizadas?|feitas?|todas|somente|apenas)\b/', ' ', $text));
        $boundary = 'entregas?|entregou|trouxe|distribuicao|distribuicoes|liste|listar|mostre|mostrar|consultar|veja|buscar|resumo|saldo|quanto|para|que|no|na|em|as|os|eu|quero|preciso|editar|edite|aprovar|aprove|excluir|exclua|apagar|apague|remover|remova|rejeitar|rejeite|devolver|devolva|alterar|altere|corrigir|corrija';
        if (preg_match('/\b(?:agricultora?|produtora?|associad[oa]) (.+?)(?= (?:'.$boundary.')\b|$)/', $text, $m)
            || preg_match('/(?:^|(?:entregas?|distribuicao|distribuicoes|saldo) )d[aoe] (.+?)(?= (?:'.$boundary.')\b|$)/', $text, $m)
            || preg_match('/^(?:quanto |o que |quantos kg )?(?:a |o )?(.+?) (?:entregou|trouxe)\b/', $text, $m)) {
            $name = trim(preg_replace('/ (?:d[aoe]|n[oa]|em|para)$/', '', $m[1]));
            if (! in_array($name, ['', 'semana', 'mes', 'todos', 'projeto', 'dia', 'ela', 'ele', 'dele', 'dela', 'ontem', 'hoje'], true)) {
                $filters['associateTerm'] = $name;
            }
        }

        return $filters;
    }

    public function productTerm(string $text): string
    {
        $text = self::compact(preg_replace('/\b(?:qual|quanto|que|e o preco|precos?|valor|esta custando|esta|custa[m]?|vale|produtos?|buscar|busque|procure|procurar|pesquise|pesquisar|encontre|mostrar|mostre|consultar|ver|diga|informe|temos|sai|saber)\b/', ' ', $text));

        return trim(preg_replace('/^(?:(?:d[aeo]|a|o|as|os|e|para|por)(?: |$))+|(?: (?:d[aeo]|a|o|e|por))+$/', '', $text));
    }

    /** Only fill missing filters of a completed read. Never recycle a write payload. */
    public function followUp(array $previous, array $parsed): ?array
    {
        $action = $previous['action'];
        $text = $parsed['text'];
        $period = $parsed['range'] && preg_match('/^(?:(?:e|agora|so|apenas|somente|de|do|da|na|no|desta|deste|essa|esse|esta|este|semana|mes|passad[ao])(?: |$))*$/', $text);
        $delivery = $action === 'deliveries.summary';
        $status = match ($action) {
            'deliveries.summary', 'member.summary' => 'pendentes?|aprovadas?',
            'services.today' => 'agendadas?|em andamento|concluidas?|canceladas?|enviadas?',
            default => null,
        };
        $tail = preg_replace('/^(?:e |agora |so |apenas |somente )*(?:as |os )?/', '', $text);
        $filter = $status && preg_match('/^(?:'.$status.')$/', $tail);
        $person = $delivery && preg_match('/^(?:d[aoe] |agricultor|produtor|associad)/', $tail);
        $project = $delivery && preg_match('/^(?:n[oa] |d[ao] |para o )?(?:projeto |paa\b|pnae\b)/', $tail);
        $product = in_array($action, ['products.price','products.search'], true) && preg_match('/^e (?:[ao]|d[aoe]) .+/', $text);
        $kind = $delivery && preg_match('/^e (?:as )?(entregas|distribuicoes)$/', $text, $match);
        if (! $period && ! $filter && ! $person && ! $project && ! $product && ! $kind) {
            return null;
        }
        $input = $previous['input'];
        if ($parsed['range']) {
            $input['range'] = $parsed['range'];
            $input['day'] = $parsed['day'];
            $input['text'] = self::compact(preg_replace('/\b(?:todas|proxima)\b/', '', $input['text']));
        }
        if ($kind) {
            $input['text'] = self::compact(preg_replace('/\b(?:entregas|distribuicoes)\b/', '', $input['text']).' '.$match[1]);
        } elseif ($filter) {
            $input['text'] = self::compact(preg_replace('/\b(?:'.$status.'|proxima)\b/', '', $input['text']).' '.$tail);
        } elseif ($product) {
            unset($input['product']);
            $input['text'] = $tail;
        } elseif ($project || $person) {
            $filters = $this->filters($tail);
            if (! $filters) return null;
            if (isset($filters['projectTerm'])) unset($input['project']);
            if (isset($filters['associateTerm'])) unset($input['associate']);
            $input = array_replace($input, $filters);
        }

        return [$action, $input];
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
