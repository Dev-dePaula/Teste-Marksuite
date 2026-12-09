<?php

namespace App\Services\WhatsApp;

use App\Models\WaSession;
use Illuminate\Support\Facades\DB;

/** Dono e atendentes (OWNER_PHONES): recebem os avisos de lead e podem responder aos clientes pelo número da empresa. */
class Owners
{
    public static function phones(): array
    {
        return (array) config('marksuite.whatsapp_agent.owner_phones');
    }

    /** Números do Brasil: a Meta pode entregar o mesmo telemóvel com ou sem o 9.º dígito (5517 9 9285-3162 / 5517 9285-3162). */
    public static function variants(string $p): array
    {
        if (preg_match('/^55\d{2}9\d{8}$/', $p)) return [$p, substr($p, 0, 4) . substr($p, 5)];
        if (preg_match('/^55\d{2}[6-9]\d{7}$/', $p)) return [$p, substr($p, 0, 4) . '9' . substr($p, 4)];
        return [$p];
    }

    public static function isOwner(string $phone): bool
    {
        foreach (self::phones() as $o) if (in_array($phone, self::variants($o), true)) return true;
        return false;
    }

    public static function notify(string $text): void
    {
        foreach (self::phones() as $p) Sender::text($p, $text);
    }

    public const HELP = 'Comandos do dono: /leads · /r <nº> <mensagem> (responder ao cliente) · /devolver <nº> · /contactado <nº> · /convertido <nº> · /perdido <nº>';

    /** Executa um comando do dono (mensagem que começa por "/") e devolve a resposta em texto. */
    public static function command(string $text): string
    {
        $parts = preg_split('/\s+/', trim($text));
        $cmd = strtolower($parts[0] ?? '');
        $p = Leads::normPhone($parts[1] ?? null);

        if ($cmd === '/leads') {
            $rows = DB::table('leads')->whereNotNull('waPhone')->orderByDesc('id')->limit(10)->get();
            if ($rows->isEmpty()) return 'Ainda não há leads.';
            return $rows->map(fn ($l) => "• {$l->name} — {$l->company} [{$l->status}" . ($l->scoreLevel ? " · {$l->scoreLevel}" : '')
                . ($l->handoffAt && $l->status === 'NOVO' ? ' · com a equipa' : '') . "] {$l->waPhone}")->implode("\n");
        }
        if ($cmd === '/r') { // responder ao cliente PELO MESMO NÚMERO: /r 244923000000 Olá, sou o Paulo...
            $msg = trim(implode(' ', array_slice($parts, 2)));
            $l = $p ? Leads::findAny($p) : null;
            if (!$l) return 'Use: /r 244923000000 sua mensagem (o número do lead).';
            if ($msg === '') return 'Escreva a mensagem depois do número.';
            $ok = Sender::text($l->waPhone, mb_substr($msg, 0, 1500));
            return $ok ? "✅ Mensagem enviada a {$l->name}." : '⚠️ Não consegui enviar. A janela de 24 horas do cliente pode ter fechado: peça para ele escrever primeiro, ou ligue pelo wa.me.';
        }
        if (in_array($cmd, ['/devolver', '/contactado', '/convertido', '/perdido'], true)) {
            if (!$p) return "Use: $cmd 244923000000";
            $l = Leads::findAny($p);
            if (!$l) return 'Lead não encontrado.';
            if ($cmd === '/devolver') {
                WaSession::where('phone', $l->waPhone)->update(['handoff' => false, 'handoffAcked' => false]);
                return "Conversa de {$l->name} devolvida ao agente de vendas.";
            }
            $status = ['/contactado' => 'CONTACTADO', '/convertido' => 'CONVERTIDO', '/perdido' => 'PERDIDO'][$cmd];
            DB::table('leads')->where('id', $l->id)->update(['status' => $status, 'updated_at' => now()]);
            return "{$l->name}: estado $status.";
        }
        return self::HELP;
    }
}
