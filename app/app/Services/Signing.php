<?php

namespace App\Services;

use App\Models\Invoice;

/**
 * Assinatura dos documentos segundo as regras de validação da AGT:
 * RSA sobre "data;data-hora de gravação;número;total com impostos;assinatura do documento anterior da mesma série".
 */
class Signing
{
    public static function privateKey()
    {
        $pem = config('agt.private_key') ? str_replace('\n', "\n", config('agt.private_key')) : null;
        $path = config('agt.private_key_path');
        if (!$pem && $path && is_file($path)) $pem = file_get_contents($path);
        return $pem ? (openssl_pkey_get_private($pem) ?: null) : null;
    }

    public static function certified(): bool { return (bool) config('agt.certificate_number'); }

    private static function algo(): int { return config('agt.algo') === 'RSA-SHA256' ? OPENSSL_ALGO_SHA256 : OPENSSL_ALGO_SHA1; }

    public static function message(Invoice $inv, string $number, ?string $prevSignature): string
    {
        return implode(';', [$inv->issueDate->toDateString(), $inv->systemEntryDate, $number,
            number_format(Fiscal::r2($inv->grossTotal), 2, '.', ''), (string) $prevSignature]);
    }

    /** Devolve null sem chave (demonstração). Num programa validado, emitir sem assinatura é recusado. */
    public static function sign(string $message): ?string
    {
        $key = self::privateKey();
        if (!$key || !openssl_sign($message, $sig, $key, self::algo())) {
            if (self::certified()) abort(503, 'Chave de assinatura indisponível: não é possível emitir documentos.');
            return null;
        }
        return base64_encode($sig);
    }

    /** null = não há chave para verificar. */
    public static function verify(string $message, string $signature): ?bool
    {
        $key = self::privateKey();
        if (!$key) return null;
        return openssl_verify($message, base64_decode($signature), openssl_pkey_get_details($key)['key'], self::algo()) === 1;
    }

    /** Menção obrigatória no documento impresso: caracteres 1.º, 11.º, 21.º e 31.º da assinatura. */
    public static function printMark(Invoice $inv): string
    {
        $s = (string) ($inv->signature ?: $inv->hash);
        $chars = implode('', array_map(fn ($i) => $s[$i] ?? '', [0, 10, 20, 30]));
        $n = config('agt.certificate_number');
        if ($n && $inv->signature) return "$chars-Processado por programa validado n.º $n";
        return "$chars-Programa ainda não validado pela AGT. Sem validade fiscal.";
    }
}
