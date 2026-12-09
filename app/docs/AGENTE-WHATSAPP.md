# Agente de vendas no WhatsApp (Laravel)

Atende quem chega pelo anúncio (Click-to-WhatsApp) **dentro do próprio ERP**: sem Node, sem porta, sem proxy. Corre na hospedagem PHP normal.

## Como funciona
1. A Meta chama `POST /api/webhooks/whatsapp` (assinatura `X-Hub-Signature-256` obrigatória; `GET` faz a verificação).
2. Cada mensagem é gravada em `wa_messages` (o `waId` único evita processar duplicados) e tratada **depois** de responder à Meta (`WA_ASYNC`).
3. `Handler`: comandos do dono → cliente já com a equipa → menu/FAQ (sem IA) → IA (Gemini, function calling) só para texto livre.
4. Cadastro validado → `leads` (pontuação QUENTE ≥70, MORNO ≥40) → `handoff_to_human` avisa os `OWNER_PHONES`.

## Configuração (.env)
Ver bloco "Agente de vendas no WhatsApp" em `.env.example`. Nunca coloque segredos em chats ou no Git.

| Variável | Para quê |
|---|---|
| WA_TOKEN | token permanente do utilizador do sistema |
| WA_PHONE_NUMBER_ID | ID numérico do número (não o telefone) |
| WA_APP_SECRET | valida a assinatura do webhook |
| WA_VERIFY_TOKEN | texto livre, igual ao configurado na Meta |
| OWNER_PHONES | números (só dígitos, vírgula) que recebem avisos e usam comandos |
| GEMINI_API_KEY | opcional; sem ela funciona só menu/FAQ |
| WA_ASYNC | `after_response` (padrão), `queue` (exige `queue:work`/cron), `sync` |

## Instalação
```
php artisan migrate
php artisan whatsapp:check --gemini
```
Na Meta (WhatsApp → Configuração): URL `https://SEU-DOMINIO/api/webhooks/whatsapp`, token = `WA_VERIFY_TOKEN`, subscrever **messages**.

## Comandos do dono (pelo WhatsApp)
`/leads` · `/r <nº> <texto>` · `/devolver <nº>` · `/contactado <nº>` · `/convertido <nº>` · `/perdido <nº>`

## Limites e riscos
- Janela de 24 h: texto livre só dentro de 24 h da última mensagem do cliente.
- `after_response` exige PHP-FPM; noutros modos use `WA_ASYNC=queue` com cron a correr `queue:work --stop-when-empty`.
- Conteúdo comercial em `resources/agent/*.json`; entradas com `resposta: null` encaminham para um colega.

## Testes
`vendor/bin/phpunit tests/Feature/WhatsAppAgentTest.php`
