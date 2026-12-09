<?php

namespace App\Console\Commands;

use App\Services\WhatsApp\{Owners, SalesAgent, WaApi};
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/** Diagnóstico do agente de WhatsApp: confere a configuração sem mostrar segredos; --gemini testa a chave da IA. */
class WhatsAppCheckCommand extends Command
{
    protected $signature = 'whatsapp:check {--gemini : chama a IA uma vez para validar a chave}';
    protected $description = 'Confere a configuração do agente de vendas no WhatsApp';

    public function handle(): int
    {
        $c = config('marksuite.whatsapp_agent');
        $ok = true;
        $row = function (string $name, bool $good, string $hint = '') use (&$ok) {
            $this->line(($good ? '  ✔ ' : '  ✘ ') . $name . (!$good && $hint ? " — $hint" : ''));
            $ok = $ok && $good;
        };
        $row('WA_TOKEN', !empty($c['token']), 'gere o token permanente do utilizador do sistema');
        $row('WA_PHONE_NUMBER_ID numérico', ctype_digit((string) $c['phone_number_id']), 'é o ID do número (só dígitos), não o telefone');
        $row('WA_APP_SECRET', !empty($c['app_secret']), 'sem ele o webhook recusa tudo');
        $row('WA_VERIFY_TOKEN', !empty($c['verify_token']), 'invente um texto e use o mesmo na Meta');
        $row('OWNER_PHONES', count(Owners::phones()) > 0, 'números que recebem os avisos de lead');
        $this->line('  ' . (SalesAgent::available() ? '✔' : '•') . ' GEMINI_API_KEY ' . (SalesAgent::available() ? 'definida' : 'vazia (só menu/FAQ, sem IA)'));
        $this->line('  • modo de processamento: ' . $c['async']);

        if (WaApi::enabled()) {
            $r = Http::withToken($c['token'])->get('https://graph.facebook.com/' . $c['graph_version'] . '/' . $c['phone_number_id'], ['fields' => 'display_phone_number,verified_name']);
            $row('Meta aceita o token e o ID do número' . ($r->successful() ? ' (' . $r->json('display_phone_number') . ')' : ''), $r->successful(), (string) $r->json('error.message'));
        }
        if ($this->option('gemini')) {
            $r = Http::withHeaders(['x-goog-api-key' => (string) $c['gemini_key']])->post('https://generativelanguage.googleapis.com/v1beta/models/' . $c['gemini_model'] . ':generateContent',
                ['contents' => [['role' => 'user', 'parts' => [['text' => 'Responda só: ok']]]]]);
            $row('Gemini responde', $r->successful(), (string) $r->json('error.message'));
        }
        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
