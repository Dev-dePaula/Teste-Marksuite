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
];
