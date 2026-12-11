<?php

namespace App\Services\Prospecting;

use Illuminate\Support\Facades\{Cache, Http};
use Illuminate\Support\Str;

/** Encontra empresas reais no OpenStreetMap (Overpass) por nicho e cidade. Dados públicos; nada é inventado. */
class OsmFinder
{
    /** Filtros Overpass para o nicho escrito pelo utilizador. */
    public static function filters(string $niche): array
    {
        $norm = Str::of(Str::ascii(mb_strtolower($niche)))->replaceMatches('/[^a-z0-9 ]+/', ' ')->toString();
        $out = [];
        foreach (config('prospect.niches') as $n) {
            foreach ($n['words'] as $w) {
                if (str_contains($norm, $w)) { $out = array_merge($out, $n['filters']); break; }
            }
        }
        if ($out) return array_values(array_unique($out));
        // Sem categoria conhecida: procura pelo nome das empresas, só em elementos de negócio.
        $terms = array_values(array_filter(preg_split('/[^\p{L}\d]+/u', mb_strtolower($niche)), fn ($t) => mb_strlen($t) >= 4));
        if (!$terms) return [];
        $re = implode('|', array_map(fn ($t) => preg_replace('/[^\p{L}\d]/u', '', $t), array_slice($terms, 0, 3)));
        return ['["name"~"' . $re . '",i][~"^(office|shop|amenity|craft|tourism|healthcare|industrial)$"~"."]'];
    }

    public static function area(string $location): ?string
    {
        $city = trim(explode(',', $location)[0]);
        $city = preg_replace('/[^\p{L}\d \'\-]/u', '', $city);
        return $city !== '' ? $city : null;
    }

    /** Caixa [sul, oeste, norte, este] da localização (Nominatim, guardada em cache: o pedido é raro e pesado para a fonte). */
    public static function bbox(string $location): ?array
    {
        $key = 'prospect:bbox:' . md5(mb_strtolower($location));
        if ($hit = Cache::get($key)) return $hit;
        try {
            $res = Http::withHeaders(['User-Agent' => config('prospect.user_agent')])->timeout(20)
                ->get('https://nominatim.openstreetmap.org/search', ['q' => $location, 'format' => 'jsonv2', 'limit' => 1, 'countrycodes' => 'ao']);
            $b = $res->ok() ? ($res->json('0.boundingbox') ?: null) : null; // [sul, norte, oeste, este]
        } catch (\Throwable $e) {
            $b = null;
        }
        if (!$b || count($b) !== 4) return null;
        $box = [(float) $b[0], (float) $b[2], (float) $b[1], (float) $b[3]];
        Cache::put($key, $box, now()->addDays(90));
        return $box;
    }

    public static function query(array $filters, array $bbox, int $limit): string
    {
        $box = '(' . implode(',', array_map(fn ($n) => round($n, 5), $bbox)) . ')';
        $q = '[out:json][timeout:40];(';
        foreach ($filters as $f) $q .= 'nwr' . $box . $f . ';';
        return $q . ');out tags center ' . max(50, $limit) . ';';
    }

    /**
     * @return array<int, array{name:string, website:?string, phone:?string, email:?string, city:?string, sourceUrl:string}>
     * @throws \RuntimeException se a localização não for encontrada ou nenhum servidor responder
     */
    public static function find(string $niche, string $location, int $limit = 60): array
    {
        $filters = self::filters($niche);
        $city = self::area($location);
        if (!$filters || !$city) return [];
        $bbox = self::bbox($location) ?? throw new \RuntimeException('Não encontrei a localização "' . mb_substr($location, 0, 60) . '". Escreva a cidade e o país, por exemplo "Luanda, Angola".');
        // O OpenStreetMap muda devagar e os clientes repetem nichos: uma semana de cache poupa a fonte pública.
        $key = 'prospect:osm:' . md5(json_encode([$filters, $bbox, $limit]));
        $elements = Cache::get($key);
        if ($elements === null) {
            $elements = self::request(self::query($filters, $bbox, $limit))['elements'] ?? [];
            if ($elements) Cache::put($key, $elements, now()->addDays(7));
        }
        return self::parse($elements, $city);
    }

    private static function request(string $query): array
    {
        $rounds = app()->runningUnitTests() ? 1 : 2;
        for ($r = 0; $r < $rounds; $r++) {
            if ($r > 0) sleep(5);
            foreach (config('prospect.overpass') as $host) {
                try {
                    $res = Http::asForm()->withHeaders(['User-Agent' => config('prospect.user_agent')])->timeout(75)->connectTimeout(8)->post($host, ['data' => $query]);
                    // Uma resposta vazia com "remark" é erro de execução do servidor (tempo, memória), não "sem resultados".
                    if ($res->ok() && is_array($res->json('elements')) && !($res->json('remark') && !$res->json('elements'))) return $res->json();
                } catch (\Throwable $e) {
                    // tenta o servidor seguinte
                }
            }
        }
        throw new \RuntimeException('A fonte de empresas (OpenStreetMap) não respondeu agora. Tente novamente dentro de alguns minutos.');
    }

    /** Fica só com o que tem nome e algum contacto; os mais completos primeiro. */
    public static function parse(array $elements, string $city): array
    {
        $by = [];
        foreach ($elements as $e) {
            $t = $e['tags'] ?? [];
            $name = trim((string) ($t['name'] ?? ''));
            if ($name === '') continue;
            $site = $t['website'] ?? $t['contact:website'] ?? $t['url'] ?? null;
            $phone = $t['phone'] ?? $t['contact:phone'] ?? $t['contact:mobile'] ?? $t['mobile'] ?? null;
            $email = $t['email'] ?? $t['contact:email'] ?? null;
            $email = $email ? strtolower(trim(explode(';', $email)[0])) : null;
            if ($email && !filter_var($email, FILTER_VALIDATE_EMAIL)) $email = null;
            $site = $site ? trim(explode(';', $site)[0]) : null;
            if (!$site && !$phone && !$email) continue;
            $key = mb_strtolower($name);
            $row = ['name' => mb_substr($name, 0, 160), 'website' => $site, 'phone' => $phone ? mb_substr(trim(explode(';', $phone)[0]), 0, 60) : null, 'email' => $email,
                'city' => $t['addr:city'] ?? $city, 'sourceUrl' => 'https://www.openstreetmap.org/' . ($e['type'] ?? 'node') . '/' . ($e['id'] ?? '')];
            $score = (int) (bool) $row['email'] * 3 + (int) (bool) $row['website'] * 2 + (int) (bool) $row['phone'];
            if (!isset($by[$key]) || $by[$key]['_s'] < $score) $by[$key] = $row + ['_s' => $score];
        }
        uasort($by, fn ($a, $b) => $b['_s'] <=> $a['_s']);
        return array_values(array_map(function ($r) { unset($r['_s']); return $r; }, $by));
    }
}
