# DOT global no Campo

O botão DOT expande o cabeçalho sem usar o microfone. A tecla de microfone inicia a escuta. Toque para falar, mãos livres e “Ei, DOT” dependem da API do navegador. No modo local, a falta do pacote pt-BR impede a captação e mantém a digitação disponível. Fora desse modo o navegador pode usar um serviço remoto e emitir sons. O SGC recebe texto, sem áudio.

## Recursos por perfil

| Entrada | Ações |
| --- | --- |
| Hub e páginas autenticadas com cabeçalho Campo | Ver exemplos autorizados, abrir portais e limpar o contexto |
| Registrador de entregas na organização ou superadministrador | Consultar por dia e período, registrar, corrigir quantidade, aprovar, distribuir e consultar saldo e lotes. Na tela de registro, Revisar com DOT aproveita o preenchimento manual. Registrar Entrega mantém o fluxo direto |
| Associado | Consultar as próprias entregas e distribuições. A carteirinha limita a consulta à identidade do membro |
| Catálogo | Buscar por nome ou termo regional, ver apresentação e vínculo. Consultar preços exige acesso à tabela |
| Serviços | Consultar agenda, situação e próxima ordem conforme vínculo de prestador e permissão operacional |

Impressão, páginas públicas, Filament e o marcador CampoDot da carteirinha continuam independentes. Os links abrem os portais existentes para detalhamento. As páginas podem fornecer projeto e data no evento dot:context e atualizar listas pelos eventos dot:saved e dot:date. A URL de destino vem do servidor.

## Conferência

Em uma base descartável, prepare projeto ativo, associado com apelido Bia, banana em kg e destinos Creche e Escola habilitados com preço. Peça “Bia entregou 100 quilos de banana ontem”, depois “corrige para 90”. Revise a organização e o dia antes de confirmar. Peça “60 para a creche e o restante para a escola”. Confira a aprovação e os dois destinos. O saldo da entrada deve passar de 90 para zero. Repetir os mesmos tokens deve manter uma recepção e duas distribuições.

O período da consulta é independente do dia de registro. Recolher encerra a captação. Cancelar abandona a proposta. Limpar contexto descarta também as seleções. A confirmação expira em cinco minutos, e o estado cifrado fica em cache por até dez minutos de inatividade. Não há fila offline de lançamentos. Em caso de falha de rede, reabra o DOT para conferir a resposta. Depois de recarregar a página, confira a relação de entregas antes de refazer um lançamento.

## Criar uma consulta

Crie a classe em app/Services/DotAssistant no mesmo namespace. O exemplo usa a permissão básica de ajuda.

```php
final class OrganizationActions
{
    public const ACTIONS = [
        'organization.current' => [
            'help', '/^qual a organizacao$/', ['Qual a organização?'],
            [], [], 'read', ['home'],
        ],
    ];

    public function execute(DotContext $ctx, string $id, array $input): array
    {
        return ['type' => 'result', 'message' => $ctx->tenant->name];
    }
}
```

Inclua OrganizationActions::class nos módulos de ActionRegistry. Cada entrada declara permissão, expressão sobre o texto normalizado, exemplos, parâmetros obrigatórios e opcionais, risco e portais prioritários. Para dados restritos, defina a permissão em DotContext com a política do domínio e limite cada consulta ao titular e à organização. Valide os parâmetros no executor. Use ActionRegistry::ask para pedir uma escolha. A integração opcional IntentSuggestion só sugere identificadores de consultas permitidas.

Teste com um contexto autenticado de teste e uma organização de nome conhecido.

```php
$registry = app(ActionRegistry::class);
$actions = $registry->available($ctx);
$id = $registry->resolve($actions, IntentResolver::normalize('Qual a organização?'));
self::assertSame('organization.current', $id);
self::assertSame($ctx->tenant->name, $registry->execute($ctx, $id, [])['message']);
```

O executor de gravação atual cobre entregas. Para outro domínio, implemente também a prévia dos efeitos, confirmação, revalidação sob bloqueio, auditoria e idempotência antes de habilitar escrita.

## Atualizar e reverter

1. Preserve código e assets anteriores. Valide a restauração do backup do banco. Use uma cópia de homologação. Confira BCMath, fuso, chave da aplicação e cache compartilhado com bloqueios atômicos. Evite registrar corpos de requisições.
2. Instale dependências dos arquivos de lock, execute npm ci e npm run build no ambiente de build e inclua public/assets/dot junto ao manifest correspondente.
3. Revise migrations pendentes. A nova tabela dot_operations guarda identificador de confirmação, escopo, organização, usuário, ação, horário e referência do resultado. Ela permite reconciliar uma resposta perdida mesmo sem o cache. Não transforma as entregas existentes nem substitui delivery_distribution_operations.

```bash
php artisan migrate:status
php artisan migrate --path=database/migrations/2026_12_17_000001_create_dot_operations.php --pretend --force
php artisan migrate --path=database/migrations/2026_12_17_000001_create_dot_operations.php --force
php artisan route:clear
php artisan view:clear
php artisan view:cache
```

4. Ative o código após a migration. Recarregue processos de longa duração. Confira perfis, troca de organização, perda de acesso, Voltar com calendário aberto, autenticação por carteirinha e reconhecimento em HTTPS no Android.
5. Para reverter, suspenda novas confirmações, reconcilie operações em andamento, restaure código e assets anteriores e limpe caches de rotas e views. Preserve a tabela para auditoria. Evite rollback geral. Reverter código não desfaz operações confirmadas.

## Validação local de 17/12/2026

- PHPUnit com SQLite em memória executou uma suíte de 899 casos. Houve duas falhas, no início da semana e na expectativa antiga do editor da Secretaria. Após correções, o recorte de 32 casos do DOT, Secretaria e contratos de entregas teve 31 aprovados, um ignorado e 410 asserções. Não houve nova rodada integral após as correções. A suíte unitária isolada teve 199 aprovados e um ignorado.
- O cenário principal tem 52 asserções, inclusive envio pela rota Laravel, revisão manual, repetição de token, mudança de saldo, homônimos, escopo do membro e do prestador e consulta de produto sem preço. A identidade de carteirinha é simulada. O cenário usa dados sintéticos e substitutos de serviços de preço, cálculo, limite e notificação.
- Os 82 casos ignorados da suíte geral dependem de bancos MySQL descartáveis para concorrência (81) ou da referência financeira privada da CONAB (1). Não aponte a suíte de concorrência para um banco de uso real.
- Os 35 testes de frontend passaram, incluindo voz simulada. O build Vite e a compilação Blade passaram.
- A prévia isolada do portal de produtos usou dados e respostas simulados em navegador, com larguras de 320, 360, 390, 768 e 1280 px. Foram conferidos os temas claro e escuro e o fechamento sucessivo do calendário e painel por Escape. Não foi testada toda combinação de estado, largura e tema.
- Ainda requerem homologação no aparelho o microfone, a síntese, teclado virtual, gesto Voltar do Android, retorno após suspensão e a sessão real por carteirinha. O interpretador básico usa regras e pode pedir reformulação ou seleção manual. A conferência no DOT exibe até 40 grupos com totais do período. Para ver a lista completa, use Abrir registros.
