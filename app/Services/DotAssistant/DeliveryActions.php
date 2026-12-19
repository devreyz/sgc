<?php

namespace App\Services\DotAssistant;

use App\Enums\ProjectStatus;
use App\Models\Associate;
use App\Models\Product;
use App\Models\ProductionDelivery;
use App\Models\ProjectAssociate;
use App\Models\SalesProject;
use App\Services\AssociateProjectLimitService;
use App\Services\DeliveryCommands;
use App\Services\PricingService;
use App\Services\ProjectDistributionCustomerService;
use App\Services\TenantIdentityService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DeliveryActions
{
    public const ACTIONS = [
        'member.summary' => ['member', '/minhas entregas|meus recebimentos/', ['Minhas entregas deste mês'], [], ['range'], 'read', ['associate', 'home']],
        'deliveries.project' => ['deliveries', '/^(?:(?:listar?|liste|mostre|ver|abrir|abra|ir para|va para|navegar ate|acesse) (?:o |os )?)?(?:projetos?|paa|pnae)\b/', ['Listar projetos', 'Abrir projeto PAA'], [], [], 'read', ['delivery','home']],
        'deliveries.delete' => ['deliveries', '/^(?:excluir|remover|apagar) (?:a )?entrega\b/', ['Excluir entrega'], ['project','receipt'], [], 'write', ['delivery']],
        'distributions.delete' => ['deliveries', '/^(?:excluir|remover|apagar) (?:a )?distribuicao\b/', ['Excluir distribuição'], ['project','receipt','distribution'], [], 'write', ['delivery']],
        'deliveries.adjust' => ['deliveries', '/^(?:devolv|rejeit)/', ['Devolver entrega', 'Rejeitar entrega'], ['project','receipt','quantity'], [], 'write', ['delivery']],
        'distributions.restore' => ['deliveries', '/^(?:restaurar|recuperar) (?:a )?distribuicao\b/', ['Restaurar distribuição'], ['project','distribution'], [], 'write', ['delivery']],
        'distributions.move' => ['deliveries', '/^(?:trocar|alterar|mudar) (?:o )?destino/', ['Trocar destino da distribuição'], ['project','receipt','distribution','destination'], [], 'write', ['delivery']],
        'distributions.edit' => ['deliveries', '/^(?:editar|corrigir|alterar) (?:a )?distribuicao/', ['Editar distribuição'], ['project','receipt','quantity'], [], 'write', ['delivery']],
        'distributions.allocate' => ['deliveries', '/(?:distribu(?:ir|a|i |icao (?:do|para))|(?:\d|restante|sobrou|saldo|resto) ?(?:kg )?para )/', ['Distribuir', 'Distribua o restante para a escola'], ['project', 'associate', 'product', 'destinations'], ['day', 'receipt'], 'write', ['delivery']],
        'deliveries.approve' => ['deliveries', '/^(?:aprovar|aprove|aprova)\b/', ['Aprovar entrega'], ['project', 'receipt'], ['day'], 'write', ['delivery']],
        'deliveries.summary' => ['deliveries', '/quanto|saldo|resumo|confer|pendente|mostr|consult|distribuido|distribuicoes|entregas|semana|este mes/', ['Liste as entregas do PAA', 'Listar distribuições', 'Saldo de hoje', 'Quanto a Bia entregou ontem?'], ['project'], ['associate', 'product', 'range'], 'read', ['delivery', 'home']],
        'deliveries.edit' => ['deliveries', '/^editar entrega|^corrig|^na verdade/', ['Editar entrega'], ['project', 'receipt', 'quantity'], [], 'write', ['delivery']],
        'deliveries.register' => ['deliveries', '/\b(?:entregou|recebi|registrar|registre|registra|lancar|lance|nova entrega|trouxe)\b/', ['Registrar entrega', 'Bia entregou 100 quilos de banana ontem'], ['project', 'associate', 'product', 'quantity'], ['day'], 'write', ['delivery']],
    ];

    private function match($list, string $term, callable $names)
    {
        $haystack = ' '.IntentResolver::normalize($term).' ';
        $score = $list->mapWithKeys(function ($item) use ($names, $haystack) {
            $best = 0;
            foreach ($names($item) as $name) {
                $key = IntentResolver::normalize((string) $name);
                if ($key === '') {
                    continue;
                }
                if (str_contains($haystack, ' '.$key.' ')) {
                    $best = max($best, 1000 + strlen($key));
                } elseif (strlen(trim($haystack)) > 1 && str_contains(' '.$key.' ', $haystack)) {
                    $best = max($best, 1);
                }
            }

            return [$item->id => $best];
        });
        $high = $score->max();

        return $list->filter(fn ($i) => $score[$i->id] && $score[$i->id] === $high)->values();
    }

    private function choose($list, string $field, string $question, callable $label): array
    {
        return ActionRegistry::ask($field, $question, $list->take(25)->map(fn ($row) => [
            'label' => $label($row), 'value' => $row->id, 'icon' => $row instanceof Product ? $row->icon_url : null,
        ]));
    }

    public function execute(DotContext $ctx, string $id, array $input, bool $lock = false): array
    {
        $tenant = $ctx->tenant->id;
        $day = $input['day'] ?? $ctx->today;
        $text = $input['text'];
        $mine = $id === 'member.summary';
        $read = $mine || $id === 'deliveries.summary';
        $register = $id === 'deliveries.register';
        $allocate = $id === 'distributions.allocate';
        $project = null;
        $origin = null;
        $product = null;
        $remember = [];
        $projectId = $input['project'] ?? null;
        if (! $mine) {
            $browse = $id === 'deliveries.project';
            $projects = SalesProject::where('tenant_id', $tenant)
                ->when(! $browse && ! $read, fn ($q) => $q->where('status', ProjectStatus::ACTIVE->value))
                ->when($projectId, fn ($q) => $q->whereKey($projectId))
                ->when($lock, fn ($q) => $q->lockForUpdate())->orderByDesc('id')->get();
            if (! empty($input['projectTerm'])) {
                $needle = ' '.IntentResolver::normalize($input['projectTerm']).' ';
                $projects = $projects->filter(fn ($p) => str_contains(' '.IntentResolver::normalize($p->title).' ', $needle));
            }
            if ($projects->isEmpty()) {
                return ['message' => 'Não encontrei um projeto disponível com esse filtro.', 'url' => $ctx->url('delivery.projects-list')];
            }
            if ($projects->count() > 1) {
                return $this->choose($projects, 'project', 'Escolha o projeto ou diga o nome dele.', $this->projectLabel(...));
            }
            $project = $projects->first();
            if ($browse) {
                $paths = ['projects.deliveries'=>'Entregas e distribuições', 'projects.producers'=>'Produtores',
                    'projects.product-limits.index'=>'Limites', 'projects.planning'=>'Planejamento'];
                if ($project->status === ProjectStatus::ACTIVE) {
                    $paths = ['register'=>'Registrar entrega'] + $paths;
                }
                $items = [];
                foreach ($paths as $route => $label) {
                    $items[] = ['label'=>$label, 'url'=>$ctx->url('delivery.'.$route, ['project'=>$project->id])];
                }

                return ['message'=>$project->title.' · '.$project->status->getLabel()."\nO que deseja acessar?",
                    'items'=>$items, 'remember'=>['project'=>$project->id], 'navigation'=>true];
            }
            $remember['project'] = $project->id;
        }
        if ($id === 'distributions.restore') {
            $deleted = ProductionDelivery::onlyTrashed()->where('tenant_id', $tenant)
                ->where('sales_project_id', $project->id)->whereNotNull('parent_delivery_id')
                ->when(isset($input['distribution']), fn ($q) => $q->whereKey($input['distribution']))
                ->when($lock, fn ($q) => $q->lockForUpdate())
                ->with(['product','customer','associate'])->latest('deleted_at')->limit(25)->get()
                ->filter(fn ($line) => $line->product?->tenant_id == $tenant && $line->customer?->tenant_id == $tenant && $line->associate?->tenant_id == $tenant);
            $label = fn ($line) => $this->label($line).' → '.$line->customer->name.' · '.($line->delivery_date?->format('d/m/Y') ?? 'Sem data');
            if ($deleted->isEmpty()) return ['message'=>'Nenhuma distribuição removida disponível.'];
            if (! isset($input['distribution'])) {
                return $this->choose($deleted,'distribution','Qual das últimas distribuições removidas deseja restaurar?', $label) + compact('remember');
            }
            $line = $deleted->first();
            $status = app(\App\Services\DeletedDistributionService::class)->restorationStatus($line);
            abort_unless($status['allowed'],422,$status['reason'] ?? 'Restauração indisponível.');
            abort_unless($line->delivery_date,422,'Confira a data desta distribuição no histórico antes de restaurar.');
            $remember['day'] = $line->delivery_date->toDateString();

            return $this->preview($project,$remember['day'],$remember,'Restaurar '.$label($line).'?',
                ['id'=>$line->id, 'parent'=>$line->parent_delivery_id, 'deleted'=>(string)$line->deleted_at],$line->product);
        }
        if ($mine) {
            $origin = $ctx->member;
        } elseif (! empty($input['associate'])) {
            $origin = Associate::where('tenant_id', $tenant)->findOrFail($input['associate']);
        } else {
            $term = $input['associateTerm'] ?? trim(preg_replace('/^(?:quanto|quanto que|registre|registrar|nova entrega|entrega|do|da|para|recebi)\s*(?:a |o |de |da |do )?| (?:entregou|trouxe|entregaram).*$/', '', $text));
            if (! isset($input['associateTerm'])) $term = trim(preg_replace('/\b(?:saldo|de|da|do|para|entregas|entregou|recebi|registrar|distribuir|quantos|quilos|kg|aprov[a-z]*|hoje|ela|ele|dela|dele|resumo|semana|passada|este|mes|mostre|conferir|distribuido|ja|foi|o|que)\b|\d+/', ' ', $term));
            $named = isset($input['associateTerm']) || preg_match('/\b(ela|ele|dela|dele)\b/', $text) || (preg_match('/^.+ (?:entregou|trouxe)/', $text) && $term !== '');
            if ($named || $register) {
                $people = Associate::where('tenant_id', $tenant)->active()
                    ->when($project->restrict_participants, fn ($q) => $q->whereIn('id', ProjectAssociate::where('tenant_id', $tenant)->where('sales_project_id', $project->id)->where('status', 'active')->select('associate_id')))
                    ->get();
                app(TenantIdentityService::class)->namesForAssociates($people);
                $matches = isset($input['associateTerm'])
                    ? $people->filter(function ($person) use ($term) {
                        foreach ([$person->display_name, $person->nickname] as $name) {
                            if ($term !== '' && str_contains(' '.IntentResolver::normalize((string) $name).' ', ' '.$term.' ')) return true;
                        }

                        return false;
                    })
                    : $this->match($people, $term, fn ($a) => [$a->display_name, $a->nickname, strtok($a->display_name, ' ')]);
                if ($matches->count() !== 1) {
                    return $this->choose($matches->count() ? $matches : $people, 'associate', 'Qual associado?', fn ($a) => $a->display_name.' · '.($a->registration_number ?: '#'.$a->id)) + ['remember' => $remember];
                }
                $origin = $matches->first();
            }
        }
        if ($register) {
            abort_unless(Associate::where('tenant_id', $tenant)->active()->whereKey($origin->id)->exists(), 422, 'Associado indisponível.');
        }
        if ($origin) {
            $remember['associate'] = $origin->id;
        }
        if ($register || isset($input['product']) || isset($input['productTerm'])) {
            $products = Product::where('tenant_id', $tenant)->where('status', true)->with('globalProduct')
                ->when(isset($input['product']), fn ($q) => $q->whereKey($input['product']))
                ->when($lock, fn ($q) => $q->lockForUpdate())->get();
            if (! $mine && $register) {
                $priced = app(ProjectDistributionCustomerService::class)->pricedProductIds($project);
                $products = $products->whereIn('id', $priced);
            }
            if (! empty($input['unit'])) {
                $products = $products->filter(fn ($p) => IntentResolver::normalize($p->unit) === $input['unit']);
            }
            if (! $products->count()) {
                return ['message' => 'Confira a unidade e a tabela de preços. Nenhum produto compatível disponível.'];
            }
            $aliases = DB::table('global_product_aliases')->whereIn('global_product_id', $products->pluck('global_product_id')->filter())->get()->groupBy('global_product_id');
            $matches = isset($input['product']) ? $products : $this->match($products, $input['productTerm'] ?? $text, fn ($p) => [$p->name, $p->globalProduct?->name, ...$aliases->get($p->global_product_id, collect())->pluck('name')]);
            if ($matches->count() !== 1) {
                return $this->choose($matches->count() ? $matches : $products, 'product', 'Qual produto e unidade?', fn ($p) => $p->name.' · '.$p->unit.' #'.$p->id) + ['remember' => $remember];
            }
            $product = $matches->first();
            $remember['product'] = $product->id;
        }
        $qty = $input['quantity'] ?? null;
        if ($register) {
            if (! $qty) {
                return ActionRegistry::ask('quantity', 'Quanto recebeu em '.$product->unit.'?') + ['remember' => $remember];
            }
            $this->quantity($qty);
            app(AssociateProjectLimitService::class)->assertContext($project, $origin);
            app(AssociateProjectLimitService::class)->validateDelivery($project, $origin, $product->id, (float) $qty);
            $data = ['delivery_date' => $day, 'quantity' => $qty, 'associate_id' => $origin->id, 'product_id' => $product->id];
            if (isset($input['manual'])) {
                $manual = $input['manual'];
                $demand = $manual['project_demand_id'] ?? null;
                if ($demand) {
                    abort_unless($project->demands()->where('tenant_id', $tenant)->where('product_id', $product->id)->whereKey($demand)->exists(), 422, 'Demanda incompatível.');
                }
                $data += $manual;
            }

            return $this->preview($project, $day, $remember, "Registrar entrega pendente\n{$origin->display_name} · $qty {$product->unit} de {$product->name}", $data, $product);
        }
        [$start,$end] = $input['range'] ?? [$day, $day];
        $allDates = $read && ! $mine && ! isset($input['range']) && str_contains($text,'todas');
        $query = ProductionDelivery::where('tenant_id', $tenant)->whereNull('parent_delivery_id')->whereIn('status', ['pending', 'approved'])
            ->when($project, fn ($q) => $q->where('sales_project_id', $project->id))
            ->when($read && str_contains($text, 'pendente'), fn ($q) => $q->where('status', 'pending'))
            ->when($read && str_contains($text, 'aprovada'), fn ($q) => $q->where('status', 'approved'))
            ->when($origin, fn ($q) => $q->where('associate_id', $origin->id))
            ->when($product, fn ($q) => $q->where('product_id', $product->id))
            ->when(! empty($input['receipt']), fn ($q) => $q->whereKey($input['receipt']))
            ->when(! $allDates, fn ($q) => $q->where('delivery_date', '>=', $start)->where('delivery_date', '<', CarbonImmutable::parse($end)->addDay()->toDateString()))->with(['product.globalProduct', 'associate',
                'distributions' => fn ($q) => $q->where('tenant_id', $tenant)->whereNotIn('status', ['rejected', 'cancelled'])->with(['customer'=>fn ($customer) => $customer->where('tenant_id', $tenant)])->when($lock, fn ($q) => $q->lockForUpdate())])
            ->when($lock, fn ($q) => $q->lockForUpdate())->orderBy('id');
        $receipts = ($read ? $query->lazyById(150) : $query->get())
            ->filter(fn ($r) => $r->product?->tenant_id == $tenant && $r->associate?->tenant_id == $tenant);
        $url = $mine ? $ctx->url('associate.deliveries') : $ctx->url('delivery.projects.deliveries', ['project' => $project->id]);
        if ($read) {
            if (str_contains($text, 'distribuicoes')) {
                $receipts = $receipts->filter(fn ($row) => $row->distributions->isNotEmpty());
            }

            return $this->summary($receipts, $start, $end, $mine, $allDates) + ['projectTitle' => implode(' · ', array_filter([$project?->title, $mine ? null : $origin?->display_name]))] + compact('url', 'remember');
        }
        if (! $receipts->count()) {
            return ['message' => "Sem entregas de $start a $end.", 'url' => $url, 'remember' => $remember];
        }
        if (! $allocate) {
            if ($id === 'deliveries.delete') {
                $receipts = $receipts->where('received_by', $ctx->request->user()->id);
            }
            if (in_array($id,['distributions.edit','distributions.delete','distributions.move'],true)) {
                $receipts = $receipts->filter(fn ($row) => $row->distributions->isNotEmpty());
            }
            if ($id === 'deliveries.approve') {
                $receipts = $receipts->filter(fn ($r) => $r->status->value === 'pending');
            }
            if (! $receipts->count()) {
                return ['message' => 'Nenhuma entrega disponível para essa ação.'];
            }
            if ($receipts->count() > 1) {
                return $this->choose($receipts, 'receipt', 'Qual entrega?', fn ($r) => $this->label($r)) + ['remember' => $remember];
            }
            $row = $receipts->first();
            $data = ['id' => $row->id, 'before' => $row->quantity, 'state' => $row->status->value];
            $remember += ['receipt' => $row->id, 'product' => $row->product_id, 'associate' => $row->associate_id];
            $title = 'Aprovar '.$this->label($row);
            if ($id === 'deliveries.delete') {
                $data['destinations'] = $row->distributions->map(fn ($line) => [$line->id,$line->customer_id,$line->quantity])->all();
                $title = 'Excluir a entrega '.$this->label($row).' e todas as distribuições vinculadas ('.count($data['destinations']).')?';

                return $this->preview($project, $day, $remember, $title, $data, $row->product)
                    + ['challengeUrl'=>$ctx->url('delivery.deliveries.confirmation',['delivery'=>$row->id])];
            }
            if (in_array($id,['deliveries.adjust','distributions.edit','distributions.delete','distributions.move'],true)) {
                $unit = $row->product->unit;
                abort_if(isset($input['unit']) && $input['unit'] !== IntentResolver::normalize($unit), 422, 'Confira a unidade do lote.');
                if ($id !== 'deliveries.adjust') {
                    $lines = $row->distributions->filter(fn ($d) => $d->customer && $d->sales_project_id == $project->id);
                    if (! $lines->count()) return ['message'=>'Este lote não possui distribuição editável.'];
                    if (! isset($input['distribution'])) {
                        return $this->choose($lines, 'distribution', 'Qual distribuição?', fn ($d) => '#'.$d->id.' · '.$d->customer->name.' · '.self::format($d->quantity).' '.$unit) + compact('remember');
                    }
                    $line = $lines->firstWhere('id', $input['distribution']);
                    abort_unless($line, 409, 'Distribuição indisponível.');
                    $data += ['distribution'=>$line->id,'customer_id'=>$line->customer_id,'previous'=>$line->quantity];
                    if ($id === 'distributions.move') {
                        $targets = app(ProjectDistributionCustomerService::class)->customers($project)->where('id','!=',$line->customer_id);
                        if ($targets->isEmpty()) return ['message'=>'Nenhum outro destino disponível neste projeto.'];
                        if (! isset($input['destination'])) {
                            return $this->choose($targets, 'destination', 'Qual o novo destino?', fn ($customer) => $customer->trade_name ?: $customer->name) + compact('remember');
                        }
                        $target = $targets->firstWhere('id',$input['destination']);
                        abort_unless($target,409,'Destino indisponível.');
                        $price = app(PricingService::class)->resolvePrice($row->product, $target, $project);
                        abort_if($price['source'] === 'unpriced' || bccomp((string) $price['sale_price'], '0', 4)<=0,422,'Preço indisponível para o novo destino.');
                        $data['price'] = (string) $price['sale_price'];
                        $data['customer_id'] = $target->id;
                        $data['quantity'] = $line->quantity;
                        $data['previous_customer_id'] = $line->customer_id;
                        $title = 'Trocar destino #'.$line->id.' · '.self::format($line->quantity).' '.$unit."\n".$line->customer->name.' → '.($target->trade_name ?: $target->name)."\n".$this->label($row)."\nPreço no destino · R$ ".self::format($data['price']).'/'.$unit;

                        return $this->preview($project,$day,$remember,$title,$data,$row->product);
                    }
                    if ($id === 'distributions.delete') {
                        $title = 'Excluir distribuição #'.$line->id.' · '.$line->customer->name.' · '.self::format($line->quantity).' '.$unit."?\n".$this->label($row);

                        return $this->preview($project,$day,$remember,$title,$data,$row->product)
                            + ['challengeUrl'=>$ctx->url('delivery.distributions.confirmation',['distribution'=>$line->id])];
                    }
                    $title = 'Alterar distribuição #'.$line->id.' · '.$line->customer->name.' de '.self::format($line->quantity).' para ';
                    $limit = bcadd($this->balance($row), $line->quantity, 4);
                } else {
                    $reject = preg_match('/\brejeit/', $text) === 1;
                    abort_if($reject !== ($row->status->value === 'pending'), 422, 'Rejeite entregas pendentes ou devolva as aprovadas.');
                    $title = $reject ? 'Rejeitar ' : 'Devolver ';
                    $limit = $this->balance($row);
                }
                if (! $qty) return ActionRegistry::ask('quantity', 'Qual quantidade em '.$unit.'? Limite disponível de '.self::format($limit).' '.$unit.'.') + compact('remember');
                $this->quantity($qty);
                abort_if(bccomp($qty, $limit, 4)>0, 422, 'Quantidade acima do saldo disponível.');
                $data += ['quantity'=>$qty, 'limit'=>$limit];
                $title .= $qty.' '.$unit."\n".$this->label($row);
                if ($id === 'deliveries.adjust' && $reject && bccomp($qty,$row->quantity,4)<0) $title .= "\nO restante será aprovado.";

                return $this->preview($project, $day, $remember, $title, $data, $row->product);
            }
            if ($id === 'deliveries.edit') {
                abort_if(isset($input['unit']) && $input['unit'] !== IntentResolver::normalize($row->product->unit), 422, 'Unidade incompatível com o lote.');
                if (! $qty) {
                    return ActionRegistry::ask('quantity', 'Qual é a quantidade correta?') + ['remember' => $remember];
                }
                $this->quantity($qty);
                $distributed = bcsub($row->quantity, $this->balance($row), 4);
                abort_if(bccomp($qty, $distributed, 4) < 0, 422, 'A quantidade não pode ser menor que o total já distribuído.');
                $data += ['quantity' => $qty, 'delivery_date' => $row->delivery_date->toDateString(), 'quality_grade' => $row->quality_grade];
                $title = 'Corrigir '.$this->label($row).' para '.$qty.' '.$row->product->unit;
            }

            return $this->preview($project, $day, $remember, $title, $data, $row->product);
        }
        $receipts = $receipts->filter(fn ($r) => bccomp($this->balance($r), '0', 4) > 0);
        if (! $receipts->count()) {
            return ['message' => 'Não há saldo disponível.', 'url' => $url];
        }
        if ($receipts->pluck('product_id')->unique()->count() > 1 || $receipts->pluck('associate_id')->unique()->count() > 1) {
            return $this->choose($receipts, 'receipt', 'Qual lote devo usar?', fn ($r) => $this->label($r)) + ['remember' => $remember];
        }
        $product = $receipts->first()->product;
        $remember += ['product' => $product->id, 'associate' => $receipts->first()->associate_id];
        $customers = app(ProjectDistributionCustomerService::class)->customers($project);
        $rows = $input['destinations'] ?? app(IntentResolver::class)->destinations($text);
        abort_if(isset($input['unit']) && $input['unit'] !== IntentResolver::normalize($product->unit), 422, 'Unidade incompatível com o lote.');
        if (! $rows && ! $qty && ! preg_match('/restante|saldo|sobrou|tudo|resto/', $text)) {
            return ActionRegistry::ask('quantity', 'Quanto deseja distribuir em '.$product->unit.'?') + ['remember' => $remember];
        }
        foreach ($rows as $row) {
            abort_if(isset($row['unit']) && $row['unit'] !== IntentResolver::normalize($product->unit), 422, 'Unidade incompatível com o lote.');
        }
        if (! $rows) {
            $rows = [['quantity' => $qty, 'term' => '']];
        }
        $stock = $receipts->mapWithKeys(fn ($r) => [$r->id => $this->balance($r)])->all();
        $total = array_reduce($stock, fn ($sum, $q) => bcadd($sum, $q, 4), '0');
        $left = $total;
        foreach ($rows as $i => $row) {
            if ($row['quantity'] !== null) {
                $this->quantity($row['quantity']);
            }
            $matches = isset($row['customer_id']) ? $customers->where('id', $row['customer_id']) : $this->match($customers, $row['term'], fn ($customer) => [$customer->trade_name, $customer->name]);
            if (! $customers->count()) {
                return ['message' => 'Nenhum cliente habilitado para o projeto.'];
            }
            if ($matches->count() !== 1) {
                return $this->choose($matches->count() ? $matches : $customers, 'customer', "Saldo de $left {$product->unit}. Qual o destino ".($i + 1).'?', fn ($c) => ($c->trade_name ?: $c->name).' #'.$c->id) + ['remember' => $remember + ['destinations' => $rows, 'index' => $i]];
            }
            $customer = $matches->first();
            $price = app(PricingService::class)->resolvePrice($product, $customer, $project);
            abort_if($price['source'] === 'unpriced' || bccomp((string) $price['sale_price'], '0', 4) <= 0, 422, 'Preço indisponível para o destino escolhido.');
            $rows[$i]['customer_id'] = $customer->id;
            $rows[$i]['price'] = $price['sale_price'];
            $left = bcsub($left, $row['quantity'] ?? $left, 4);
        }
        $plan = LotPlanner::plan($stock, $rows);
        $approve = [];
        $details = [];
        foreach ($plan as $key => $allocations) {
            $r = $receipts->firstWhere('id', $key);
            if ($r->status->value === 'pending') {
                $approve[] = $key;
            }
            foreach ($allocations as $allocation) {
                $customer = $customers->firstWhere('id', $allocation['customer_id']);
                $details[] = '#'.$key.' → '.($customer->trade_name ?: $customer->name).' · '.self::format($allocation['quantity']).' '.$product->unit;
            }
        }
        $title = ($approve ? 'Aprovar #'.implode(', #', $approve).' e distribuir' : 'Distribuir').' · '.$receipts->first()->associate->display_name.' · '.$product->name;

        return $this->preview($project, $day, $remember, $title."\n".implode("\n", $details)."\nSaldo ".self::format($total).' → '.self::format($left).' '.$product->unit, compact('plan', 'approve', 'stock', 'rows'), $product);
    }

    private function projectLabel(SalesProject $project): string
    {
        return $project->title.' #'.$project->id;
    }

    private function quantity(string $quantity): void
    {
        abort_unless(preg_match('/^\d{1,8}(?:\.\d{1,4})?$/D', $quantity) && bccomp($quantity, '0.001', 4) >= 0, 422, 'Informe uma quantidade positiva com até quatro casas decimais.');
    }

    private function balance($row): string
    {
        return $row->distributions->reduce(fn ($remaining, $line) => bcsub($remaining, $line->quantity, 4), $row->quantity);
    }

    private static function format(string $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 4, ',', '.'), '0'), ',');
    }

    private function label($r): string
    {
        return "#$r->id · ".$r->associate->display_name.' · '.$r->product->name.' · '.self::format($r->quantity).' '.$r->product->unit;
    }

    private function summary($receipts, string $start, string $end, bool $mine, bool $allDates): array
    {
        $period = CarbonImmutable::parse($start)->format('d/m/Y');
        if ($start !== $end) $period .= ' a '.CarbonImmutable::parse($end)->format('d/m/Y');
        if ($allDates) $period = 'Todo o projeto';
        $totals = [];
        $groups = [];
        $pending = 0;
        $more = false;
        foreach ($receipts as $r) {
            $unit = $r->product->unit;
            $balance = $this->balance($r);
            $values = [$r->quantity, bcsub($r->quantity, $balance, 4), $balance];
            $key = implode(':', [$r->sales_project_id, $r->delivery_date?->toDateString() ?? 'undated', $r->associate_id, $r->product_id, $unit]);
            foreach ($values as $i => $value) {
                $totals[$unit][$i] = bcadd($totals[$unit][$i] ?? '0', $value, 4);
            }
            $pending += (int) ($r->status->value === 'pending');
            if (! isset($groups[$key]) && count($groups) >= 40) {
                $more = true;

                continue;
            }
            $groups[$key] ??= ['name' => ($mine ? '' : $r->associate->display_name.' · ').$r->product->name.' · '.($r->delivery_date?->format('d/m/Y') ?? 'Sem data').' · Projeto #'.$r->sales_project_id,
                'icon' => $r->product->icon_url, 'unit' => $unit, 'lots' => [], 'values' => []];
            foreach ($values as $i => $value) {
                $groups[$key]['values'][$i] = bcadd($groups[$key]['values'][$i] ?? '0', $value, 4);
            }
            $lots = $r->distributions->map(fn ($d) => ($mine ? 'Distribuição' : ($d->customer?->trade_name ?: $d->customer?->name)).' #'.$d->id.' · '.self::format($d->quantity).' '.$unit)->implode(', ');
            if (count($groups[$key]['lots']) >= 12) {
                $groups[$key]['lots'][12] = 'Veja os demais lotes nos registros.';
                continue;
            }
            $groups[$key]['lots'][] = '#'.$r->id.' · '.$r->status->getLabel().' · '.self::format($r->quantity).' '.$unit.($lots ? ' → '.$lots : '');
        }
        if (! $totals) {
            return ['message' => 'Nenhuma entrega no período · '.$period];
        }
        $stats = [];
        foreach (['Recebido', 'Distribuído', 'Saldo físico'] as $index => $label) {
            $stats[] = ['label' => $label, 'value' => collect($totals)->map(fn ($v, $unit) => self::format($v[$index]).' '.$unit)->implode(' · ')];
        }
        $items = collect($groups)->take(40)->map(fn ($g) => ['icon' => $g['icon'], 'text' => $g['name']."\nRecebido / distribuído / saldo\n".implode(' / ', array_map(self::format(...), $g['values'])).' '.$g['unit']."\n".implode("\n", $g['lots'])])->values()->all();

        return ['message' => "$period · $pending pendente(s) de aprovação".($more ? ' · Exibindo 40 grupos' : ''), 'items' => $items, 'stats' => $stats];
    }

    private function preview($project, $day, $remember, $message, $payload, $product): array
    {
        return ['type' => 'preview', 'message' => $message."\n".$project->title.' · '.$day,
            'remember' => $remember, 'payload' => $payload, 'unit' => $product->unit, 'project' => $project->id,
            'items' => [['icon' => $product->icon_url, 'text' => $product->name.' · '.$product->unit]]];
    }

    public function commit(DotContext $ctx, string $action, array $input, string $digest, string $token): array
    {
        $review = $this->execute($ctx, $action, $input, true);
        abort_unless(($review['type'] ?? '') === 'preview' && hash_equals($digest, self::digest($review)), 409, 'A proposta mudou. Consulte o saldo e revise novamente.');
        $service = app(DeliveryCommands::class);
        $data = $review['payload'];
        $request = function ($payload) use ($ctx) {
            $request = Request::create('/', 'POST', $payload);
            $request->setUserResolver(fn () => $ctx->request->user());
            $request->setLaravelSession($ctx->request->session());

            return $request;
        };
        $check = function ($response) {
            $body = $response->getData(true);
            if (! $response->isSuccessful() || empty($body['success'])) {
                throw ValidationException::withMessages(['action' => $response->getStatusCode() >= 500 ? 'Falha na operação. Confira os registros.' : ($body['message'] ?? 'Operação recusada.')]);
            }

            return $body;
        };
        if ($action === 'distributions.restore') {
            $line = ProductionDelivery::onlyTrashed()->where('tenant_id',$ctx->tenant->id)
                ->where('sales_project_id',$review['project'])->findOrFail($data['id']);
            $restored = app(\App\Services\DeletedDistributionService::class)->restore($line, $ctx->request->user());

            return ['receipt'=>$restored->parent_delivery_id,'message'=>'Distribuição restaurada.'];
        }
        if (in_array($action,['deliveries.delete','distributions.delete'],true)) {
            // Consume the same single-use challenge as the portal. Never cache the code in a turn.
            abort_unless($ctx->request->filled('confirmation_id') && $ctx->request->filled('confirmation_code'),422,'Confirme a exclusão com o código solicitado na tela.');
            $controller = app(\App\Http\Controllers\Delivery\DeliveryRegistrationController::class);
            $result = $action === 'deliveries.delete'
                ? $controller->applyDeliveryDeletion($ctx->request, $data['id'])
                : $controller->applyDistributionDeletion($ctx->request, $data['distribution']);
            $body = $check($result);

            return ['message'=>$body['message'] ?? 'Exclusão concluída.'];
        }
        if ($action === 'deliveries.adjust') {
            $row = ProductionDelivery::where('tenant_id', $ctx->tenant->id)->findOrFail($data['id']);
            app(\App\Services\DeliveryQuantityAdjustmentService::class)->adjust($row, $data['quantity'], null, $ctx->request->user());

            return ['receipt'=>$row->id, 'message'=>'Ajuste de quantidade registrado.'];
        }
        if (in_array($action, ['distributions.edit','distributions.move'],true)) {
            $controller = app(\App\Http\Controllers\Delivery\DeliveryRegistrationController::class);
            $check($controller->applyDistributionUpdate($request(array_intersect_key($data, array_flip(['quantity','customer_id']))), $data['distribution']));

            return ['receipt'=>$data['id'], 'message'=>'Distribuição atualizada.'];
        }
        if ($action === 'deliveries.register') {
            $result = $check($service->store($request($data), $review['project']));

            return ['manual' => isset($input['manual']), 'receipt' => $result['delivery']['id'], 'message' => 'Entrega registrada. Aguardando aprovação.'];
        }
        if ($action === 'deliveries.edit') {
            $check($service->updateDelivery($request($data), $data['id']));

            return ['receipt' => $data['id'], 'message' => 'Quantidade atualizada.'];
        }
        if ($action === 'deliveries.approve') {
            $check($service->approveDelivery($data['id']));

            return ['receipt' => $data['id'], 'message' => 'Entrega aprovada.'];
        }
        abort_unless($action === 'distributions.allocate', 403);
        foreach ($data['approve'] as $id) {
            $check($service->approveDelivery($id));
        }
        foreach ($data['plan'] as $id => $distributions) {
            $call = $request(compact('distributions'));
            $call->headers->set('Idempotency-Key',$token);
            $check($service->distribute($call,$id));
        }

        return ['message' => ($data['approve'] ? 'Aprovação e distribuição concluídas.' : 'Distribuição concluída.'), 'lots' => array_keys($data['plan'])];
    }

    public static function digest(array $review): string
    {
        return hash('sha256',json_encode([$review['message'], $review['payload'], $review['unit'], $review['project']],JSON_THROW_ON_ERROR));
    }
}
