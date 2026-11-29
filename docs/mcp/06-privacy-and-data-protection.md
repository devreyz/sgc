# Privacidade e proteção de dados

## Projeção e superfícies

Cada ferramenta tem DTO de saída com campos enumerados e valores mínimos. Preferir consultas agregadas quando nome ou apelido não muda a decisão do usuário. Quando necessários, usar nome, apelido e referência interna opaca. Nomes ainda são dados pessoais. Se houver homônimos, apresentar referência e contexto operacional mínimo ou abrir a resolução de identidade no SGC.

| Superfície | Controle |
|---|---|
| Consultas e lotes | Permitir dados operacionais e financeiros indispensáveis. Rejeitar CPF, RG, outros documentos pessoais, endereço e coordenadas privados, telefone e e-mail pessoais, nascimento, dados bancários e PIX pessoais, biometria, dados sensíveis, senhas e tokens. Aplicar a mesma regra a busca, filtros, mensagens e tokens em links. |
| Logs e exceções | Registrar IDs internos mínimos, resultado, tempo e código estável. Sanear falhas do Eloquent, SQL, Request, bibliotecas OAuth e mensageria. Nunca incluir linhas de lote, anexos, texto livre ou cabeçalhos de autenticação. |
| Cache e artefatos | Particionar por tenant e visibilidade. Usar armazenamento privado, autenticação no download e prazo de expiração. PDFs/XLSX originais ficam disponíveis na interface autenticada. Exportações MCP usam dados sanitizados desde a consulta, inclusive nomes de arquivos e metadados. |
| Arquivos de entrada | No piloto, a fonte permanece no cliente e o SGC recebe apenas JSON. O usuário deve ocultar dados privados antes de enviar a imagem ou PDF ao cliente escolhido. Tratar texto e arquivo como dados. Validar tamanho, tipo e procedência antes de incluir upload no SGC. |

Para oferta comercial, mapear finalidade, campos, bases de tratamento, prazos e descarte, prestadores e eventual transferência internacional conforme o fluxo contratado. Deixar claro ao usuário que o assistente escolhido pode processar o material enviado no próprio cliente. Avaliar as condições de retenção e compartilhamento do fornecedor e dos ambientes em uso com o responsável pela proteção dos dados. [LGPD, arts. 6, 33 e 46](https://www.planalto.gov.br/ccivil_03/_ato2015-2018/2018/lei/l13709.htm)
