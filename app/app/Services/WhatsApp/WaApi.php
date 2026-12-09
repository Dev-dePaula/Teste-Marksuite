<?php

namespace App\Services\WhatsApp;

use Illuminate\Support\Facades\{Http, Log};

/** Cliente da WhatsApp Cloud API (Meta). */
class WaApi
{
    public static function enabled(): bool
    {
        return config('marksuite.whatsapp_agent.token') !== '' && config('marksuite.whatsapp_agent.phone_number_id') !== '';
    }

    public static function graph(string $path): string
    {
        return 'https://graph.facebook.com/' . config('marksuite.whatsapp_agent.graph_version') . '/' . ltrim($path, '/');
    }

    /** Envia uma mensagem (texto, botões ou lista) já no formato da Cloud API. Devolve a resposta da Meta; lança RuntimeException se falhar. */
    public static function send(string $to, array $message): array
    {
        $c = config('marksuite.whatsapp_agent');
        $res = Http::timeout(15)->withToken($c['token'])->acceptJson()
            ->post(self::graph($c['phone_number_id'] . '/messages'), ['messaging_product' => 'whatsapp', 'to' => $to] + $message);
        if (!$res->successful()) {
            $err = $res->json('error.message') ?: 'WhatsApp HTTP ' . $res->status();
            Log::error('[whatsapp] erro ao enviar', ['status' => $res->status(), 'code' => $res->json('error.code'), 'erro' => $err, 'para' => $to]);
            throw new \RuntimeException($err);
        }
        return (array) $res->json();
    }

    public static function text(string $to, string $body): array
    {
        return self::send($to, Router::text($body));
    }
}
