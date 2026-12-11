<?php

namespace App\Console\Commands;

use App\Services\Prospecting\OsmFinder;
use Illuminate\Console\Command;

/**
 * Traz do OpenStreetMap os negócios das cidades de Angola para um ficheiro JSON (corre num computador que alcance os servidores
 * Overpass, não no alojamento partilhado). O ficheiro vai depois para o servidor e importa-se com prospect:osm-import.
 */
class ProspectOsmFetchCommand extends Command
{
    protected $signature = 'prospect:osm-fetch {--city=* : Cidade(s); por defeito as de config/prospect.php} {--out= : Ficheiro de saída}';
    protected $description = 'Traz negócios de Angola do OpenStreetMap para um ficheiro JSON';

    public function handle(): int
    {
        $cities = $this->option('city') ?: config('prospect.cities');
        $groups = array_column(config('prospect.niches'), 'key');
        $filters = OsmFinder::filters('', $groups);
        $rows = [];
        $summary = [];
        foreach ($cities as $i => $city) {
            if ($i > 0) sleep(6); // fontes públicas: um pedido de cada vez, com pausa
            $bbox = OsmFinder::bbox($city . ', Angola');
            if (!$bbox) { $this->warn("$city: localização não encontrada"); continue; }
            sleep(2);
            try {
                $els = OsmFinder::request(OsmFinder::query($filters, $bbox, 8000))['elements'] ?? [];
            } catch (\Throwable $e) {
                $this->warn("$city: fonte indisponível ({$e->getMessage()})");
                continue;
            }
            $n = 0;
            foreach ($els as $e) {
                $t = $e['tags'] ?? [];
                $name = trim((string) ($t['name'] ?? ''));
                $c = OsmFinder::contact($t);
                if ($name === '' || (!$c['website'] && !$c['phone'] && !$c['email'])) continue;
                foreach (OsmFinder::classify($t) as $g) {
                    $rows[] = ['osmKey' => ($e['type'] ?? 'node') . '/' . ($e['id'] ?? ''), 'citySlug' => OsmFinder::slug($city), 'groupKey' => $g, 'name' => mb_substr($name, 0, 160),
                        'city' => mb_substr($t['addr:city'] ?? $city, 0, 120)] + $c;
                    $n++;
                }
            }
            $summary[$city] = $n;
            $this->info("$city: " . count($els) . " elementos, $n locais com contacto");
        }
        if (!$rows) { $this->error('Nada foi trazido: nenhum servidor respondeu.'); return self::FAILURE; }
        $out = $this->option('out') ?: storage_path('app/osm-angola.json');
        file_put_contents($out, json_encode(['fetchedAt' => now()->toIso8601String(), 'cities' => $summary, 'rows' => $rows], JSON_UNESCAPED_UNICODE));
        $this->info('Gravado: ' . $out . ' (' . count($rows) . ' linhas)');
        return self::SUCCESS;
    }
}
