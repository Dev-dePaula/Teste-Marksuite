<?php

namespace App\Services\Prospecting;

use Illuminate\Support\Facades\Http;

/**
 * Pedidos GET a sites desconhecidos, sem abrir a rede interna (SSRF): só http/https nas portas 80/443, só IPs públicos
 * (validados em cada redirect e fixados no pedido, contra DNS rebinding), tamanho e tempo limitados e robots.txt respeitado.
 */
class SafeHttp
{
    /** Resolve um nome para IPs (substituível nos testes). */
    public static ?\Closure $resolver = null;

    private static array $robots = [];

    public static function reset(): void { self::$robots = []; }

    public static function publicIp(string $ip): bool
    {
        return (bool) filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
    }

    /** IPs públicos do endereço ou null se algum for interno/inválido. */
    private static function safeIps(string $host): ?array
    {
        $host = trim($host, '[]');
        if (filter_var($host, FILTER_VALIDATE_IP)) return self::publicIp($host) ? [$host] : null;
        if (!preg_match('/^[a-z0-9.-]+$/i', $host) || !str_contains($host, '.') || str_ends_with(strtolower($host), '.local') || str_ends_with(strtolower($host), '.internal')) return null;
        $ips = self::$resolver ? (self::$resolver)($host) : self::resolve($host);
        if (!$ips) return null;
        foreach ($ips as $ip) if (!self::publicIp($ip)) return null;
        return array_values($ips);
    }

    private static function resolve(string $host): array
    {
        $out = [];
        foreach (@dns_get_record($host, DNS_A | DNS_AAAA) ?: [] as $r) {
            if (!empty($r['ip'])) $out[] = $r['ip'];
            if (!empty($r['ipv6'])) $out[] = $r['ipv6'];
        }
        return $out;
    }

    /** Devolve ['url'=>final, 'body'=>html] ou null (bloqueado, erro, não é HTML, robots, grande demais). */
    public static function html(string $url): ?array
    {
        $cfg = config('prospect.site');
        for ($i = 0; $i <= $cfg['max_redirects']; $i++) {
            $p = parse_url($url);
            if ($p && !isset($p['path']) && !isset($p['query']) && !isset($p['fragment'])) { $url = rtrim($url, '/') . '/'; $p = parse_url($url); }
            $scheme = strtolower($p['scheme'] ?? '');
            if (!in_array($scheme, ['http', 'https'], true) || empty($p['host']) || isset($p['user']) || isset($p['pass'])) return null;
            $port = $p['port'] ?? ($scheme === 'https' ? 443 : 80);
            if (!in_array($port, [80, 443], true)) return null;
            $ips = self::safeIps($p['host']);
            if (!$ips) return null;
            if (!self::allowedByRobots($scheme, $p['host'], $port, $ips[0], ($p['path'] ?? '/') ?: '/')) return null;

            $res = self::get($url, $p['host'], $port, $ips[0]);
            if (!$res) return null;
            if (in_array($res->status(), [301, 302, 303, 307, 308], true)) {
                $loc = $res->header('Location');
                if (!$loc) return null;
                $url = self::absolute($url, $loc);
                continue;
            }
            if (!$res->ok() || stripos((string) $res->header('Content-Type'), 'html') === false) return null;
            return ['url' => $url, 'body' => self::readLimited($res, $cfg['max_bytes'])];
        }
        return null;
    }

    private static function get(string $url, string $host, int $port, string $ip)
    {
        $cfg = config('prospect.site');
        $opts = ['allow_redirects' => false, 'stream' => true];
        // Fixa o IP validado: o pedido não pode voltar a resolver o nome para outro endereço.
        if (!filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) && defined('CURLOPT_RESOLVE')) $opts['curl'] = [CURLOPT_RESOLVE => ["$host:$port:$ip"]];
        try {
            return Http::withHeaders(['User-Agent' => config('prospect.user_agent'), 'Accept' => 'text/html,*/*;q=0.5'])
                ->timeout($cfg['timeout'])->connectTimeout($cfg['connect_timeout'])->withOptions($opts)->get($url);
        } catch (\Throwable $e) {
            return null;
        }
    }

    private static function readLimited($res, int $max): string
    {
        $body = $res->toPsrResponse()->getBody();
        $out = '';
        while (!$body->eof() && strlen($out) < $max) $out .= $body->read(8192);
        return substr($out, 0, $max);
    }

    private static function absolute(string $base, string $loc): string
    {
        if (preg_match('~^https?://~i', $loc)) return $loc;
        $b = parse_url($base);
        $root = $b['scheme'] . '://' . $b['host'] . (isset($b['port']) ? ':' . $b['port'] : '');
        if (str_starts_with($loc, '//')) return $b['scheme'] . ':' . $loc;
        if (str_starts_with($loc, '/')) return $root . $loc;
        $dir = rtrim(dirname($b['path'] ?? '/'), '/');
        return $root . $dir . '/' . $loc;
    }

    private static function allowedByRobots(string $scheme, string $host, int $port, string $ip, string $path): bool
    {
        $key = strtolower($host) . ':' . $port;
        if (!array_key_exists($key, self::$robots)) {
            $res = self::get("$scheme://$host" . (in_array($port, [80, 443], true) ? '' : ":$port") . '/robots.txt', $host, $port, $ip);
            self::$robots[$key] = ($res && $res->ok()) ? self::parseRobots(self::readLimited($res, 65536)) : [];
        }
        foreach (self::$robots[$key] as $rule) if ($rule !== '' && str_starts_with($path, $rule)) return false;
        return true;
    }

    /** Regras Disallow dos grupos que incluem `*` ou o nosso agente. */
    private static function parseRobots(string $txt): array
    {
        $rules = [];
        $apply = false;
        $prevUa = false;
        foreach (preg_split('/\R/', $txt) as $line) {
            $line = trim(preg_replace('/#.*/', '', $line));
            if ($line === '' || !str_contains($line, ':')) continue;
            [$k, $v] = array_map('trim', explode(':', $line, 2));
            $k = strtolower($k);
            if ($k === 'user-agent') {
                $apply = ($prevUa ? $apply : false) || $v === '*' || stripos($v, 'MarkSuite') !== false;
                $prevUa = true;
                continue;
            }
            $prevUa = false;
            if ($apply && $k === 'disallow') $rules[] = $v;
        }
        return $rules;
    }
}
