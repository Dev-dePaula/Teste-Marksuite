<?php

namespace App\Services\Prospecting;

use Illuminate\Support\Facades\{Cache, DB, Http};
use Illuminate\Support\Str;

/**
 * Encontra empresas reais do OpenStreetMap por nicho e cidade. Dados públicos (© OpenStreetMap contributors, ODbL); nada é inventado.
 * 1.º a tabela local `osm_places` (importada com prospect:osm-fetch + prospect:osm-import, porque os servidores Overpass públicos
 * não são alcançáveis de forma fiável a partir do alojamento partilhado); 2.º a fonte em direto, como complemento.
 */
class OsmFinder
{
    public static function norm(string $s): string
    {
        return trim(Str::of(Str::ascii(mb_strtolower($s)))->replaceMatches('/[^a-z0-9 ]+/', ' ')->toString());
    }

    public static function slug(string $city): string { return str_replace(' ', '-', self::norm($city)); }

    /** Chaves dos grupos de nicho reconhecidos no texto do utilizador. */
    public static function groups(string $niche): array
    {
        $norm = self::norm($niche);
        $out = [];
        foreach (config('prospect.niches') as $n) {
            foreach ($n['words'] as $w) if (str_contains($norm, $w)) { $out[] = $n['key']; break; }
        }
        return $out;
    }

    private static function tagFilter(string $key, $values): string
    {
        return $values === true ? '["' . $key . '"]' : '["' . $key . '"~"^(' . implode('|', $values) . ')$"]';
    }

    /** Filtros Overpass dos grupos (ou, sem grupo, pesquisa pelo nome do negócio). */
    public static function filters(string $niche, ?array $groups = null): array
    {
        $groups ??= self::groups($niche);
        $out = [];
        foreach (config('prospect.niches') as $n) {
            if (!in_array($n['key'], $groups, true)) continue;
            foreach ($n['tags'] as $k => $v) $out[] = self::tagFilter($k, $v);
        }
        if ($out) return array_values(array_unique($out));
        $terms = array_values(array_filter(preg_split('/[^\p{L}\d]+/u', mb_strtolower($niche)), fn ($t) => mb_strlen($t) >= 4));
        if (!$terms) return [];
        $re = implode('|', array_map(fn ($t) => preg_replace('/[^\p{L}\d]/u', '', $t), array_slice($terms, 0, 3)));
        return ['["name"~"' . $re . '",i][~"^(office|shop|amenity|craft|tourism|healthcare|industrial)$"~"."]'];
    }

    /** Grupos a que as tags de um local pertencem. */
    public static function classify(array $tags): array
    {
        $out = [];
        foreach (config('prospect.niches') as $n) {
            foreach ($n['tags'] as $k => $v) {
                if (!isset($tags[$k])) continue;
                if ($v === true || in_array($tags[$k], $v, true)) { $out[] = $n['key']; break; }
            }
        }
        return $out;
    }

    public static function area(string $location): ?string
    {
        $city = trim(explode(',', $location)[0]);
        $city = preg_replace('/[^\p{L}\d \'\-]/u', '', $city);
        return $city !== '' ? $city : null;
    }

    /** Caixa [sul, oeste, norte, este] da localização (Nominatim, em cache: o pedido é raro e pesado para a fonte). */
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
        $q = '[out:json][timeout:60];(';
        foreach ($filters as $f) $q .= 'nwr' . $box . $f . ';';
        return $q . ');out tags center ' . max(50, $limit) . ';';
    }

    /**
     * @return array<int, array{name:string, website:?string, phone:?string, email:?string, city:?string, sourceUrl:string}>
     * @throws \RuntimeException se não houver dados locais e a fonte em direto não responder
     */
    public static function find(string $niche, string $location, int $limit = 60): array
    {
        $city = self::area($location);
        if (!$city) return [];
        $local = self::fromDataset($niche, $city);
        if ($local) return $local;
        // Já tenho dados desta cidade (ou do país) mas nenhum serve este nicho: responde já, sem esperar pelo Overpass em direto.
        if (self::hasDataset($city)) return [];

        $filters = self::filters($niche);
        if (!$filters) return [];
        $bbox = self::bbox($location);
        if (!$bbox) {
            throw new \RuntimeException('Ainda não tenho dados de empresas para "' . mb_substr($location, 0, 60) . '". Experimente uma cidade principal (por exemplo "Luanda, Angola").');
        }
        $key = 'prospect:osm:' . md5(json_encode([$filters, $bbox, $limit]));
        $elements = Cache::get($key);
        if ($elements === null) {
            $elements = self::request(self::query($filters, $bbox, $limit))['elements'] ?? [];
            if ($elements) Cache::put($key, $elements, now()->addDays(7));
        }
        return self::parse($elements, $city);
    }

    /** Empresas já importadas para a cidade e o nicho (ou, sem grupo conhecido, pelo nome). */
    /** "Angola" (sem cidade) = todas as cidades dos dados. */
    private static function isCountry(string $city): bool { return self::slug($city) === 'angola'; }

    private static function hasDataset(string $city): bool
    {
        try {
            $q = DB::table('osm_places');
            if (!self::isCountry($city)) $q->where('citySlug', self::slug($city));
            return $q->exists();
        } catch (\Throwable $e) { return false; }
    }

    private static function fromDataset(string $niche, string $city): array
    {
        try {
            $slug = self::slug($city);
            $q = DB::table('osm_places');
            if (!self::isCountry($city)) $q->where('citySlug', $slug);
            $groups = self::groups($niche);
            if ($groups) {
                $q->whereIn('groupKey', $groups);
            } else {
                $terms = array_values(array_filter(preg_split('/[^\p{L}\d]+/u', mb_strtolower($niche)), fn ($t) => mb_strlen($t) >= 4));
                if (!$terms) return [];
                $q->where(function ($w) use ($terms) { foreach (array_slice($terms, 0, 3) as $t) $w->orWhere('name', 'like', '%' . addcslashes($t, '%_\\') . '%'); });
            }
            $rows = $q->limit(2000)->get();
        } catch (\Throwable $e) {
            return []; // tabela ainda não existe
        }
        $by = [];
        foreach ($rows as $r) {
            $k = mb_strtolower($r->name);
            $row = ['name' => $r->name, 'website' => $r->website, 'phone' => $r->phone, 'email' => $r->email, 'city' => $r->city ?: ucfirst($city), 'sourceUrl' => 'https://www.openstreetmap.org/' . $r->osmKey];
            $row['_s'] = self::score($row);
            if (!isset($by[$k]) || $by[$k]['_s'] < $row['_s']) $by[$k] = $row;
        }
        return self::sorted($by);
    }

    private static function score(array $r): int
    {
        return (int) (bool) $r['email'] * 3 + (int) (bool) $r['website'] * 2 + (int) (bool) $r['phone'];
    }

    private static function sorted(array $by): array
    {
        uasort($by, fn ($a, $b) => $b['_s'] <=> $a['_s']);
        return array_values(array_map(function ($r) { unset($r['_s']); return $r; }, $by));
    }

    /** Pedido Overpass com vários servidores e retentativa; resposta vazia com "remark" é erro do servidor, não "sem resultados". */
    public static function request(string $query): array
    {
        $rounds = app()->runningUnitTests() ? 1 : 2;
        for ($r = 0; $r < $rounds; $r++) {
            if ($r > 0) sleep(5);
            foreach (config('prospect.overpass') as $host) {
                try {
                    $res = Http::asForm()->withHeaders(['User-Agent' => config('prospect.user_agent')])->timeout(120)->connectTimeout(8)->post($host, ['data' => $query]);
                    if ($res->ok() && is_array($res->json('elements')) && !($res->json('remark') && !$res->json('elements'))) return $res->json();
                } catch (\Throwable $e) {
                    // tenta o servidor seguinte
                }
            }
        }
        throw new \RuntimeException('A fonte de empresas (OpenStreetMap) não respondeu agora. Tente novamente dentro de alguns minutos.');
    }

    /** Campos de contacto de um elemento OSM. */
    public static function contact(array $t): array
    {
        $site = $t['website'] ?? $t['contact:website'] ?? $t['url'] ?? null;
        $phone = $t['phone'] ?? $t['contact:phone'] ?? $t['contact:mobile'] ?? $t['mobile'] ?? null;
        $email = $t['email'] ?? $t['contact:email'] ?? null;
        $email = $email ? strtolower(trim(explode(';', $email)[0])) : null;
        if ($email && !filter_var($email, FILTER_VALIDATE_EMAIL)) $email = null;
        return ['website' => $site ? mb_substr(trim(explode(';', $site)[0]), 0, 255) : null, 'phone' => $phone ? mb_substr(trim(explode(';', $phone)[0]), 0, 60) : null, 'email' => $email];
    }

    /** Fica só com o que tem nome e algum contacto; os mais completos primeiro. */
    public static function parse(array $elements, string $city): array
    {
        $by = [];
        foreach ($elements as $e) {
            $t = $e['tags'] ?? [];
            $name = trim((string) ($t['name'] ?? ''));
            if ($name === '') continue;
            $c = self::contact($t);
            if (!$c['website'] && !$c['phone'] && !$c['email']) continue;
            $key = mb_strtolower($name);
            $row = ['name' => mb_substr($name, 0, 160)] + $c + ['city' => $t['addr:city'] ?? $city, 'sourceUrl' => 'https://www.openstreetmap.org/' . ($e['type'] ?? 'node') . '/' . ($e['id'] ?? '')];
            $row['_s'] = self::score($row);
            if (!isset($by[$key]) || $by[$key]['_s'] < $row['_s']) $by[$key] = $row;
        }
        return self::sorted($by);
    }
}
