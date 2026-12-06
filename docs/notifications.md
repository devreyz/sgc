# Notificações do SGC

## Implantacao

1. Execute `php artisan migrate --force`.
2. Configure o Firebase Cloud Messaging conforme a secao abaixo.
3. Execute `php artisan config:cache` e `php artisan route:cache`.
4. Mantenha o dominio em HTTPS.

## Navegador e PWA

Com o SGC aberto, o banner consulta os avisos recentes da organização na Central de Notificações. Ele funciona mesmo que o navegador bloqueie notificações do sistema. No Android nativo, o mesmo banner recebe os eventos do Firebase.

Para receber avisos do sistema com o SGC fechado ou em segundo plano:

1. Use HTTPS no domínio do SGC e deixe `/sw.js` disponível na raiz desse domínio.
2. Use as chaves VAPID do domínio ou execute `php artisan webpush:vapid` uma vez. Mantenha o par estável e guarde a chave privada apenas no servidor.
3. Configure no `.env`:

   ```dotenv
   WEBPUSH_ENABLED=true
   WEBPUSH_VAPID_SUBJECT=mailto:suporte@seu-dominio.com.br
   WEBPUSH_VAPID_PUBLIC_KEY=chave_publica
   WEBPUSH_VAPID_PRIVATE_KEY=chave_privada
   ```

4. Publique os assets atualizados, aplique as migrações, rode `php artisan config:cache`, `php artisan route:cache` e `php artisan queue:restart`. A fila `notifications` precisa estar sendo processada e o servidor precisa conseguir acessar por HTTPS os serviços de push dos navegadores.
5. Entre na organização, abra a **Central de Notificações**, clique em **Ativar neste navegador** e aceite a permissão. Repita nos navegadores que perderam o vínculo durante a desativação anterior. No iPhone/iPad, instale o SGC na tela inicial e acione a permissão dentro do app instalado.

Com um evento habilitado para push, teste com `php artisan notifications:test-push --user=ID_OU_EMAIL --tenant=ID_OU_SLUG`. Confira separadamente o banner com o SGC aberto e a notificação do sistema com o SGC em segundo plano. Se houver aviso apenas na Central, verifique a permissão, a assinatura ativa do navegador e a fila. A notificação do sistema mantém o texto genérico e o clique passa pela Central autenticada.

## Fila em hospedagem compartilhada

Android e Web Push usam a fila `notifications`, processada a cada minuto. Documentos e tarefas comuns continuam a cada cinco minutos. Configure um cron a cada minuto:

```cron
* * * * * cd /caminho/absoluto/do/projeto && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

Nao exponha o scheduler ou o worker por rota HTTP.

Para confirmar pela linha de comando que o cron esta rodando, use:

```bash
php artisan system:cron-status
```

O campo `Ultimo heartbeat do scheduler` deve mudar a cada minuto. A fila `notifications` deve ficar em zero ou diminuir logo apos um envio.

## Limpeza de falhas Web Push legadas

Antes de reativar o Web Push, o modo de consulta pode contar falhas antigas. Use a remoção somente se essas forem as falhas que você deseja descartar:

```bash
php artisan notifications:purge-legacy-webpush
```

Se a quantidade estiver correta, remova somente essas falhas:

```bash
php artisan notifications:purge-legacy-webpush --force
```

O comando procura exclusivamente por `SendWebPushNotification` dentro de `failed_jobs`; ele nao remove falhas do FCM, documentos ou demais filas.

## Operacao

- A central fica em `/{tenant}/notifications`.
- Administradores configuram eventos em `/{tenant}/settings/notifications`.
- A permissao push e solicitada apenas quando o usuario toca em **Ativar notificacoes**.
- Distribuicoes possuem bloqueio fixo de push, mesmo se o banco for alterado manualmente.
- Toda notificacao push tambem gera um registro interno para historico e leitura.
- Endpoints de navegador sao criptografados; somente o hash e pesquisavel.

## Android e Firebase Cloud Messaging

O banco `notifications` e a fonte oficial. O canal FCM somente entrega um aviso resumido e uma rota para o registro da central; o clique volta ao Laravel, que confirma autenticacao, vinculo ativo, tenant e propriedade da notificacao antes de abrir o destino.

Configuracao do servidor:

1. No Firebase, cadastre o app Android `br.rzin.sgc` e baixe `google-services.json` para `android/app/google-services.json`.
2. Ative a Firebase Cloud Messaging API (HTTP v1).
3. Gere uma conta de servico com permissao minima para envio FCM e salve o JSON fora de `public/`, por exemplo em `storage/app/private/firebase/service-account.json`.
4. Configure `FCM_ENABLED=true`, `FCM_PROJECT_ID` e `GOOGLE_APPLICATION_CREDENTIALS` no `.env` do Laravel.
5. Execute `npm install`, `npx cap sync android`, `php artisan migrate --force` e recarregue o cache de configuracao.

Nunca envie o JSON da conta de servico ao repositorio, ao APK ou ao frontend. `google-services.json` identifica o projeto Android, mas tambem fica ignorado no projeto e deve ser instalado no ambiente de build por um canal controlado.

## Ciclo de vida e troca de conta

- Cada instalacao recebe um UUID aleatorio nao secreto. O servidor guarda apenas seu HMAC.
- O token FCM fica criptografado no banco e seu HMAC e usado para pesquisa e rotacao.
- O dispositivo e vinculado ao usuario autenticado e ao identificador aleatorio da sessao Laravel.
- O logout revoga no servidor todos os dispositivos ligados a essa sessao, mesmo se a limpeza nativa falhar.
- O aplicativo tambem tenta excluir o registro e invalidar o token FCM antes de concluir o logout.
- Ao entrar com outra conta, a mesma instalacao e transferida atomicamente para o usuario atual; registros conflitantes sao revogados.
- Um worker sempre reconfirma usuario ativo e vinculo ativo no tenant antes de enviar.

## Teste direcionado

```bash
php artisan notifications:test-push --user=ID_OU_EMAIL --tenant=ID_OU_SLUG
php artisan queue:work --queue=notifications --tries=3
```

O comando cria primeiro a notificacao no banco. O worker entrega a versao resumida a todos os dispositivos Android ativos do usuario. Entregas bem-sucedidas ficam em `push_delivery_receipts`, evitando reenvio do mesmo registro durante uma repeticao da fila.

## Canais Android

- `general`: avisos gerais.
- `operations`: entregas e estoque.
- `documents`: comprovantes e documentos.
- `financial`: eventos financeiros de maior importancia.

O conteudo exibido na tela bloqueada e propositalmente generico. Valores, nomes e outros detalhes permanecem apenas na central autenticada.

### Cantos da Terra

O APK 1.2 introduziu oito canais sonoros nativos `sinorb_*_v1`. A partir do APK 1.3, o app retira do aparelho os canais legados depois de confirmar que as novas categorias existem. O Laravel continua usando os canais anteriores para aparelhos com APK anterior ao 1.2. Reabra o APK atualizado em uma sessão autenticada para renovar o registro do dispositivo.

Os avisos dentro do SGC aparecem de um em um. Deslize para cima ou para os lados, toque em **Fechar** ou pressione **Esc** para avançar a fila. Fechar o aviso preserva a notificação na Central.

Na Central, use **Ativar sons no SGC** ou **Silenciar sons no SGC**. No navegador, um gesto do usuário libera a reprodução dos OGG quando suportados. Em segundo plano, navegador e sistema operacional controlam o som do Web Push. No Android nativo, o som de segundo plano segue as preferências de cada canal.

O scanner toca o efeito de leitura ao reconhecer a carteirinha. Uma falha ao abrir um documento usa o efeito de erro. O efeito de sincronização está incluído para ligar a ações manuais.
