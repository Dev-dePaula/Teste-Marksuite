<?php

namespace App\Services\Prospecting;

/** Lê o site de uma empresa e extrai contactos e uma descrição curta. Só devolve o que aparece literalmente na página. */
class SiteReader
{
    private const BAD_EMAIL_DOMAINS = ['example.com', 'example.org', 'domain.com', 'email.com', 'sentry.io', 'wixpress.com', 'sentry-next.wixpress.com', 'yourdomain.com', 'schema.org', 'w3.org'];

    /** @return array{emails: string[], phones: string[], description: ?string, url: string}|null */
    public static function read(string $website): ?array
    {
        $home = SafeHttp::html($website);
        if (!$home) return null;
        $pages = [$home];
        // Uma página de contacto, se a home a indicar.
        if ($link = self::contactLink($home['body'], $home['url'])) {
            if ($c = SafeHttp::html($link)) $pages[] = $c;
        }
        $emails = $phones = [];
        foreach ($pages as $pg) {
            $emails = array_merge($emails, self::emails($pg['body']));
            $phones = array_merge($phones, self::phones($pg['body']));
        }
        $host = preg_replace('/^www\./i', '', strtolower((string) parse_url($home['url'], PHP_URL_HOST)));
        $emails = array_values(array_unique($emails));
        // O email do próprio domínio vem primeiro.
        usort($emails, fn ($a, $b) => (int) str_ends_with($b, '@' . $host) <=> (int) str_ends_with($a, '@' . $host));
        return ['emails' => array_slice($emails, 0, 3), 'phones' => array_slice(array_values(array_unique($phones)), 0, 3), 'description' => self::description($home['body']), 'url' => $home['url']];
    }

    public static function emails(string $html): array
    {
        $text = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        preg_match_all('/[A-Za-z0-9._%+\-]+@[A-Za-z0-9\-]+(?:\.[A-Za-z0-9\-]+)*\.[A-Za-z]{2,}/', $text, $m);
        $out = [];
        foreach ($m[0] as $e) {
            $e = strtolower(rtrim($e, '.'));
            $dom = substr($e, strrpos($e, '@') + 1);
            if (preg_match('/\.(png|jpe?g|gif|svg|webp|css|js)$/', $e) || in_array($dom, self::BAD_EMAIL_DOMAINS, true) || !filter_var($e, FILTER_VALIDATE_EMAIL)) continue;
            $out[] = $e;
        }
        return array_values(array_unique($out));
    }

    /** Telefones de Angola: +244 9XX XXX XXX / 9XX XXX XXX / 2XX XXX XXX. */
    public static function phones(string $html): array
    {
        $text = html_entity_decode(strip_tags(preg_replace('~<(script|style)\b.*?</\1>~is', ' ', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        preg_match_all('/(?<![\d])(?:\+?244[\s.\-]?)?([92]\d{2})[\s.\-]?(\d{3})[\s.\-]?(\d{3})(?![\d])/', $text, $m, PREG_SET_ORDER);
        $out = [];
        foreach ($m as $x) $out[] = '+244 ' . $x[1] . ' ' . $x[2] . ' ' . $x[3];
        return array_values(array_unique($out));
    }

    public static function description(string $html): ?string
    {
        $get = function (string $pattern) use ($html) {
            return preg_match($pattern, $html, $m) ? trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8')) : null;
        };
        $title = $get('~<title[^>]*>(.*?)</title>~is');
        $desc = $get('~<meta[^>]+name=["\']description["\'][^>]*content=["\']([^"\']*)["\']~i') ?: $get('~<meta[^>]+content=["\']([^"\']*)["\'][^>]*name=["\']description["\']~i')
            ?: $get('~<meta[^>]+property=["\']og:description["\'][^>]*content=["\']([^"\']*)["\']~i');
        $h = [];
        if (preg_match_all('~<h[12][^>]*>(.*?)</h[12]>~is', $html, $mm)) foreach (array_slice($mm[1], 0, 4) as $t) { $t = trim(preg_replace('/\s+/', ' ', strip_tags($t))); if ($t !== '') $h[] = $t; }
        $out = trim(implode(' · ', array_filter([$title, $desc, implode(' / ', $h)])));
        $out = preg_replace('/\s+/', ' ', $out);
        return $out === '' ? null : mb_substr($out, 0, 500);
    }

    private static function contactLink(string $html, string $base): ?string
    {
        if (!preg_match_all('~<a\b[^>]*href=["\']([^"\'#]+)["\'][^>]*>(.*?)</a>~is', $html, $m, PREG_SET_ORDER)) return null;
        foreach ($m as $a) {
            if (!preg_match('/contact|fale[-\s]?conosco/i', $a[1] . ' ' . strip_tags($a[2]))) continue;
            if (preg_match('~^(mailto|tel|javascript):~i', $a[1])) continue;
            $url = preg_match('~^https?://~i', $a[1]) ? $a[1] : self::join($base, $a[1]);
            // só no mesmo site
            $h1 = preg_replace('/^www\./i', '', strtolower((string) parse_url($base, PHP_URL_HOST)));
            $h2 = preg_replace('/^www\./i', '', strtolower((string) parse_url($url, PHP_URL_HOST)));
            if ($h1 === $h2) return $url;
        }
        return null;
    }

    private static function join(string $base, string $rel): string
    {
        $b = parse_url($base);
        $root = $b['scheme'] . '://' . $b['host'] . (isset($b['port']) ? ':' . $b['port'] : '');
        if (str_starts_with($rel, '//')) return $b['scheme'] . ':' . $rel;
        if (str_starts_with($rel, '/')) return $root . $rel;
        return $root . rtrim(dirname($b['path'] ?? '/'), '/') . '/' . $rel;
    }
}
