# Acesso associativo por carteirinha

## Arquitetura encontrada

O SGC usa o guard `web` com `User`, autorização Spatie, middleware por organização,
Policies e Filament. O portal associado resolve a associação por `user_id` e o layout
Campo depende de métodos de `User`. Google, Yahoo e Passkeys continuam nas rotas
existentes. Sanctum e Livewire continuam sujeitos à identidade operacional existente.

O acesso físico usa um guard de request `member` cujo principal é `MemberCardSession`.
Ele nunca autentica um `User`, mesmo se o associado possui `user_id`. O login físico
encerra o guard web e regenera a sessão Laravel. O adaptador de consulta em
`associate/card-access` reutiliza `AssociateFinancialSummaryService` e
`AssociateServiceHistory`, sem executar controladores operacionais ou comandos Livewire.
O contexto vem exclusivamente da credencial e ignora identificadores fornecidos na query.

## Migração

`2026_12_05_000001_create_member_card_credentials.php` adiciona duas tabelas e
`associates.card_photo_path`. Executar `php artisan migrate` no processo de atualização.
Nenhuma migração foi executada contra os dados reais durante a implementação.

## Emissão e revogação

No portal, abra **Carteirinhas** e localize o sócio pelo nome ou pela matrícula. A consulta,
a foto, a emissão e a reimpressão exigem sessão web de usuário ativo, organização
válida e a autorização `access-links.create`. A revogação manual exige também
autenticação recente e a autorização `access-links.revoke`. Pelo atalho de
mensalidades, vale a autorização `manage_associative_contributions`.

Cada emissão gera um identificador aleatório de 256 bits para o QR do verso e quatro
caracteres Crockford Base32 para o marcador CampoDot da frente. O marcador usa 28
pontos para os dados e a verificação CRC, mais quatro referências geométricas. O PDF
de emissão concentra os dois elementos e é entregue com `no-store`. Segunda via gera
nova credencial, revoga as anteriores e encerra suas sessões. O token de validação
documental também gira.

A ficha do associado mostra as carteiras emitidas e permite abrir ou imprimir o
PDF original. O PDF é criptografado e fica no disco privado do SGC. Emissões
anteriores à guarda do PDF aparecem no histórico com o arquivo indisponível.
O atalho de mensalidades reaproveita o arquivo da carteira ativa. Para substituir
uma carteira ativa, confirme a segunda via na ficha do associado.

O encarte anual pode ser impresso separadamente pelo portal de contribuições ou
pela carteira do sócio, com as mensalidades previstas ou com os 12 meses em branco.

O QR abre os detalhes públicos em `/member-access/{identifier}` via `/c/{compact}`.
A opção “Entrar com carteirinha” na tela de login começa pela leitura do QR. Depois
da confirmação de duas leituras consecutivas da frente, o navegador envia um POST
com CSRF, identificador, SHA-256 da URL do QR e código lido. O leitor processa a
imagem no dispositivo.

Carteirinhas antigas continuam com validação pública. `CAMPODOT_LEGACY_LOGIN=true`
libera temporariamente o login com o código numérico das carteirinhas anteriores.

O recorte fotográfico produz JPEG 600 × 800 com escala uniforme. A foto fica em disco
privado e é incorporada ao PDF e ao HTML autorizado por data URL. A foto do usuário
continua como fallback quando não existe fotografia associativa.

## Segurança

Cookie próprio criptografado pelo middleware Laravel, HttpOnly, SameSite Lax e Secure
em produção ou HTTPS. O banco guarda apenas SHA-256 do token de sessão aleatório.
Novas sessões têm validade absoluta de oito horas. A resolução consulta revogação,
expiração, associado existente e organização ativa em cada request.

Os cinco erros por IP e origem expiram em 15 minutos. Erros da credencial são contados
sob lock de banco entre IPs diferentes. A partir do quinto erro há bloqueio progressivo
de 15 minutos até 16 horas. O cache compartilhado em instalações com múltiplos nós
mantém os limites por IP consistentes. O bloqueio por credencial independe desse cache.

A credencial física pode ser transferida, fotografada ou perdida. O código não aparece
no QR. Conhecer somente o QR não abre dados privados. O usuário recebe orientação de
revogação por perda na tela de entrada. Erros são genéricos, formulários usam CSRF e
os campos `identifier`, `url_hash` e `code` não são incluídos no flash de erros. A auditoria utiliza
o serviço existente, que remove campos secretos. O Service Worker força rede sem cache
nas rotas de acesso e consulta. Logout revoga a sessão e solicita limpeza de cache e
storage por `Clear-Site-Data`.

## Dados de consulta

O portal oferece resumo, contribuições visíveis, entregas, serviços utilizados,
recebimentos, listagem de comprovantes, histórico sem descrições livres e identificação.
A identificação mostra o CPF ou CNPJ mascarado. Downloads com dados completos e
funções de gestão exigem a autenticação operacional existente.

O hash da URL vincula o POST ao QR lido. A proteção do código em banco usa um HMAC
vinculado ao identificador e à `APP_KEY`, seguido do hash de senha do Laravel.
Planeje a reemissão das carteirinhas CampoDot antes de trocar a `APP_KEY`. Uma foto
pode reproduzir tanto o QR quanto o marcador. Mantenha os limites de tentativa,
a revogação e a autorização somente para consulta.

## Arquivos principais

- `config/auth.php` e `AppServiceProvider`: registro do guard isolado.
- `MemberCardIdentity`, `MemberCardAccess`, `MemberCardContext`: identidade, emissão,
  autenticação, revogação e restrição de contexto.
- `MemberCardCredential` e `MemberCardSession`: persistência independente de `users`.
- `MemberCardAccessController`, `MemberCardAdminController` e `routes/web.php`: entrada,
  consultas próprias, emissão e administração das credenciais.
- `MemberCardPdf`, `wallet/card-pdf`, `wallet/show`, `member-card-photo.js`: impressão e foto.
- `TenantIdentityService`, `AuthenticationRedirector`, `MemberCardValidationController`:
  nome sem usuário, transição para login operacional e validação documental.
- `bootstrap/app.php`, `public/sw.js`: proteção do flash e prevenção de cache.
- `AssociateResource/Pages/ViewAssociate`: entrada na administração pela ficha do membro.
- `auth/member-card`, `auth/member-card-admin`, `associate/card-access`: telas Campo.

## Homologação

Verifique a leitura da frente impressa e do QR em aparelhos reais, a câmera e o
worker em HTTPS atrás do proxy, e o enquadramento de fotos e nomes longos no PDF.
Exclua URLs de credenciais e dados do POST dos logs e da análise de tráfego.
