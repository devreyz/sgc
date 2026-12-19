<?php

namespace App\Services\DotAssistant;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class DotSession
{
    public function __construct(private ActionRegistry $registry, private IntentResolver $resolver) {}

    public function handle(DotContext $ctx, array $request): array
    {
        $key = 'dot-turn:'.$ctx->key;
        $saved = Cache::get($key);
        $state = $saved ? json_decode(Crypt::decryptString($saved), true, flags: JSON_THROW_ON_ERROR) : [];
        $mode = $request['mode'];
        $project = (int) ($request['project'] ?? 0);
        if ($project && ($mode === 'manual' || $project !== ($state['pageProject'] ?? null))) {
            $state = ['project' => $project, 'pageProject' => $project];
        }
        $state += ['date' => $ctx->today];
        $actions = $this->registry->available($ctx);
        $page = explode('.', $request['page'] ?? 'home')[0];
        $examples = collect($actions)->sortByDesc(fn ($a) => in_array($page, $a['pages']))->pluck('examples')->flatten()->values()->all();
        $links = [['label'=>'Início', 'url'=>$ctx->request->attributes->has('member_identity') ? $ctx->url('associate.dashboard') : route('home')]];
        foreach (['member' => ['associate.deliveries', 'Minhas entregas'], 'deliveries' => ['delivery.dashboard', 'Entregas'], 'products' => ['product-prices.index', 'Produtos e preços'], 'orders' => ['provider.orders', 'Ordens de serviço']] as $permission => [$route,$label]) {
            if (isset($ctx->permissions[$permission])) {
                $links[] = ['url' => $ctx->url($route), 'label' => $label];
            }
        }
        if (isset($ctx->permissions['deliveries'])) {
            $links[] = ['url'=>$ctx->url('delivery.projects-list'), 'label'=>'Projetos'];
        }
        if (isset($state['turn']) && $state['turn']['expires'] < time()) {
            unset($state['turn'], $state['query']);
        }
        $turn = $state['turn'] ?? null;
        if (! $turn && ! empty($request['date']) && $mode === 'open') {
            $state['date'] = $request['date'];
        }
        $base = ['examples' => $examples, 'links' => $links, 'operational' => isset($ctx->permissions['deliveries']) && ($page === 'delivery' || isset($state['project']))];
        $reply = ['message' => 'Como posso ajudar?', 'type' => 'result'];
        if ($mode === 'clear') {
            Cache::forget($key);

            return $base + ['message' => 'Contexto limpo.', 'date' => $ctx->today];
        }
        if (in_array($mode, ['confirm', 'status'])) {
            $token = $request['token'] ?? '';
            abort_unless($token && isset($ctx->permissions['deliveries']), 403);
            $prior = DB::table('dot_operations')->where('id', $token)->where('scope', $ctx->key)->first();
            if ($prior) {
                $ref = json_decode($prior->reference, true);

                return $base + ['message' => 'Operação já registrada. Nenhum lançamento repetido.', 'saved' => $ref, 'date' => $state['date']];
            }
            if ($mode === 'status') {
                return $base + ['message' => 'Sem registro confirmado. Reabra a proposta antes de tentar novamente.'];
            }
            abort_unless($turn && ($turn['token'] ?? null) === $token && isset($turn['digest']) && $turn['expires'] >= time() &&
                ($actions[$turn['action']]['risk'] ?? null) === 'write', 409, 'Proposta expirada ou substituída. Revise novamente.');
            $ref = DB::transaction(function () use ($ctx, $turn, $token) {
                DB::table('dot_operations')->insert(['id' => $token, 'scope' => $ctx->key, 'tenant_id' => $ctx->tenant->id, 'user_id' => $ctx->request->user()->id,
                    'created_at' => now(), 'action' => $turn['action'], 'reference' => '{}']);
                $ref = app(DeliveryActions::class)->commit($ctx, $turn['action'], $turn['input'], $turn['digest'], $token);
                DB::table('dot_operations')->where('id', $token)->update(['reference' => json_encode($ref)]);

                return $ref;
            });
            $state['recent'] = array_intersect_key($turn['input'], array_flip(['project', 'associate', 'product', 'day', 'receipt']));
            if (isset($ref['receipt'])) {
                $state['recent']['receipt'] = $ref['receipt'];
            }
            unset($state['turn']);
            $reply = ['message' => $ref['message'], 'saved' => $ref, 'type' => 'result'];
            try {
                $summary = $this->registry->execute($ctx, 'deliveries.summary', $state['recent'] + ['text' => 'saldo']);
                $reply['message'] .= "\n".$summary['message'];
                $reply += $summary;
            } catch (\Throwable $error) {
                report($error);
                $reply['message'] .= ' Abra os registros para atualizar o saldo.';
            }
        } elseif ($mode === 'cancel' || $mode === 'correct') {
            if ($mode === 'cancel') {
                unset($state['turn']);
            } elseif ($turn) {
                unset($state['turn']['digest'],$state['turn']['token']);
                $state['turn']['field'] = 'quantity';
            }
            $reply['message'] = $mode === 'cancel' ? 'Proposta cancelada.' : 'Informe a correção, por exemplo “corrige para 35”.';
        } elseif ($mode === 'open' && ! $turn && (! $project || ! isset($actions['deliveries.summary']))) {
            if ($state['recent'] ?? null) {
                $reply['message'] = 'Você pode continuar a consulta anterior ou limpar o contexto.';
            }
        } else {
            $parsed = $this->resolver->parse($request['command'] ?? '', $ctx->today);
            $text = $parsed['text'];
            if ($mode === 'ask' && preg_match('/\b(?:nao|nunca|evite|desista|cancelar|cancele)\b/', $text)) {
                unset($state['turn']);
                Cache::put($key, Crypt::encryptString(json_encode($state, JSON_THROW_ON_ERROR)), now()->addMinutes(10));
                return $base + ['type'=>'result', 'message'=>$turn ? 'Proposta cancelada.' : 'Nenhuma ação realizada.', 'date'=>$state['date']];
            }
            $action = $this->registry->resolve($actions, $text);
            $input = $parsed;
            $continuation = false;
            if ($mode === 'ask' && ! $turn && isset($state['query']) &&
                isset($actions[$state['query']['action']]) && $actions[$state['query']['action']]['risk'] === 'read' &&
                (! $action || ($action === 'deliveries.summary' && preg_match('/\b(?:semana|mes|pendentes?|aprovadas|entregas|distribuicoes)\b/', $text)) ||
                    ($action === 'deliveries.project' && str_starts_with($text, 'e ')))) {
                $follow = $this->resolver->followUp($state['query'], $parsed);
                if ($follow) {
                    [$action, $input] = $follow;
                    $continuation = true;
                }
            }
            if ($mode === 'ask' && isset($turn['field']) && ! empty($turn['options']) &&
                preg_match('/^(?:a |o )?(?:(?:opcao|numero|opcao numero) (\d+)|(primeir|segund|terceir|quart|quint)[ao](?: opcao)?)$/', $text, $choice)) {
                $index = isset($choice[2]) ? array_search($choice[2], ['primeir','segund','terceir','quart','quint'], true) : (int) $choice[1] - 1;
                abort_unless(isset($turn['options'][$index]), 422, 'Escolha uma das opções exibidas.');
                $mode = 'choose';
                $request['value'] = $turn['options'][$index];
                $request['token'] = $turn['token'];
            }
            if ($mode === 'ask' && ($turn['field'] ?? '') === 'project' && $action === 'deliveries.project' && preg_match('/^(paa|pnae)\b/', $text)) {
                $action = null;
            }
            if ($action === 'products.price' && ! empty($request['table'])) {
                $input['table'] = (int) $request['table'];
            }
            if (! $continuation && $page === 'associate' && isset($actions['member.summary']) && $action === 'deliveries.summary' && ! $this->resolver->filters($text)) {
                $action = 'member.summary';
            }
            if (isset($request['date']) && ! $turn && $mode === 'ask' && $page === 'delivery') {
                $state['date'] = $request['date'];
            }
            $recent = $state['recent'] ?? [];
            if ($mode === 'ask' && ! $turn && ! isset($state['query']) && isset($actions['deliveries.summary']) && $recent && ($parsed['range'] || preg_match('/^e (?:d[aoe]|n[oa]) /', $text)) && ! $action) {
                $action = 'deliveries.summary';
                $input += array_intersect_key($recent, array_flip(['associate','project']));
                $input['day'] = $parsed['day'] ?? $recent['day'] ?? $state['date'];
            }
            if (in_array($mode, ['ask', 'manual', 'date']) && isset($turn['digest'])) {
                unset($state['turn']);
                Cache::put($key, Crypt::encryptString(json_encode($state, JSON_THROW_ON_ERROR)), now()->addMinutes(10));
            }
            if ($mode === 'ask' && in_array($text, ['ajuda','exemplos','o que voce faz'], true) && ! $turn) {
                return $base + ['type'=>'help','message'=>'Toque em uma sugestão ou diga o que deseja fazer.', 'date'=>$state['date']];
            }
            $answering = false;
            if ($mode === 'manual') {
                abort_unless(isset($request['manual'],$actions['deliveries.register']) && $project, 403);
                $m = $request['manual'];
                $action = 'deliveries.register';
                $input = ['manual' => array_intersect_key($m, array_flip(['quality_grade', 'notes', 'project_demand_id'])),
                    'product' => (int) $m['product_id'], 'associate' => (int) $m['associate_id'], 'day' => $m['delivery_date'], 'quantity' => (string) $m['quantity'], 'text' => ''];
            } elseif ($mode === 'date' && !empty($request['date']) && ($turn['action'] ?? '') === 'deliveries.register') {
                $action = $turn['action'];
                $input = $turn['input'];
                $input['day'] = $state['date'] = $request['date'];
                unset($state['recent']);
            } elseif ($mode === 'date' || preg_match('/(?:que dia|qual data|data de registro|registrar para|registre para)/', $text)) {
                $date = $mode === 'date' ? ($request['date'] ?? null) : $parsed['day'];
                if ($date) {
                    $state['date'] = $date;
                    unset($state['turn'],$state['recent'],$state['query']);
                }
                $reply = ['message' => 'Dia de registro · '.Carbon::parse($state['date'])->format('d/m/Y'), 'date' => $state['date'], 'dateChanged' => (bool) $date];
                $action = null;
            } elseif ($mode === 'open' && ! $turn) {
                $action = 'deliveries.summary';
            } elseif ($mode === 'open' || $mode === 'choose' || ($turn && (preg_match('/^(corrig|na verdade|eram |foram )/', $text) || (! $action && isset($turn['field']))))) {
                abort_unless($turn && $turn['expires'] >= time(), 409, 'Essa pergunta expirou. Comece novamente.');
                $answering = true;
                $action = $turn['action'];
                $input = $turn['input'];
                if ($mode !== 'open') {
                    $field = $turn['field'] ?? 'quantity';
                    if (preg_match('/^(corrig|na verdade|eram |foram )/', $text)) {
                        $field = 'quantity';
                    }
                    $value = $mode === 'choose' ? ($request['value'] ?? null) : null;
                    if ($mode === 'choose') {
                        abort_unless(isset($turn['token']) && ($request['token'] ?? '') === ($turn['token'] ?? null) && in_array($value, $turn['options'], true), 409, 'Escolha inválida.');
                    }
                    if ($field === 'quantity') {
                        if ($action === 'distributions.allocate' && str_contains($text, 'para ') && ! str_starts_with($text, 'corrig')) {
                            $input['destinations'] = $this->resolver->destinations($text);
                        }
                        abort_unless($parsed['quantity'], 422, 'Qual a quantidade correta?');
                        $input['quantity'] = $parsed['quantity'];
                        if ($parsed['unit']) {
                            $input['unit'] = $parsed['unit'];
                        }
                        if (! empty($input['destinations'])) {
                            $input['destinations'][0]['quantity'] = $parsed['quantity'];
                        }
                    } elseif ($field === 'customer') {
                        $index = $input['index'];
                        if ($value) {
                            $input['destinations'][$index]['customer_id'] = $value;
                        } else {
                            $input['destinations'][$index]['term'] = $text;
                        }
                    } elseif ($value) {
                        $input[$field] = $value;
                    } elseif ($field === 'project') {
                        $input['projectTerm'] = preg_replace('/^(?:o )?projeto /', '', $text);
                    } elseif (in_array($field, ['product', 'associate'])) {
                        $input[$field.'Term'] = $text;
                    } elseif ($field === 'term') {
                        $input['text'] = $text;
                    } else {
                        $matches = collect($turn['labels'])->filter(fn ($label) => str_contains(IntentResolver::normalize($label), $text));
                        if ($matches->count() === 1) {
                            $input[$field] = (int) $matches->keys()->first();
                        }
                    }
                }
            } elseif ($action !== 'deliveries.project' && preg_match('/^(?:abrir|abra|ir para|va para|acesse) (?:a |o |as |os )?(.+)$/', $text, $target)) {
                if (! $ctx->request->attributes->has('member_identity')) {
                    foreach (app(\App\Services\PortalDirectory::class)->forUser($ctx->request->user(), $ctx->tenant) as $portal) {
                        $links[] = ['label'=>$portal['name'], 'url'=>$portal['url']];
                    }
                }
                foreach ($links as $link) {
                    $destination = ['produtos'=>'produtos e precos', 'ordens'=>'ordens de servico', 'financeiro'=>'gestao financeira', 'mensalidades'=>'contribuicoes da organizacao', 'pdv'=>'pdv ponto de venda', 'portal do membro'=>'membro', 'carteirinha'=>'carteirinhas'][$target[1]] ?? $target[1];
                    if ($destination === IntentResolver::normalize($link['label'])) {
                        return $base + ['message'=>'Abrir '.$link['label'].'?', 'url'=>$link['url'], 'navigation'=>true];
                    }
                }
                return $base + ['message'=>'Escolha um dos acessos disponíveis.', 'items'=>collect($links)->unique('url')->values()->all(), 'navigation'=>true];
            } elseif (in_array($action, ['distributions.allocate','deliveries.edit','deliveries.approve','distributions.edit','distributions.move','deliveries.adjust'], true) || preg_match('/\b(ela|ele|dela|dele)\b/', $text)) {
                if ($parsed['day'] && $parsed['day'] !== ($recent['day'] ?? null)) {
                    unset($recent['receipt'],$recent['day']);
                }
                if ($action === 'deliveries.summary') {
                    unset($recent['receipt'], $recent['product']);
                }
                $input = array_replace($recent, array_filter($parsed, fn ($v) => $v !== null));
                if ($action === 'distributions.allocate') {
                    $input['destinations'] = $this->resolver->destinations($text);
                }
            }
            if (! $action && $mode === 'ask' && isset($actions['member.summary']) && preg_match('/minhas entregas|distribuid|quanto entreguei/', $text)) {
                $action = 'member.summary';
            }
            if ($action) {
                unset($state['turn']);
                Cache::forget($key);
                if ($mode === 'ask' && $action === 'deliveries.summary' && ! $continuation && ! $answering) {
                    $filters = $this->resolver->filters(preg_replace('/^e d[aoe] /', 'entregas de ', $text));
                    if (isset($filters['associateTerm'])) unset($input['associate'], $input['receipt']);
                    if (isset($filters['projectTerm'])) unset($input['project'], $input['receipt'], $state['project'], $state['recent']);
                    $input += $filters;
                }
                if ($action === 'deliveries.project' && $mode === 'ask' && ! $answering) {
                    unset($state['recent'], $state['project']);
                    $input += $this->resolver->filters($text);
                }
                if ($mode === 'ask' && ($actions[$action]['risk'] ?? null) === 'write' && ! $answering && preg_match('/\b(?:projeto |paa\b|pnae\b)/', $text)) {
                    [$projectName, $body] = $this->resolver->projectParts($text);
                    if ($projectName) {
                        unset($input['project'], $input['receipt'], $input['associate'], $input['product'], $state['recent'], $state['project']);
                        $input['projectTerm']=$projectName;
                        $input['text'] = $body;
                        if ($action === 'distributions.allocate') $input['destinations'] = $this->resolver->destinations($input['text']);
                        $input['quantity']=$this->resolver->parse($input['text'], $ctx->today)['quantity'];
                    }
                }
                if ($mode === 'ask' && ! $answering && in_array($action, ['deliveries.adjust','deliveries.approve','deliveries.edit','deliveries.delete','distributions.edit','distributions.delete'],true)) {
                    $person = $this->resolver->filters($input['text'])['associateTerm'] ?? null;
                    if ($person) {
                        unset($input['associate'],$input['receipt'],$input['product']);
                        $input['associateTerm'] = $person;
                    }
                }
                if (! empty($state['project']) && $action !== 'deliveries.project' && ! isset($input['projectTerm'])) {
                    $input['project'] ??= $state['project'];
                }
                $input['day'] ??= $state['date'];
                if ($action === 'member.summary') {
                    unset($input['project'],$input['receipt'],$input['product'],$input['associate']);
                }
                $reply = $this->registry->execute($ctx, $action, $input);
                $reply['type'] ??= 'result';
                if (isset($reply['remember']['project'])) $reply['selectedProject'] = $reply['remember']['project'];
                if ($mode === 'date') $reply['dateChanged'] = true;
                $input = array_replace($input, $reply['remember'] ?? []);
                unset($state['query']);
                if ($reply['type'] === 'result' && in_array($action, ['services.today','member.summary','products.price','products.search','deliveries.summary'], true)
                    && ($action !== 'deliveries.summary' || isset($reply['stats']))) {
                    $state['query'] = ['action'=>$action, 'input'=>array_intersect_key($input,
                        array_flip(['text','range','day','project','associate','product','table']))];
                }
                if (str_starts_with($action, 'deliveries.') || str_starts_with($action, 'distributions.')) {
                    $base['operational'] = true;
                    if (isset($input['project'])) {
                        if (($state['project'] ?? null) !== $input['project']) unset($state['recent']);
                        $state['project'] = $input['project'];
                    }
                    if ($action === 'deliveries.summary' && $reply['type'] === 'result') unset($state['recent']);
                    if ($action === 'deliveries.summary' && $reply['type'] === 'result' && isset($reply['stats'])) {
                        if (! str_contains($input['text'], 'todas') && ($input['range'][0] ?? $input['day']) === ($input['range'][1] ?? $input['day'])) {
                            $reply['suggestions'] = ['Aprovar entrega','Distribuir','Editar entrega','Editar distribuição'];
                        }
                        $state['recent'] = array_intersect_key($input, array_flip(['project', 'associate', 'product', 'day']));
                    }
                }
                if (in_array($reply['type'], ['question', 'preview'])) {
                    $token = (string) Str::uuid();
                    $choices = collect($reply['choices'] ?? []);
                    $state['turn'] = ['action' => $action, 'input' => $input, 'expires' => time() + 300, 'field' => $reply['field'] ?? null,
                        'token' => $token, 'options' => $choices->pluck('value')->all(), 'labels' => $choices->pluck('label', 'value')->all()];
                    if ($reply['type'] === 'preview') {
                        $reply['canCorrect'] = ! in_array($action, ['deliveries.delete','deliveries.approve','distributions.delete','distributions.move','distributions.restore'],true);
                        $state['turn']['digest'] = DeliveryActions::digest($reply);
                        $reply['date'] = $input['day'];
                        $reply['organization'] = $ctx->tenant->name;
                    }
                    $reply['token'] = $token;
                }
            } elseif (! isset($reply['date'])) {
                $reply['message'] = preg_match('/^(oi|ola|ajuda|bom dia|boa tarde|boa noite)$/', $text) ? 'Olá! Toque em um atalho ou use Exemplos para ver o que posso fazer.' : 'Escolha uma ação disponível ou reformule o pedido.';
            }
        }
        Cache::put($key, Crypt::encryptString(json_encode($state, JSON_THROW_ON_ERROR)), now()->addMinutes(10));
        unset($reply['payload'],$reply['remember']);

        return $reply + $base + ['date' => $state['date'], 'inherited' => ! empty($state['recent'])];
    }
}
