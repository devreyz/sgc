<?php

return [
    'image_quota_bytes' => 50 * 1024 * 1024,
    'models' => [
        'correspondence' => ['official_letter', 'Ofício institucional', 'Correspondência dirigida a uma pessoa ou instituição.', '<p>[Apresente o motivo do expediente.]</p><p>[Descreva a solicitação e os encaminhamentos esperados.]</p>'],
        'meeting' => ['minutes', 'Ata de reunião', 'Pauta, deliberações e encerramento.', '<p>Aos [dia] de [mês] de [ano], às [hora], em [local], reuniram-se [participantes], sob a coordenação de [nome].</p><p><strong>Pauta.</strong> [Assuntos discutidos.]</p><p><strong>Deliberações.</strong> [Decisões, responsáveis e prazos.]</p><p>Nada mais havendo a tratar, a reunião foi encerrada às [hora]. A presente ata segue para leitura e aprovação.</p>'],
        'assembly' => ['minutes', 'Ata de assembleia', 'Convocação, quórum e registro da votação.', '<p>Em [data], às [hora], no [local], realizou-se a assembleia da {{organization.name}}, conforme convocação de [data].</p><p><strong>Instalação.</strong> [Chamada, quórum e composição da mesa.]</p><p><strong>Ordem do dia.</strong> [Pauta e deliberações.]</p><p><strong>Votação.</strong> [Resultado de cada deliberação.]</p><p><strong>Encerramento.</strong> [Horário, leitura, aprovação e assinaturas.]</p>'],
        'notice' => ['notice', 'Edital de convocação', 'Convocação de assembleia ou reunião.', '<p>A {{organization.name}} convoca [público] para [evento], em [data], às [horário], em [local].</p><p><strong>Instalação e quórum.</strong> [Indique as condições previstas no estatuto.]</p><p><strong>Ordem do dia.</strong></p><ol><li>[Item de pauta.]</li></ol>'],
        'declaration' => ['declaration', 'Declaração institucional', 'Registro de vínculo, comparecimento ou fato.', '<p>A {{organization.name}} declara, para fins de [finalidade], que [pessoa ou entidade] [descrição do fato].</p><p>[Período ou informações complementares, quando aplicável.]</p>'],
        'authorization' => ['authorization', 'Autorização', 'Objeto, beneficiário e prazo da autorização.', '<p>A {{organization.name}} autoriza [nome e identificação] a [descrever a atividade], em [local], no período de [início] a [fim].</p><p><strong>Condições.</strong> [Limites e responsabilidades.]</p>'],
        'communication' => ['communication', 'Comunicado', 'Aviso interno ou informação aos associados.', '<p><strong>Destinatários.</strong> [Público do comunicado.]</p><p>Comunicamos que [informação principal].</p><p><strong>Prazo e atendimento.</strong> [Data, local ou contato.]</p>'],
        'request' => ['request', 'Requerimento', 'Pedido formal com justificativa e anexos.', '<p><strong>À/ao</strong> [órgão ou responsável].</p><p>A {{organization.name}} requer [objeto do pedido], pelos seguintes motivos: [justificativa].</p><p><strong>Anexos.</strong> [Relação dos documentos apresentados.]</p>'],
        'responsibility' => ['term', 'Termo de responsabilidade', 'Compromissos e identificação das partes.', '<p><strong>Responsável.</strong> [Nome e identificação.]</p><p><strong>Objeto.</strong> [Descreva o compromisso assumido.]</p><p><strong>Prazo e condições.</strong> [Indique vigência e responsabilidades.]</p>'],
        'activity' => ['report', 'Relatório de atividades', 'Registro institucional de atividades e resultados.', '<h2>Período e objetivo</h2><p>[Período e objetivo das atividades.]</p><h2>Atividades realizadas</h2><p>[Descreva as ações, responsáveis e resultados.]</p><h2>Encaminhamentos</h2><p>[Pendências e próximos passos.]</p>'],
        'blank' => ['other', 'Documento em branco', 'Papel institucional com campos livres.', '<p><br></p>'],
    ],
    'fragments' => [
        'identity' => ['header', 'Timbre com logotipo', '<table style="width:100%;border-collapse:collapse;border-bottom:1.25pt solid #314e42"><tr><td style="width:17%;vertical-align:middle;padding:0 8pt 6pt 0">{{cooperativa.logo_img}}</td><td style="vertical-align:middle;padding:0 0 6pt"><strong style="color:#223e33;font-size:11pt">{{cooperativa.nome}}</strong><br><span style="color:#4c5f54;font-size:8pt">CNPJ {{cooperativa.cnpj}}</span></td></tr></table>'],
        'centered' => ['header', 'Timbre centralizado', '<p style="text-align:center;margin:0 0 4pt">{{cooperativa.logo_img}}</p><p style="text-align:center;border-bottom:1pt solid #314e42;padding-bottom:6pt;margin:0"><strong style="color:#223e33;font-size:11pt">{{cooperativa.nome}}</strong><br><span style="color:#4c5f54;font-size:8pt">CNPJ {{cooperativa.cnpj}}</span></p>'],
        'compact' => ['header', 'Identificação compacta', '<table style="width:100%;border-collapse:collapse;border-bottom:1pt solid #314e42"><tr><td style="width:72%;vertical-align:bottom;padding-bottom:5pt"><strong style="color:#223e33;font-size:10pt">{{cooperativa.nome}}</strong></td><td style="text-align:right;vertical-align:bottom;padding-bottom:5pt;color:#4c5f54;font-size:8pt">{{cooperativa.cidade}}/{{cooperativa.estado}}</td></tr></table>'],
        'contact' => ['footer', 'Endereço e contato', '<p style="text-align:center;border-top:0.5pt solid #8b9d91;padding-top:5pt;margin:0;color:#4c5f54;font-size:8pt">{{cooperativa.endereco}}<br>{{cooperativa.telefone}} · {{cooperativa.email}}</p>'],
        'registration' => ['footer', 'Identificação fiscal', '<table style="width:100%;border-collapse:collapse;border-top:0.5pt solid #8b9d91"><tr><td style="padding-top:5pt;color:#4c5f54;font-size:8pt">{{cooperativa.nome}}</td><td style="text-align:right;padding-top:5pt;color:#4c5f54;font-size:8pt">CNPJ {{cooperativa.cnpj}}</td></tr></table>'],
        'simple' => ['footer', 'Assinatura institucional', '<p style="text-align:center;margin:0;color:#4c5f54;font-size:8pt"><strong>{{cooperativa.nome}}</strong></p>'],
    ],
    'snippets' => [
        'Saudação institucional' => 'Prezados Senhores,',
        'Encerramento de ata' => 'Nada mais havendo a tratar, a reunião foi encerrada. Lavrou-se a presente ata, que será submetida à leitura e à aprovação.',
        'Relação de anexos' => 'Anexos: [identifique os documentos que acompanham este expediente].',
        'Local e data' => '{{document.city}}, {{document.date_long}}.',
        'Identificação da organização' => '{{organization.name}} · CNPJ {{organization.document_number}}',
        'Identificação do signatário' => '{{signatory.name}} — {{signatory.position}}',
    ],
];
