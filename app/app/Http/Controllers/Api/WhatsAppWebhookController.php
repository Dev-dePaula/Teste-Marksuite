<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessWhatsAppMessage;
use App\Models\WaMessage;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/** Webhook da WhatsApp Cloud API (Meta): GET verifica o endereço; POST recebe mensagens e estados de entrega. */
class WhatsAppWebhookController extends Controller
{
    /** GET: verificação inicial. A Meta envia hub.mode, hub.verify_token e hub.challenge (o PHP troca o ponto por "_"). */
    public function verify(Request $r)
    {
        $q = fn (string $k) => (string) ($r->query('hub_' . $k) ?? $r->query('hub.' . $k) ?? '');
        $token = (string) config('marksuite.whatsapp_agent.verify_token');
        $ok = $q('mode') === 'subscribe' && $token !== '' && hash_equals($token, $q('verify_token'));
        Log::info('[whatsapp] verificação do webhook: ' . ($ok ? 'OK' : 'RECUSADA (token diferente)'));
        return response($ok ? $q('challenge') : 'forbidden', $ok ? 200 : 403)->header('Content-Type', 'text/plain');
    }

    /** POST: valida a assinatura (X-Hub-Signature-256) e responde logo; o tratamento corre depois. Sem WA_APP_SECRET recusa tudo. */
    public function receive(Request $r)
    {
        $secret = (string) config('marksuite.whatsapp_agent.app_secret');
        $raw = $r->getContent();
        $expected = 'sha256=' . hash_hmac('sha256', $raw, $secret);
        if ($secret === '' || !hash_equals($expected, (string) $r->header('X-Hub-Signature-256'))) {
            Log::warning('[whatsapp] POST recusado: assinatura inválida');
            return response('bad signature', 401);
        }
        $body = json_decode($raw, true);
        foreach ((array) ($body['entry'] ?? []) as $entry) {
            foreach ((array) ($entry['changes'] ?? []) as $change) {
                $v = (array) ($change['value'] ?? []);
                foreach ((array) ($v['statuses'] ?? []) as $st) {
                    if (!empty($st['id'])) WaMessage::where('waId', $st['id'])->update(['status' => (string) ($st['status'] ?? ''), 'error' => isset($st['errors']) ? mb_substr(json_encode($st['errors'], JSON_UNESCAPED_UNICODE), 0, 300) : null]);
                    if (!empty($st['errors'])) Log::warning('[whatsapp] entrega falhou', ['para' => $st['recipient_id'] ?? null, 'erros' => $st['errors']]);
                }
                foreach ((array) ($v['messages'] ?? []) as $m) $this->accept((array) $m);
            }
        }
        return response('ok', 200);
    }

    private function accept(array $m): void
    {
        if (empty($m['id']) || empty($m['from'])) return;
        try { // a Meta reenvia a mesma mensagem se demorar a responder: o waId único garante que só tratamos uma vez
            $row = WaMessage::firstOrCreate(['waId' => $m['id']], [
                'phone' => preg_replace('/\D+/', '', (string) $m['from']), 'direction' => 'in', 'type' => (string) ($m['type'] ?? 'text'),
                'body' => mb_substr((string) ($m['text']['body'] ?? $m['interactive']['button_reply']['title'] ?? $m['interactive']['list_reply']['title'] ?? ''), 0, 4000),
            ]);
        } catch (QueryException $e) {
            return; // outra requisição acabou de gravar a mesma mensagem
        }
        if (!$row->wasRecentlyCreated) return;
        match ((string) config('marksuite.whatsapp_agent.async')) {
            'queue' => ProcessWhatsAppMessage::dispatch($m),
            'sync' => ProcessWhatsAppMessage::dispatchSync($m),
            default => ProcessWhatsAppMessage::dispatchAfterResponse($m),
        };
    }
}
