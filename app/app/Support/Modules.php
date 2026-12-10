<?php

namespace App\Support;

use Carbon\Carbon;

/**
 * Catálogo de módulos vendáveis em separado. Cada empresa-cliente tem em `tenants.modules` a lista dos que contratou.
 * Os módulos BASE (Centro de Comando, Empresas, Configurações, Tutorial, Monitorização) estão sempre disponíveis.
 */
class Modules
{
    /** id do menu => nome (módulos que se vendem/bloqueiam) */
    public const CATALOG = [
        'crm' => 'Comercial (CRM)', 'prosp' => 'Prospecção IA', 'proj' => 'Projectos', 'fin' => 'Financeiro', 'fat' => 'Faturação',
        'cont' => 'Contabilidade', 'pes' => 'Pessoas', 'ops' => 'Operações', 'decisoes' => 'Decisões', 'memoria' => 'Memória Corporativa',
        'estr' => 'Estratégia (OKR)', 'bi' => 'Relatórios (BI)', 'analise' => 'Central de Análise', 'ia' => 'Automação & IA', 'uni' => 'Universidade',
    ];

    public const BASE = ['cc', 'emp', 'conf', 'tut', 'mon', 'mod'];

    /**
     * Módulos escondidos de todo o sistema (venda, site, pacotes, testes e menu de TODAS as contas) até estarem prontos.
     * Os dados e o que está gravado em `tenants.modules` ficam intactos: para reactivar basta tirar de MODULES_HIDDEN (.env).
     */
    public static function hidden(): array { return (array) config('marksuite.hidden_modules', ['fat', 'uni']); }

    /** Módulos que existem para venda/uso agora (catálogo sem os escondidos). */
    public static function visible(): array { return array_values(array_diff(array_keys(self::CATALOG), self::hidden())); }

    /** primeiro segmento da rota /api/... => módulos que dão acesso (qualquer um). Rotas não listadas são livres (base). */
    public const ROUTES = [
        'opportunities' => ['crm'], 'prospect' => ['prosp'], 'projects' => ['proj'],
        'invoices' => ['fat', 'fin'], 'receipts' => ['fat', 'fin'], 'expenses' => ['fat', 'fin'], 'suppliers' => ['fat', 'fin'], 'movements' => ['fin'],
        'accounting' => ['cont'], 'employees' => ['pes'], 'processes' => ['ops'], 'process-actions' => ['ops'], 'courses' => ['uni'],
        'documents' => ['fat'], 'notifications' => ['fat'], 'compliance' => ['fat'], 'iva' => ['fat'], 'late' => ['fat'], 'billing-meta' => ['fat'],
        'contacts' => ['fat', 'crm', 'fin'], 'items' => ['fat', 'fin'],
        'decisions' => ['decisoes'], 'memory' => ['memoria'], 'okrs' => ['estr'], 'key-results' => ['estr'],
        'automations' => ['ia'], 'ai' => ['ia'], 'analytics' => ['analise'],
    ];

    /** Texto para a lista do superadmin (valor cru da coluna JSON). */
    public static function summary(?string $raw): string
    {
        if ($raw === null) return 'todos';
        $names = array_map(fn ($k) => self::CATALOG[$k] ?? $k, json_decode($raw, true) ?: []);
        return $names ? implode(', ', $names) : 'nenhum';
    }

    public static function keys(): array { return array_keys(self::CATALOG); }

    /** Lista normalizada (só chaves válidas). */
    public static function clean($v): array
    {
        return array_values(array_intersect(self::keys(), is_array($v) ? $v : []));
    }

    /** Teste grátis pedido na home, já activado com o código e dentro dos 7 dias: todos os módulos estão liberados. (Outras contas de teste mantêm os módulos que têm.) */
    public static function trialActive($tenant): bool
    {
        return $tenant && $tenant->plan === 'teste' && $tenant->trialActivatedAt && $tenant->trialEndsAt && $tenant->trialEndsAt->isFuture();
    }

    /** Módulos que a empresa pode usar agora: durante o teste, todos; depois, só os comprados (e ainda válidos). */
    public static function of($tenant): array
    {
        return array_values(array_diff(self::ofAll($tenant), self::hidden()));
    }

    /** Como of(), mas sem esconder os módulos ocultos (hidden()). */
    private static function ofAll($tenant): array
    {
        if (self::trialActive($tenant)) return self::keys();
        $list = self::purchased($tenant);
        // Teste VENCIDO: só conta o que foi realmente comprado (com validade), nunca os módulos que vieram por omissão no cadastro.
        if ($tenant && $tenant->plan === 'teste' && $tenant->trialEndsAt && $tenant->trialEndsAt->isPast()) {
            $exp = $tenant->modulesExpiry ?? [];
            $list = array_values(array_filter($list, fn ($k) => !empty($exp[$k])));
        }
        return $list;
    }

    /** Módulos contratados/comprados (sem contar o teste). `modules` nulo = todos. Os que já expiraram deixam de estar activos. */
    public static function purchased($tenant): array
    {
        $m = $tenant?->modules;
        $list = $m === null ? self::keys() : self::clean($m);
        $exp = $tenant?->modulesExpiry ?? [];
        return array_values(array_filter($list, fn ($k) => empty($exp[$k]) || Carbon::parse($exp[$k])->isFuture()));
    }

    /** Data de validade de um módulo (ou null = sem validade). */
    public static function expiry($tenant, string $key): ?Carbon
    {
        $e = ($tenant?->modulesExpiry ?? [])[$key] ?? null;
        return $e ? Carbon::parse($e) : null;
    }

    /** Activa (ou renova) módulos por `$months` mês(es), somando à validade actual se ainda for futura. Devolve módulo => nova validade. */
    public static function activate($tenant, array $keys, int $months = 1): array
    {
        $exp = $tenant->modulesExpiry ?? [];
        $until = [];
        foreach (self::clean($keys) as $k) {
            $cur = self::expiry($tenant, $k);
            $base = $cur && $cur->isFuture() ? $cur : now();
            $exp[$k] = $until[$k] = $base->copy()->addMonthsNoOverflow($months);
        }
        $tenant->update(['modules' => self::clean(array_merge($tenant->modules ?? [], array_keys($until))),
            'modulesExpiry' => array_map(fn ($d) => $d instanceof Carbon ? $d->toDateTimeString() : $d, $exp)]);
        return $until;
    }

    public static function has($tenant, string $key): bool
    {
        return in_array($key, self::BASE, true) || in_array($key, self::of($tenant), true);
    }
}
