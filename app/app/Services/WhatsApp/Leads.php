<?php

namespace App\Services\WhatsApp;

use App\Models\WaSession;
use Illuminate\Support\Facades\DB;

/** Leads do WhatsApp: cadastro validado, pontuação e passagem à equipa. Usa a tabela `leads` da plataforma (a mesma do Super Admin). */
class Leads
{
    public const ACK = 'Perfeito! A nossa equipa já recebeu o seu pedido e continua esta conversa consigo por aqui. 🙏';
    public const STATUS = ['NOVO', 'CONTACTADO', 'CONVERTIDO', 'PERDIDO'];

    // ------------------------------------------------------------ validação
    public static function normPhone(?string $raw): ?string
    {
        $d = preg_replace('/\D/', '', (string) $raw);
        if (str_starts_with($d, '00')) $d = substr($d, 2);
        if (strlen($d) === 9 && $d[0] === '9') $d = '244' . $d; // telemóvel angolano sem indicativo
        return preg_match('/^\d{11,15}$/', $d) ? $d : null;
    }

    public static function normNif(?string $raw): string { return strtoupper((string) preg_replace('/[\s.\-]/', '', (string) $raw)); }
    public static function nifValid(?string $raw): bool
    {
        $d = self::normNif($raw);
        return (bool) (preg_match('/^\d{10}$/', $d) || preg_match('/^\d{9}[A-Z]{2}\d{3}$/', $d)); // NIF ou BI
    }

    // ------------------------------------------------------------ pontuação (0–100): quente ≥ 70, morno ≥ 40
    public static function score(array $p): array
    {
        $s = ['agora' => 40, 'este_mes' => 25, 'a_pesquisar' => 5][$p['urgencia'] ?? ''] ?? 10;
        if (($p['decisor'] ?? null) === true) $s += 25;
        $u = (int) ($p['users'] ?? 0);
        if ($u >= 5) $s += 15; elseif ($u >= 2) $s += 8;
        if (count((array) ($p['interests'] ?? [])) >= 2) $s += 10;
        if (!empty($p['nif']) && !empty($p['email'])) $s += 10;
        $s = min(100, $s);
        return ['pontos' => $s, 'nivel' => $s >= 70 ? 'QUENTE' : ($s >= 40 ? 'MORNO' : 'FRIO')];
    }

    // ------------------------------------------------------------ acesso
    public static function find(string $phone): ?object
    {
        return DB::table('leads')->where('waPhone', $phone)->first();
    }

    /** Procura por número, aceitando as variantes do 9.º dígito de números do Brasil. */
    public static function findAny(string $phone): ?object
    {
        return DB::table('leads')->whereIn('waPhone', Owners::variants($phone))->first();
    }

    public static function profile(?object $lead): array
    {
        return $lead && $lead->profile ? (json_decode($lead->profile, true) ?: []) : [];
    }

    // ------------------------------------------------------------ gravar
    /** Grava ou actualiza o lead. Devolve ['ok'=>true,...] ou ['ok'=>false,'erros'=>[campo=>mensagem]]. */
    public static function save(string $phone, array $in, ?array $ad): array
    {
        $errors = [];
        $name = trim((string) ($in['name'] ?? ''));
        $company = trim((string) ($in['company'] ?? ''));
        $email = strtolower(trim((string) ($in['email'] ?? '')));
        if (mb_strlen($name) < 2) $errors['name'] = 'Informe o nome';
        if (mb_strlen($company) < 2) $errors['company'] = 'Informe o nome da empresa';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors['email'] = 'E-mail inválido';
        if (!empty($in['nif']) && !self::nifValid($in['nif'])) $errors['nif'] = 'NIF/BI inválido (NIF: 10 dígitos)';
        $contact = !empty($in['phone']) ? self::normPhone($in['phone']) : $phone;
        if (!empty($in['phone']) && !$contact) $errors['phone'] = 'Telefone inválido';
        if (($in['consent'] ?? null) !== true) $errors['consent'] = 'É necessário o consentimento para a equipa o contactar';
        if ($errors) return ['ok' => false, 'erros' => $errors];

        $prev = self::find($phone);
        $pp = self::profile($prev);
        $keep = fn (string $k, $v) => $v ?? ($pp[$k] ?? null);
        $profile = [
            'nif' => !empty($in['nif']) ? self::normNif($in['nif']) : ($pp['nif'] ?? null),
            'role' => $keep('role', $in['role'] ?? null),
            'users' => $keep('users', isset($in['users']) ? (int) $in['users'] : null),
            'interests' => isset($in['interests']) ? array_values(array_map('strval', (array) $in['interests'])) : ($pp['interests'] ?? []),
            'dor' => $keep('dor', $in['dor'] ?? null),
            'sistemaAtual' => $keep('sistemaAtual', $in['sistema_atual'] ?? null),
            'decisor' => $keep('decisor', $in['decisor'] ?? null),
            'urgencia' => $keep('urgencia', $in['urgencia'] ?? null),
            'planInterest' => $keep('planInterest', $in['plan_interest'] ?? null),
            'ad' => $ad ?? ($pp['ad'] ?? null),
            'summary' => $pp['summary'] ?? null,
            'handoffReason' => $pp['handoffReason'] ?? null,
        ];
        $score = self::score($profile + ['email' => $email]);
        $row = [
            'name' => mb_substr($name, 0, 120), 'email' => $email, 'phone' => $contact, 'company' => mb_substr($company, 0, 120),
            'message' => isset($in['message']) ? mb_substr((string) $in['message'], 0, 1000) : ($prev->message ?? null),
            'source' => $ad ? 'anuncio' : 'whatsapp', 'waPhone' => $phone, 'score' => $score['pontos'], 'scoreLevel' => $score['nivel'],
            'consentAt' => $prev->consentAt ?? now(), 'profile' => json_encode($profile, JSON_UNESCAPED_UNICODE), 'updated_at' => now(),
        ];
        if ($prev) DB::table('leads')->where('id', $prev->id)->update($row);
        else DB::table('leads')->insert($row + ['status' => 'NOVO', 'created_at' => now()]);
        return ['ok' => true, 'lead' => $name, 'empresa' => $company, 'pontuacao' => $score];
    }

    // ------------------------------------------------------------ passagem à equipa
    /** Com cadastro feito: marca o lead, desliga o agente para este cliente e avisa o dono e os atendentes. */
    public static function handoff(string $phone, string $motivo, string $resumo): array
    {
        $lead = self::find($phone);
        if (!$lead) return ['error' => 'cadastro pendente: colete os dados e chame save_lead antes'];
        $p = self::profile($lead);
        $p['handoffReason'] = $motivo;
        $p['summary'] = mb_substr($resumo, 0, 1000);
        $score = self::score($p + ['email' => $lead->email]);
        DB::table('leads')->where('id', $lead->id)->update(['profile' => json_encode($p, JSON_UNESCAPED_UNICODE), 'score' => $score['pontos'], 'scoreLevel' => $score['nivel'], 'handoffAt' => now(), 'updated_at' => now()]);
        WaSession::where('phone', $phone)->update(['handoff' => true]);

        $l = fn ($v) => $v ?: '—';
        Owners::notify("🔔 *Lead pronto para fecho* — {$score['nivel']} ({$score['pontos']}/100) · $motivo\n"
            . "{$lead->name} — {$lead->company}" . (!empty($p['role']) ? " ({$p['role']})" : '') . (($p['decisor'] ?? null) === true ? ' · decisor' : '') . "\n"
            . "📧 {$lead->email}" . (!empty($p['nif']) ? " · NIF {$p['nif']}" : '') . (!empty($p['users']) ? " · ~{$p['users']} utilizadores" : '') . "\n"
            . 'Dor: ' . $l($p['dor'] ?? null) . "\nUsa hoje: " . $l($p['sistemaAtual'] ?? null) . ' · Urgência: ' . $l($p['urgencia'] ?? null) . "\n"
            . 'Interesse: ' . ($l(implode(', ', (array) ($p['interests'] ?? [])))) . (!empty($p['planInterest']) ? " · plano {$p['planInterest']}" : '')
            . (!empty($p['ad']['headline']) ? "\nAnúncio: {$p['ad']['headline']}" : '') . "\n\n{$p['summary']}\n\n"
            . "👉 Responda ao cliente: https://wa.me/$phone\nPara responder pelo número da empresa: /r $phone sua mensagem\n"
            . "Quando acabar: /devolver $phone (volta ao agente) · /convertido $phone · /perdido $phone");
        return ['ok' => true, 'nota' => 'Equipa avisada. Diga ao cliente que um colega continua a conversa por aqui; não responda mais depois disto.'];
    }

    /** Sem IA: o cliente pediu a equipa pelo menu. Regista um lead mínimo (sem cadastro) e avisa já. */
    public static function requestContact(string $phone, ?array $ad): void
    {
        $prev = self::find($phone);
        $p = self::profile($prev);
        $p['ad'] = $ad ?? ($p['ad'] ?? null);
        $p['handoffReason'] = 'pediu a equipa pelo menu';
        $p['summary'] = 'Pediu para falar com a equipa pelo menu do WhatsApp. Ainda sem cadastro.';
        $row = ['waPhone' => $phone, 'phone' => $phone, 'source' => $ad ? 'anuncio' : 'whatsapp', 'handoffAt' => now(), 'profile' => json_encode($p, JSON_UNESCAPED_UNICODE), 'updated_at' => now()];
        if ($prev) DB::table('leads')->where('id', $prev->id)->update($row);
        else DB::table('leads')->insert($row + ['name' => 'Cliente do WhatsApp', 'company' => '(sem cadastro)', 'status' => 'NOVO', 'created_at' => now()]);
        WaSession::where('phone', $phone)->update(['handoff' => true]);
        Owners::notify('🔔 *Cliente pede contacto* (sem cadastro)' . (!empty($p['ad']['headline']) ? "\nAnúncio: {$p['ad']['headline']}" : '')
            . "\n👉 Responda ao cliente: https://wa.me/$phone\nPelo número da empresa: /r $phone sua mensagem\nQuando acabar: /devolver $phone · /convertido $phone · /perdido $phone");
    }

    /** Mensagem de um cliente já entregue à equipa: não chama a IA; reencaminha ao dono e confirma só na 1.ª vez. */
    public static function onHandoffMessage(WaSession $s, string $text): ?string
    {
        $lead = self::find($s->phone);
        Owners::notify('💬 ' . ($lead->name ?? $s->phone) . " (https://wa.me/{$s->phone}): " . mb_substr($text, 0, 500));
        if ($s->handoffAcked) return null;
        $s->update(['handoffAcked' => true]);
        return self::ACK;
    }
}
