<?php

namespace App\Services;

use App\Models\Tenant;
use Carbon\Carbon;

/**
 * Avisos do teste de 7 dias: faltando 2 dias, faltando 1 dia e, no dia do vencimento, a proposta para adquirir o sistema.
 * Cada aviso só é enviado uma vez (o carimbo é gravado depois de o agente confirmar) e só em horário comercial local.
 */
class TrialNotices
{
    public const KINDS = ['d2' => 'trialNotice2At', 'd1' => 'trialNotice1At', 'd0' => 'trialNotice0At'];

    /** Qual aviso deve sair agora para esta empresa (ou null). $now permite testar. */
    public static function due(Tenant $t, ?Carbon $now = null): ?string
    {
        if ($t->plan !== 'teste' || !$t->active || !$t->trialEndsAt) return null;
        $tz = config('marksuite.timezone');
        $now = ($now ?? now())->copy()->setTimezone($tz);
        $days = (int) $now->copy()->startOfDay()->diffInDays($t->trialEndsAt->copy()->setTimezone($tz)->startOfDay(), false); // dias de calendário até ao fim
        if ($days <= 0) return $t->trialNotice0At ? null : 'd0';
        if ($days === 1) return $t->trialNotice1At ? null : 'd1';
        if ($days === 2) return $t->trialNotice2At ? null : 'd2';
        return null;
    }

    public static function businessHours(?Carbon $now = null): bool
    {
        $h = ($now ?? now())->copy()->setTimezone(config('marksuite.timezone'))->hour;
        return $h >= config('marksuite.notify_from_hour') && $h < config('marksuite.notify_to_hour');
    }

    /** Envia os avisos pendentes. Devolve ['enviados'=>n, 'falhas'=>n]. */
    public static function run(bool $force = false, ?Carbon $now = null): array
    {
        $out = ['enviados' => 0, 'falhas' => 0];
        if (!$force && !self::businessHours($now)) return $out;
        $loginUrl = config('marksuite.agent.login_url') ?: rtrim(config('app.url'), '/') . '/app/';
        foreach (Tenant::where('plan', 'teste')->where('active', true)->whereNotNull('trialEndsAt')->get() as $t) {
            $kind = self::due($t, $now);
            if (!$kind) continue;
            $ends = $t->trialEndsAt->copy()->setTimezone(config('marksuite.timezone'));
            if (!$t->agentChat) { // cadastro pela home: aviso por email ao responsável da conta
                $owner = \App\Models\User::where('tenantId', $t->id)->where('isOwner', true)->first();
                $ok = $owner && ModuleMail::trialNotice($owner->email, $owner->name, $t->name, $kind, $ends->format('d/m/Y'));
                if ($ok) { $t->forceFill([self::KINDS[$kind] => now()])->save(); $out['enviados']++; } else $out['falhas']++;
                continue;
            }
            $ok = AgentNotifier::trialNotice([
                'chatPhone' => $t->agentChat, 'kind' => $kind, 'company' => $t->name, 'endsAt' => $ends->format('d/m/Y'),
                'daysLeft' => ['d2' => 2, 'd1' => 1, 'd0' => 0][$kind], 'loginUrl' => $loginUrl,
            ]);
            if ($ok) { $t->forceFill([self::KINDS[$kind] => now()])->save(); $out['enviados']++; } else $out['falhas']++;
        }
        return $out;
    }
}
