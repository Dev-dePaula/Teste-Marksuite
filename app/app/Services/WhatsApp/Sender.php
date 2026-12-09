<?php

namespace App\Services\WhatsApp;

use App\Models\WaMessage;
use Illuminate\Support\Facades\Log;

/** Entrega mensagens ao cliente e regista cada uma em wa_messages. Uma falha de envio nunca interrompe as restantes. */
class Sender
{
    /** @param array<int, array> $items mensagens no formato da Cloud API */
    public static function deliver(string $to, array $items): void
    {
        foreach ($items as $it) self::one($to, $it);
    }

    public static function text(string $to, string $body): bool
    {
        return self::one($to, Router::text($body));
    }

    private static function one(string $to, array $msg): bool
    {
        $type = $msg['type'] ?? 'text';
        $shown = $type === 'text' ? ($msg['text']['body'] ?? '') : ($msg['interactive']['body']['text'] ?? '');
        $log = ['phone' => $to, 'direction' => 'out', 'type' => $type, 'body' => mb_substr((string) $shown, 0, 4000)];
        if (!WaApi::enabled()) {
            Log::warning('[whatsapp] desligado (faltam WA_TOKEN / WA_PHONE_NUMBER_ID): mensagem não enviada', ['para' => $to]);
            WaMessage::create($log + ['status' => 'failed', 'error' => 'WhatsApp desligado']);
            return false;
        }
        try {
            $r = WaApi::send($to, $msg);
            WaMessage::create($log + ['waId' => $r['messages'][0]['id'] ?? null, 'status' => 'sent']);
            return true;
        } catch (\Throwable $e) {
            WaMessage::create($log + ['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 300)]);
            return false;
        }
    }
}
