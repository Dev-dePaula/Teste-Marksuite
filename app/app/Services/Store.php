<?php

namespace App\Services;

use App\Support\Modules;
use Illuminate\Support\Facades\DB;

/** Preços dos módulos (Kz) e dados de pagamento por IBAN, geridos no painel super admin. */
class Store
{
    public const FIELDS = ['bank' => 'Banco', 'holder' => 'Titular da conta', 'iban' => 'IBAN', 'instructions' => 'Instruções de pagamento'];

    /** @return array<string,?float> módulo => preço (null = por definir) */
    public static function prices(): array
    {
        $rows = DB::table('module_prices')->pluck('price', 'module');
        $out = [];
        foreach (Modules::keys() as $k) $out[$k] = isset($rows[$k]) && $rows[$k] !== null && (float) $rows[$k] > 0 ? (float) $rows[$k] : null;
        return $out;
    }

    public const UNAVAILABLE = ': ainda não está disponível para compra (em breve).';

    /** Se o módulo se pode vender agora. A Prospecção IA depende por completo da pesquisa na internet. */
    public static function available(string $module): bool { return $module !== 'prosp' || Ai::searchConfigured(); }

    public static function payment(): array
    {
        $rows = DB::table('platform_settings')->pluck('value', 'key');
        $p = [];
        foreach (array_keys(self::FIELDS) as $k) $p[$k] = (string) ($rows[$k] ?? '');
        return $p;
    }

    public const ISSUER = ['name' => 'Empresa emitente (nome)', 'nif' => 'NIF', 'address' => 'Morada', 'ivaNote' => 'Nota de IVA (aparece no comprovativo)'];

    /** Dados do emitente do comprovativo de pagamento. */
    public static function issuer(): array
    {
        $rows = DB::table('platform_settings')->pluck('value', 'key');
        $o = [];
        foreach (array_keys(self::ISSUER) as $k) $o[$k] = (string) ($rows['issuer_' . $k] ?? '');
        return $o;
    }

    public static function configured(): bool { return self::payment()['iban'] !== ''; }

    public static function normIban(string $v): string { return strtoupper(preg_replace('/\s+/', '', $v)); }

    /** IBAN de Angola: AO + 2 dígitos de controlo + 21 dígitos. */
    public static function validIban(string $v): bool { return (bool) preg_match('/^AO\d{23}$/', self::normIban($v)); }
}
