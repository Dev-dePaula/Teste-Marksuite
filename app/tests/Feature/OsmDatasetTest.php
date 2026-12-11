<?php

namespace Tests\Feature;

use App\Services\Prospecting\OsmFinder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http};
use Tests\TestCase;

class OsmDatasetTest extends TestCase
{
    use RefreshDatabase;

    private function place(string $key, string $city, string $group, string $name, array $c = []): void
    {
        DB::table('osm_places')->insert(['osmKey' => $key, 'citySlug' => $city, 'groupKey' => $group, 'name' => $name, 'website' => $c['website'] ?? null,
            'phone' => $c['phone'] ?? null, 'email' => $c['email'] ?? null, 'city' => 'Luanda', 'importedAt' => now()]);
    }

    public function test_pesquisa_usa_os_dados_locais_sem_ir_a_rede(): void
    {
        Http::fake(['*' => Http::response('rede não devia ser usada', 500)]);
        $this->place('node/1', 'luanda', 'saude', 'Clínica Vida', ['phone' => '+244 923 456 789']);
        $this->place('node/2', 'luanda', 'saude', 'Centro Médico Sol', ['email' => 'geral@sol.ao', 'website' => 'https://sol.ao', 'phone' => '+244 222 000 111']);
        $this->place('node/3', 'luanda', 'restauracao', 'Cantinho', ['phone' => '+244 923 000 000']);
        $this->place('node/4', 'benguela', 'saude', 'Clínica do Sul', ['phone' => '+244 923 111 111']);

        $r = OsmFinder::find('clínicas', 'Luanda, Angola');
        $this->assertSame(['Centro Médico Sol', 'Clínica Vida'], array_column($r, 'name'), 'só saúde de Luanda, mais completos primeiro');
        $this->assertSame('https://www.openstreetmap.org/node/2', $r[0]['sourceUrl']);
        $this->assertSame(['Clínica do Sul'], array_column(OsmFinder::find('saúde', 'Benguela, Angola'), 'name'));
        Http::assertNothingSent();
    }

    public function test_nicho_sem_grupo_procura_pelo_nome_nos_dados_locais(): void
    {
        Http::fake(['*' => Http::response('', 500)]);
        $this->place('way/9', 'luanda', 'construcao', 'Cerâmica Kwanza Lda', ['phone' => '+244 923 456 789']);
        $this->assertSame(['Cerâmica Kwanza Lda'], array_column(OsmFinder::find('cerâmica', 'Luanda, Angola'), 'name'));
    }

    public function test_classifica_pelos_mesmos_grupos_que_gera_os_filtros(): void
    {
        $this->assertSame(['saude'], OsmFinder::classify(['amenity' => 'clinic']));
        $this->assertSame(['saude'], OsmFinder::classify(['healthcare' => 'physiotherapist']));
        $this->assertSame(['farmacia'], OsmFinder::classify(['amenity' => 'pharmacy']));
        $this->assertSame([], OsmFinder::classify(['amenity' => 'bench']));
        $this->assertContains('["healthcare"]', OsmFinder::filters('clínica'));
    }

    public function test_importacao_substitui_so_as_cidades_do_ficheiro_e_e_repetivel(): void
    {
        $this->place('node/1', 'luanda', 'saude', 'Antigo', ['phone' => '1']);
        $this->place('node/7', 'benguela', 'saude', 'Fica', ['phone' => '2']);
        $f = tempnam(sys_get_temp_dir(), 'osm');
        file_put_contents($f, json_encode(['rows' => [['osmKey' => 'node/5', 'citySlug' => 'luanda', 'groupKey' => 'saude', 'name' => 'Novo', 'website' => null, 'phone' => '+244 923 456 789', 'email' => null, 'city' => 'Luanda']]]));
        $this->artisan('prospect:osm-import', ['file' => $f])->assertExitCode(0);
        $this->artisan('prospect:osm-import', ['file' => $f])->assertExitCode(0);
        $this->assertSame(['Fica', 'Novo'], DB::table('osm_places')->orderBy('name')->pluck('name')->all());
        $this->artisan('prospect:osm-import', ['file' => '/não/existe.json'])->assertExitCode(1);
        unlink($f);
    }

    public function test_importacao_aceita_o_mesmo_local_vindo_de_duas_cidades_vizinhas(): void
    {
        $row = ['osmKey' => 'node/9', 'groupKey' => 'saude', 'name' => 'Clinica X', 'website' => null, 'phone' => '+244 923 456 789', 'email' => null, 'city' => 'Luanda'];
        $f = tempnam(sys_get_temp_dir(), 'osm');
        file_put_contents($f, json_encode(['rows' => [$row + ['citySlug' => 'luanda'], $row + ['citySlug' => 'caxito']]]));
        $this->artisan('prospect:osm-import', ['file' => $f])->assertExitCode(0);
        $this->assertSame(1, DB::table('osm_places')->where('osmKey', 'node/9')->count());
        unlink($f);
    }

    public function test_sem_dados_locais_usa_a_fonte_em_direto(): void
    {
        config(['prospect.overpass' => ['https://overpass-api.de/api/interpreter']]);
        Http::fake([
            'nominatim.openstreetmap.org/*' => Http::response([['boundingbox' => ['-9.2', '-8.6', '12.9', '13.6']]]),
            'overpass-api.de/*' => Http::response(['elements' => [['type' => 'node', 'id' => 3, 'tags' => ['name' => 'Farmácia Central', 'amenity' => 'pharmacy', 'phone' => '+244 923 456 789']]]]),
        ]);
        $this->assertSame(['Farmácia Central'], array_column(OsmFinder::find('farmácias', 'Luanda, Angola'), 'name'));
    }

    public function test_local_so_com_o_pais_pesquisa_todas_as_cidades_e_sem_resultado_nao_vai_a_rede(): void
    {
        Http::fake(['*' => Http::response('rede não devia ser usada', 500)]);
        $this->place('node/1', 'luanda', 'saude', 'Clínica Vida', ['phone' => '+244 923 456 789']);
        $this->place('node/4', 'benguela', 'saude', 'Clínica do Sul', ['phone' => '+244 923 111 111']);
        $this->assertCount(2, OsmFinder::find('clínicas', 'Angola'));
        $this->assertSame([], OsmFinder::find('advogados', 'Luanda, Angola'), 'há dados da cidade mas nenhum do nicho: responde logo');
        Http::assertNothingSent();
    }
}
