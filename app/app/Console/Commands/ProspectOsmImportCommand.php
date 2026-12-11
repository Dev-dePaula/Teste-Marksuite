<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Importa para a tabela osm_places o ficheiro gerado por prospect:osm-fetch. Substitui os dados das cidades que o ficheiro traz. */
class ProspectOsmImportCommand extends Command
{
    protected $signature = 'prospect:osm-import {file : Ficheiro JSON de prospect:osm-fetch}';
    protected $description = 'Importa negócios do OpenStreetMap para a tabela local osm_places';

    public function handle(): int
    {
        $file = $this->argument('file');
        $data = is_file($file) ? json_decode(file_get_contents($file), true) : null;
        if (!is_array($data) || !is_array($data['rows'] ?? null)) { $this->error('Ficheiro inválido.'); return self::FAILURE; }
        $now = now();
        $rows = array_map(fn ($r) => [
            'osmKey' => mb_substr((string) $r['osmKey'], 0, 40), 'citySlug' => mb_substr((string) $r['citySlug'], 0, 60), 'groupKey' => mb_substr((string) $r['groupKey'], 0, 30),
            'name' => mb_substr((string) $r['name'], 0, 160), 'website' => $r['website'] ?? null, 'phone' => $r['phone'] ?? null, 'email' => $r['email'] ?? null,
            'city' => $r['city'] ?? null, 'importedAt' => $now,
        ], $data['rows']);
        // o mesmo local pode aparecer em duas cidades vizinhas: fica uma só vez (chave única osmKey+groupKey)
        $dedup = [];
        foreach ($rows as $r) $dedup[$r['osmKey'] . '|' . $r['groupKey']] ??= $r;
        $rows = array_values($dedup);
        $slugs = array_values(array_unique(array_column($rows, 'citySlug')));
        DB::transaction(function () use ($rows, $slugs) {
            DB::table('osm_places')->whereIn('citySlug', $slugs)->delete();
            foreach (array_chunk($rows, 500) as $chunk) DB::table('osm_places')->insert($chunk);
        });
        $this->info('Importadas ' . count($rows) . ' linhas de ' . count($slugs) . ' cidade(s).');
        return self::SUCCESS;
    }
}
