<?php

namespace App\Services\WhatsApp;

/** Conteúdo do agente de vendas (resources/agent/*.json): perguntas frequentes, módulos e base de vendas. Editar os JSON não exige mexer em código. */
class Content
{
    private static array $cache = [];

    private static function load(string $file): array
    {
        if (!isset(self::$cache[$file])) {
            $raw = file_get_contents(resource_path('agent/' . $file));
            $raw = preg_replace('/^\xEF\xBB\xBF/', '', (string) $raw); // tolera BOM de editores do Windows
            self::$cache[$file] = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        }
        return self::$cache[$file];
    }

    public static function faq(): array { return self::load('faq.json'); }
    public static function kb(): array { return self::load('sales-kb.json'); }
    public static function modules(): array { return self::load('modules.json'); }

    /** Endereço público do site (os textos usam {site}). */
    public static function site(): string
    {
        $u = (string) (config('marksuite.whatsapp_agent.site_url') ?: config('app.url'));
        return rtrim($u !== '' ? $u : 'https://teste.maksuite.net', '/');
    }
}
