/**
 * Dicionário offline PT-BR + vocabulário operacional SGC
 * e correção inteligente de acentuação/erros comuns (sem auto-substituir).
 */

export const SGC_DICTIONARY = [
    // Operação / entregas / agricultura familiar
    'abacate', 'abacaxi', 'abóbora', 'abobrinha', 'acelga', 'açúcar', 'agrião', 'água',
    'alface', 'alho', 'almeirão', 'amendoim', 'arroz', 'associação', 'associado',
    'atividade', 'atraso', 'autorização', 'avulso', 'banana', 'batata', 'batata-doce',
    'beneficiário', 'berinjela', 'beterraba', 'brócolis', 'café', 'caixa', 'caixas',
    'calabresa', 'cana', 'carne', 'cebola', 'cebolinha', 'cenoura', 'chá', 'cheiro-verde',
    'chuchu', 'cilindro', 'cliente', 'cobrança', 'coentro', 'combustível', 'comprovante',
    'concluída', 'concluído', 'conferência', 'confirmado', 'congelado', 'consumo',
    'contabilidade', 'contrato', 'cooperativa', 'correção', 'couve', 'couve-flor',
    'cpr', 'creche', 'crédito', 'custo', 'data', 'débito', 'desconto', 'descrição',
    'despesa', 'destinatário', 'destino', 'devedor', 'devolvido', 'diesel', 'diferença',
    'distribuição', 'distribuições', 'documento', 'dossiê', 'dúzia', 'emissão', 'entregue',
    'entrega', 'entregas', 'equipamento', 'escola', 'estadual', 'estoque', 'execução',
    'extrato', 'farinha', 'faturamento', 'fatura', 'feijão', 'filtro', 'financeiro',
    'fiscal', 'folha', 'fornecedor', 'fornecimento', 'frango', 'frete', 'fruta', 'frutas',
    'galinha', 'garantia', 'gasolina', 'geral', 'goiaba', 'gramas', 'grupo', 'horímetro',
    'hortaliças', 'identificação', 'imposto', 'informação', 'inhame', 'insumo', 'integral',
    'item', 'itens', 'jiló', 'kg', 'laranja', 'legumes', 'leite', 'limão', 'limite',
    'litros', 'local', 'lote', 'maçã', 'macaxeira', 'mamão', 'mandioca', 'manga',
    'manutenção', 'maracujá', 'margem', 'material', 'maxixe', 'medida', 'melancia',
    'melão', 'membro', 'mexerica', 'milho', 'mínimo', 'morango', 'municipal', 'nf-e',
    'nota', 'número', 'observação', 'observações', 'óleo', 'operação', 'ordem', 'ordens',
    'organização', 'origem', 'ovo', 'ovos', 'paa', 'pagamento', 'pago', 'pão', 'parcela',
    'parcial', 'pendente', 'pendência', 'pepino', 'percentual', 'período', 'peça', 'peças',
    'pimenta', 'pimentão', 'planejamento', 'planilha', 'pnae', 'polpa', 'ponto', 'porcentagem',
    'prazo', 'preço', 'pré-distribuição', 'prefeitura', 'prestador', 'processo', 'produção',
    'produtor', 'produto', 'produtos', 'projeto', 'proporcional', 'público', 'quantidade',
    'quiabo', 'quilo', 'quilos', 'rascunho', 'recebido', 'recebimento', 'recibo', 'referência',
    'regularização', 'relatório', 'remanejamento', 'remuneração', 'reparo', 'repasse',
    'repolho', 'revisão', 'rota', 'rúcula', 'saldo', 'salsa', 'saúde', 'secretaria',
    'semanal', 'serviço', 'serviços', 'situação', 'soma', 'substituição', 'tangerina',
    'tarifa', 'taxa', 'taxas', 'tomate', 'tonelada', 'total', 'transporte', 'trator',
    'unidade', 'unidades', 'uva', 'validado', 'valor', 'variação', 'vencimento', 'verdura',
    'verduras', 'vincular', 'volume',
    // Palavras comuns PT-BR
    'acima', 'abaixo', 'acordo', 'ainda', 'além', 'alterado', 'antes', 'apenas', 'após',
    'aqui', 'até', 'bom', 'boa', 'cada', 'caso', 'com', 'como', 'conforme', 'conta',
    'dados', 'depois', 'desde', 'dia', 'dias', 'em', 'então', 'entre', 'envio', 'está',
    'este', 'esta', 'estão', 'feito', 'foi', 'forma', 'hoje', 'isso', 'já', 'junto',
    'mais', 'mas', 'mês', 'mesmo', 'muito', 'não', 'nas', 'nos', 'nova', 'novo', 'num',
    'numa', 'ontem', 'para', 'parte', 'pela', 'pelo', 'pode', 'por', 'porque', 'próximo',
    'qual', 'quando', 'quanto', 'que', 'sem', 'sendo', 'ser', 'será', 'sim', 'sobre',
    'somente', 'sua', 'seu', 'também', 'tem', 'têm', 'toda', 'todo', 'todos', 'tudo',
    'uma', 'uns', 'usar', 'uso', 'vai', 'vez',
];

export const ACCENT_CORRECTIONS = {
    nao: 'não',
    sao: 'são',
    entao: 'então',
    tambem: 'também',
    ja: 'já',
    ate: 'até',
    apos: 'após',
    alem: 'além',
    mes: 'mês',
    esta: 'está',
    estao: 'estão',
    proximo: 'próximo',
    sera: 'será',
    tem: 'têm',
    abobora: 'abóbora',
    acucar: 'açúcar',
    agua: 'água',
    almeirao: 'almeirão',
    associacao: 'associação',
    autorizacao: 'autorização',
    beneficiario: 'beneficiário',
    brocolis: 'brócolis',
    cafe: 'café',
    cha: 'chá',
    cobranca: 'cobrança',
    combustivel: 'combustível',
    concluida: 'concluída',
    concluido: 'concluído',
    conferencia: 'conferência',
    correcao: 'correção',
    credito: 'crédito',
    debito: 'débito',
    descricao: 'descrição',
    destinatario: 'destinatário',
    diferenca: 'diferença',
    distribuicao: 'distribuição',
    distribuicoes: 'distribuições',
    dossie: 'dossiê',
    duzia: 'dúzia',
    emissao: 'emissão',
    execucao: 'execução',
    feijao: 'feijão',
    horimetro: 'horímetro',
    hortalicas: 'hortaliças',
    identificacao: 'identificação',
    informacao: 'informação',
    jilo: 'jiló',
    limao: 'limão',
    maca: 'maçã',
    mamao: 'mamão',
    manutencao: 'manutenção',
    melao: 'melão',
    minimo: 'mínimo',
    numero: 'número',
    observacao: 'observação',
    observacoes: 'observações',
    oleo: 'óleo',
    operacao: 'operação',
    organizacao: 'organização',
    pao: 'pão',
    pendencia: 'pendência',
    periodo: 'período',
    peca: 'peça',
    pecas: 'peças',
    pimentao: 'pimentão',
    preco: 'preço',
    'pre-distribuicao': 'pré-distribuição',
    producao: 'produção',
    publico: 'público',
    referencia: 'referência',
    regularizacao: 'regularização',
    relatorio: 'relatório',
    remuneracao: 'remuneração',
    revisao: 'revisão',
    rucula: 'rúcula',
    saude: 'saúde',
    servico: 'serviço',
    servicos: 'serviços',
    situacao: 'situação',
    substituicao: 'substituição',
    variacao: 'variação',
};

export function normalizeText(value) {
    return String(value ?? '')
        .toLowerCase()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '');
}

/**
 * Distância de Damerau-Levenshtein limitada (retorna > maxDist cedo para alta performance).
 */
export function editDistance(a, b, maxDist = 2) {
    const la = a.length;
    const lb = b.length;
    if (Math.abs(la - lb) > maxDist) return maxDist + 1;
    if (a === b) return 0;

    const dp = Array.from({ length: la + 1 }, () => new Array(lb + 1).fill(0));
    for (let i = 0; i <= la; i++) dp[i][0] = i;
    for (let j = 0; j <= lb; j++) dp[0][j] = j;

    for (let i = 1; i <= la; i++) {
        let rowMin = maxDist + 1;
        for (let j = 1; j <= lb; j++) {
            const cost = a[i - 1] === b[j - 1] ? 0 : 1;
            let val = Math.min(
                dp[i - 1][j] + 1,
                dp[i][j - 1] + 1,
                dp[i - 1][j - 1] + cost
            );
            if (i > 1 && j > 1 && a[i - 1] === b[j - 2] && a[i - 2] === b[j - 1]) {
                val = Math.min(val, dp[i - 2][j - 2] + 1);
            }
            dp[i][j] = val;
            if (val < rowMin) rowMin = val;
        }
        if (rowMin > maxDist) return maxDist + 1;
    }

    return dp[la][lb];
}

export function matchCase(source, target) {
    if (!source) return target;
    if (source === source.toUpperCase() && source.length > 1) return target.toUpperCase();
    if (source[0] === source[0].toUpperCase()) {
        return target.charAt(0).toUpperCase() + target.slice(1);
    }
    return target;
}

export function suggestDictionary(rawWord, limit = 4) {
    const word = String(rawWord ?? '').trim();
    if (word.length < 2) return [];
    const lower = word.toLowerCase();
    const norm = normalizeText(word);

    const results = [];
    const seen = new Set();

    const add = (candidate, category, score) => {
        const key = candidate.toLowerCase();
        if (key === lower || seen.has(key)) return;
        seen.add(key);
        results.push({
            value: matchCase(word, candidate),
            label: matchCase(word, candidate),
            meta: '',
            category,
            score,
            replaceMode: 'word',
        });
    };

    // 1. Correção direta de acentuação
    if (Object.prototype.hasOwnProperty.call(ACCENT_CORRECTIONS, lower)) {
        add(ACCENT_CORRECTIONS[lower], 'Correção', 120);
    }

    // 2. Prefixo no dicionário
    for (const entry of SGC_DICTIONARY) {
        const eNorm = normalizeText(entry);
        if (eNorm.startsWith(norm) && eNorm !== norm) {
            add(entry, 'Sugestão', 85 - Math.min(20, entry.length - word.length));
        } else if (eNorm === norm && entry.toLowerCase() !== lower) {
            add(entry, 'Correção', 115);
        }
    }

    // 3. Correção fuzzy (somente se >= 4 letras e ainda faltam sugestões)
    if (word.length >= 4 && results.length < limit) {
        const maxDist = word.length >= 7 ? 2 : 1;
        for (const entry of SGC_DICTIONARY) {
            const dist = editDistance(norm, normalizeText(entry), maxDist);
            if (dist > 0 && dist <= maxDist) {
                add(entry, 'Correção', 70 - dist * 15);
            }
        }
    }

    results.sort((a, b) => b.score - a.score);
    return results.slice(0, limit);
}

/**
 * Frases operacionais curtas e livres de PII, segmentadas por módulo do SGC.
 * Disponíveis 100% offline para campos de descrição e observação.
 */
export const MODULE_PHRASES = {
    delivery: [
        'Entrega conferida no local',
        'Produtos em perfeitas condições',
        'Pesagem confirmada conforme romaneio',
        'Substituição autorizada conforme cota',
        'Entrega parcial aguardando complemento',
    ],
    'pre-distributions': [
        'Pré-distribuição conferida com entregas',
        'Aguardando confirmação do destinatário',
        'Ajuste de quantidade realizado',
        'Pronto para envio ao faturamento',
    ],
    accounting: [
        'Conferido conforme romaneio',
        'Aguardando documento fiscal',
        'Faturamento parcial aprovado',
        'Pendência de conferência documental',
        'Pronto para emissão de cobrança',
    ],
    services: [
        'Serviço executado conforme agendamento',
        'Horímetro conferido no local',
        'Combustível fornecido pelo beneficiário',
        'Aguardando validação da execução',
    ],
    'services-expenses': [
        'Óleo diesel abastecido na máquina',
        'Peça de reposição conforme nota fiscal',
        'Manutenção preventiva do equipamento',
        'Despesa paga diretamente pelo cliente',
    ],
    provider: [
        'Horímetro inicial e final conferidos',
        'Serviço finalizado sem intercorrências',
        'Comprovante anexado à ordem',
    ],
    general: [
        'Conferido e validado',
        'Aguardando documentação complementar',
        'Ajuste realizado conforme solicitação',
    ],
};

export function suggestContextualPhrases({ query = '', context = 'general', moduleName = 'general', limit = 3 } = {}) {
    if (!['observation', 'description'].includes(context)) return [];

    const moduleList = MODULE_PHRASES[moduleName] || [];
    const pool = [...moduleList, ...MODULE_PHRASES.general];
    const normQuery = normalizeText(String(query || '').trim());
    const results = [];
    const seen = new Set();

    for (const phrase of pool) {
        const key = phrase.toLowerCase();
        if (seen.has(key)) continue;
        seen.add(key);

        const normPhrase = normalizeText(phrase);
        if (!normQuery) {
            results.push({
                value: phrase,
                label: phrase,
                meta: 'Atalho',
                category: 'Frase',
                score: moduleList.includes(phrase) ? 80 : 62,
                replaceMode: 'phrase',
            });
        } else if (normPhrase !== normQuery && (normPhrase.startsWith(normQuery) || normPhrase.includes(normQuery))) {
            results.push({
                value: phrase,
                label: phrase,
                meta: 'Atalho',
                category: 'Frase',
                score: normPhrase.startsWith(normQuery)
                    ? (moduleList.includes(phrase) ? 102 : 88)
                    : (moduleList.includes(phrase) ? 86 : 72),
                replaceMode: 'phrase',
            });
        }
    }

    results.sort((a, b) => b.score - a.score);
    return results.slice(0, limit);
}
