<?php

return [
    // versão (data) dos Termos de Utilização e da Política de Privacidade; mudar quando o texto mudar
    'terms_version' => '2026-12-08',

    // Módulos de venda com que uma empresa NOVA começa: vazio = só a base (Centro de Comando, Empresas, Tutorial, Configurações, Monitorização). 'all' = todos.
    'default_modules' => (function () { $v = trim((string) env('DEFAULT_MODULES', '')); return $v === 'all' ? 'all' : array_values(array_filter(array_map('trim', explode(',', $v)))); })(),
    // Registo directo no sistema (POST /api/auth/register). Desligue em produção: a compra faz-se pelo checkout da landing.
    'registration_open' => filter_var(env('REGISTRATION_OPEN', true), FILTER_VALIDATE_BOOLEAN),
    // Quem recebe o aviso de novo comprovativo (separados por vírgula). Vazio = os super admins.
    'admin_notify' => array_values(array_filter(array_map('trim', explode(',', (string) env('ADMIN_NOTIFY_EMAIL', ''))))),
    // Duração do teste gratuito (plano "teste"), em dias.
    'trial_days' => (int) env('TRIAL_DAYS', 7),
    // Depois de terminar o teste, bloqueia o acesso à API até a conta passar a um plano pago (ou o SuperAdmin prorrogar).
    'trial_enforce' => filter_var(env('TRIAL_ENFORCE', true), FILTER_VALIDATE_BOOLEAN),
    // Módulos escondidos de todo o sistema (menu de todas as contas, site, pacotes e loja) até estarem prontos para venda.
    // Os dados ficam intactos: para reactivar, tire a chave daqui (ex.: MODULES_HIDDEN=uni) ou deixe vazio, e corra config:clear.
    'hidden_modules' => array_values(array_filter(array_map('trim', explode(',', (string) env('MODULES_HIDDEN', 'fat,uni'))))),
    'timezone' => env('MARKSUITE_TZ', 'Africa/Luanda'),
    // Hora (local) a partir da qual e até à qual os avisos de vencimento podem ser enviados.
    'notify_from_hour' => (int) env('TRIAL_NOTIFY_FROM', 8),
    'notify_to_hour' => (int) env('TRIAL_NOTIFY_TO', 20),

    // Integração com o agente de vendas (WhatsApp). Os dois lados assinam os pedidos com HMAC-SHA256 (segredos DIFERENTES por sentido).
    'agent' => [
        // Agente -> MarkSuite (criar testes). Mínimo 32 caracteres; sem segredo a rota fica desligada (fail-closed).
        'secret' => (string) env('AGENT_API_SECRET', ''),
        'secret_prev' => (string) env('AGENT_API_SECRET_PREV', ''), // rotação sem parar o serviço
        'allow_ips' => array_values(array_filter(array_map('trim', explode(',', (string) env('AGENT_ALLOW_IPS', ''))))),
        'max_trials_per_day' => (int) env('AGENT_MAX_TRIALS_PER_DAY', 50),
        // MarkSuite -> agente (avisos de vencimento).
        'url' => rtrim((string) env('AGENT_URL', ''), '/'),
        'notify_secret' => (string) env('AGENT_NOTIFY_SECRET', ''),
        // Endereço que o cliente recebe para entrar.
        'login_url' => (string) env('PUBLIC_APP_URL', ''),
    ],

    // WhatsApp comercial do site (só dígitos com indicativo, ex.: 244923000000). Vazio = botão oculto.
    'whatsapp' => preg_replace('/\D+/', '', (string) env('SITE_WHATSAPP', '')),

    // Agente de vendas no WhatsApp (corre dentro do próprio MarkSuite). Os valores vêm do .env; sem token e ID do número fica desligado.
    'whatsapp_agent' => [
        'token' => (string) env('WA_TOKEN', ''),                       // token permanente do utilizador do sistema (Meta)
        'phone_number_id' => (string) env('WA_PHONE_NUMBER_ID', ''),   // ID NUMÉRICO do número (não o número de telefone)
        'app_secret' => (string) env('WA_APP_SECRET', ''),             // valida a assinatura X-Hub-Signature-256 do webhook
        'verify_token' => (string) env('WA_VERIFY_TOKEN', ''),         // frase usada na verificação inicial do webhook
        'graph_version' => (string) env('WA_GRAPH_VERSION', 'v21.0'),
        // Dono e atendentes: recebem os avisos de lead e podem usar os comandos /leads, /r, /devolver... (só dígitos, com indicativo; separados por vírgula)
        'owner_phones' => array_values(array_filter(array_map(fn ($p) => preg_replace('/\D+/', '', $p), explode(',', (string) env('OWNER_PHONES', ''))))),
        'site_url' => rtrim((string) env('SITE_URL', ''), '/'),        // vazio = APP_URL
        'agent_name' => (string) env('SALES_AGENT_NAME', 'Vendas MarkSuite'),
        // after_response (recomendado, PHP-FPM) | queue (precisa do cron queue:work) | sync (só testes)
        'async' => (string) env('WA_ASYNC', 'after_response'),
        'gemini_key' => (string) env('GEMINI_API_KEY', ''),
        'gemini_model' => (string) env('GEMINI_MODEL', 'gemini-3.1-flash-lite'),
        'gemini_thinking' => (string) env('GEMINI_THINKING', 'low'),
        'max_msgs_per_hour' => (int) env('WA_MAX_MSGS_HOUR', 40),     // protege o custo da IA por cliente
    ],
];
