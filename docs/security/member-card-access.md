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

Na ficha Filament do associado, usar “Carteirinha e acesso de consulta”. A seção exige
usuário web, organização válida, autenticação recente e a autorização existente
`access-links.create`. Revogar exige também `access-links.revoke`.

Cada emissão gera identificador de 256 bits e código de oito dígitos. O código é
retornado somente no PDF de emissão, sem ser armazenado reversivelmente. Segunda via
gera nova credencial, revoga as anteriores e encerra suas sessões. O token de validação
documental também gira. O PDF é entregue com `no-store` e não é arquivado pelo servidor.

O recorte fotográfico produz JPEG 600 × 800 com escala uniforme. A foto fica em disco
privado e é incorporada ao PDF e ao HTML autorizado por data URL. A foto do usuário
continua como fallback quando não existe fotografia associativa.

## Segurança

Cookie próprio criptografado pelo middleware Laravel, HttpOnly, SameSite Lax e Secure
em produção ou HTTPS. O banco guarda apenas SHA-256 do token de sessão aleatório.
As sessões possuem validade absoluta de 30 dias. A resolução consulta revogação,
expiração, associado existente e organização ativa em cada request.

Os cinco erros por IP e origem expiram em 15 minutos. Erros da credencial são contados
sob lock de banco entre IPs diferentes. A partir do quinto erro há bloqueio progressivo
de 15 minutos até 24 horas. O cache compartilhado em instalações com múltiplos nós
mantém os limites por IP consistentes. O bloqueio por credencial independe desse cache.

A credencial física pode ser transferida, fotografada ou perdida. O código não aparece
no QR. Conhecer somente o QR não abre dados privados. O usuário recebe orientação de
revogação por perda na tela de entrada. Erros são genéricos, formulários usam CSRF e
os campos `identifier` e `code` não são incluídos no flash de erros. A auditoria utiliza
o serviço existente, que remove campos secretos. O Service Worker força rede sem cache
nas rotas de acesso e consulta. Logout revoga a sessão e solicita limpeza de cache e
storage por `Clear-Site-Data`.

## Limites da entrega atual

O adaptador oferece resumo, entregas, serviços utilizados, recebimentos, listagem de
comprovantes, histórico do ledger e identificação digital. A identificação digital não
reexibe o código secreto da emissão. A verificação pública documental permanece separada.

Ainda precisam de integração antes de considerar todo o objetivo concluído:

- Passkey própria para associado sem `User`, com cerimônia e armazenamento independentes.
- Publicação de documentos/comunicados para associados sem usuário.
  As contribuições passaram a integrar o adaptador por `AssociativeContributions`.
- Download dos comprovantes usando o mesmo pipeline de apresentação do portal existente.
- Migração visual completa dos widgets do portal atual para o adaptador restrito.
- Cobertura integral da matriz solicitada, especialmente Livewire, Sanctum, elevação
  forte, enquadramento visual e navegação em aparelhos reais.

Os links de login forte apontam para a autenticação existente. Não há elevação concedida
por credencial física ou por parâmetro de rota.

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

## Verificações executadas

Seis testes direcionados, 83 assertions, passaram em SQLite isolado. Cobriram associado
sem usuário, hash, sessão isolada, segunda via, bloqueio distribuído, administrador
vinculado sem herdar o guard web, manipulação de query, logout, PDF emitido sem usuário,
proporção da caixa fotográfica, verificação pública mínima, tela administrativa e
regressões selecionadas da carteira e das telas existentes de autenticação/segurança.
PHP e JavaScript passaram nas verificações sintáticas. Os demais cenários da matriz
solicitada continuam pendentes conforme a seção de limites.
