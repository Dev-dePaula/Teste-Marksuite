<?php

namespace App\Services\WhatsApp;

use App\Models\WaSession;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\{Cache, Log, RateLimiter};

/**
 * Trata uma mensagem recebida: comandos do dono → cliente já com a equipa → menu/FAQ (sem IA) → IA só para texto livre.
 * Uma mensagem de cada vez por cliente (trava), para o histórico da conversa não ficar baralhado.
 */
class Handler
{
    public const BUSY = 'Recebi muitas mensagens seguidas. A nossa equipa vai entrar em contacto consigo em breve.';

    /** @param array $m mensagem no formato do webhook da Meta (from, id, type, text.body, interactive.*, referral) */
    public static function handle(array $m): void
    {
        $from = preg_replace('/\D+/', '', (string) ($m['from'] ?? ''));
        if ($from === '') return;
        try {
            Cache::lock("wa-chat:$from", 120)->block(60, fn () => self::process($from, $m));
        } catch (LockTimeoutException $e) {
            Log::warning('[whatsapp] conversa ocupada, mensagem ignorada', ['cliente' => $from]);
        } catch (\Throwable $e) {
            Log::error('[whatsapp] falha ao tratar a mensagem', ['cliente' => $from, 'erro' => $e->getMessage(), 'em' => $e->getFile() . ':' . $e->getLine()]);
        }
    }

    private static function process(string $from, array $m): void
    {
        $type = (string) ($m['type'] ?? 'text');
        // Toque num botão ou item de lista: o id diz a opção; o título serve de texto para o histórico
        $picked = $type === 'interactive' ? ($m['interactive']['button_reply'] ?? $m['interactive']['list_reply'] ?? null) : null;
        if ($type !== 'text' && !$picked) {
            Sender::text($from, match (true) {
                $type === 'audio' => 'Recebi o seu áudio 🙂 Ainda não consigo ouvir áudios por aqui. Pode escrever em poucas palavras o que precisa?',
                in_array($type, ['image', 'document', 'video', 'sticker'], true) => 'Recebi o seu ficheiro 🙂 Por aqui só consigo ler texto. Pode escrever o que precisa?',
                default => 'Por enquanto só entendo mensagens de texto 🙂 Escreva o que precisa.',
            });
            return;
        }
        $text = $picked ? (string) ($picked['title'] ?? $picked['id'] ?? '') : (string) ($m['text']['body'] ?? '');
        $choice = $picked['id'] ?? null;

        if (Owners::isOwner($from) && str_starts_with(ltrim($text), '/')) { // comandos do dono
            Sender::text($from, Owners::command($text));
            return;
        }

        $s = WaSession::firstOrCreate(['phone' => $from]);
        $s->lastInboundAt = now();
        if (!empty($m['referral']) && !$s->ad) { // veio de um anúncio Click-to-WhatsApp
            $r = $m['referral'];
            $s->ad = ['headline' => mb_substr((string) ($r['headline'] ?? ''), 0, 150), 'body' => mb_substr((string) ($r['body'] ?? ''), 0, 300),
                'url' => $r['source_url'] ?? null, 'sourceId' => $r['source_id'] ?? null];
        }

        if ($s->handoff) { // já está com uma pessoa: a IA não responde
            $reply = Leads::onHandoffMessage($s, $text);
            $s->save();
            if ($reply) Sender::text($from, $reply);
            return;
        }

        $key = "wa-msgs:$from"; // limite por hora: protege o custo da IA
        if (RateLimiter::tooManyAttempts($key, (int) config('marksuite.whatsapp_agent.max_msgs_per_hour'))) {
            $s->save();
            Sender::text($from, self::BUSY);
            return;
        }
        RateLimiter::hit($key, 3600);

        $ai = SalesAgent::available();
        $r = Router::route($text, $choice, $ai);
        if (isset($r['items'])) { $s->save(); Sender::deliver($from, $r['items']); return; }
        if (isset($r['team'])) { // pediu a equipa e não há IA para recolher o cadastro: regista já e avisa
            $s->save();
            Leads::requestContact($from, $s->ad);
            Sender::text($from, Leads::ACK);
            return;
        }
        if (isset($r['ai'])) $text = $r['ai'];
        elseif (!$ai) { $s->save(); Sender::deliver($from, Router::fallbackItems()); return; }

        $out = SalesAgent::converse($s, $text);
        $s->save();
        if (!empty($out['reply'])) Sender::text($from, $out['reply']); // texto primeiro, cartões depois
        Sender::deliver($from, $out['items']);
    }
}
