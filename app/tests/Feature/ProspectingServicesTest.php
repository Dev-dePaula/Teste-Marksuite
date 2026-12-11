<?php

namespace Tests\Feature;

use App\Services\Prospecting\{OsmFinder, SafeHttp, SiteReader};
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ProspectingServicesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        SafeHttp::reset();
        SafeHttp::$resolver = fn (string $h) => match ($h) {
            'interno.exemplo.ao' => ['10.0.0.5'],
            'loopback.exemplo.ao' => ['127.0.0.1'],
            'misto.exemplo.ao' => ['93.184.216.34', '192.168.1.10'],
            default => ['93.184.216.34'],
        };
    }

    protected function tearDown(): void
    {
        SafeHttp::$resolver = null;
        parent::tearDown();
    }

    public function test_safehttp_bloqueia_destinos_internos_e_esquemas_perigosos(): void
    {
        Http::fake(['*' => Http::response('<html>ok</html>', 200, ['Content-Type' => 'text/html'])]);
        foreach (['http://192.168.0.1/', 'http://127.0.0.1/', 'http://169.254.169.254/latest/meta-data', 'http://[::1]/', 'http://interno.exemplo.ao/', 'http://loopback.exemplo.ao/',
            'http://misto.exemplo.ao/', 'ftp://exemplo.ao/', 'file:///etc/passwd', 'http://localhost/', 'http://exemplo.ao:8080/', 'http://user:pw@exemplo.ao/', 'http://servidor.local/'] as $u) {
            $this->assertNull(SafeHttp::html($u), "devia bloquear $u");
        }
        $this->assertNotNull(SafeHttp::html('https://exemplo.ao/'));
    }

    public function test_safehttp_valida_cada_redirect_e_respeita_robots_e_tipo(): void
    {
        Http::fake([
            'exemplo.ao/robots.txt' => Http::response("User-agent: Googlebot\nUser-agent: *\nDisallow: /privado", 200),
            'exemplo.ao/saida' => Http::response('', 302, ['Location' => 'http://interno.exemplo.ao/admin']),
            'exemplo.ao/privado' => Http::response('<html>segredo</html>', 200, ['Content-Type' => 'text/html']),
            'exemplo.ao/ficheiro' => Http::response('%PDF', 200, ['Content-Type' => 'application/pdf']),
            'exemplo.ao/ok' => Http::response('<html>ok</html>', 200, ['Content-Type' => 'text/html; charset=utf-8']),
            'exemplo.ao/*' => Http::response('', 404),
        ]);
        $this->assertNull(SafeHttp::html('https://exemplo.ao/saida'), 'redirect para rede interna');
        $this->assertNull(SafeHttp::html('https://exemplo.ao/privado'), 'robots.txt');
        $this->assertNull(SafeHttp::html('https://exemplo.ao/ficheiro'), 'não é HTML');
        $this->assertSame('<html>ok</html>', SafeHttp::html('https://exemplo.ao/ok')['body']);
    }

    public function test_safehttp_limita_o_tamanho(): void
    {
        config(['prospect.site.max_bytes' => 1000]);
        Http::fake(['big.exemplo.ao/robots.txt' => Http::response('', 404), 'big.exemplo.ao/*' => Http::response(str_repeat('a', 50000), 200, ['Content-Type' => 'text/html'])]);
        $this->assertLessThanOrEqual(1000 + 8192, strlen(SafeHttp::html('https://big.exemplo.ao/')['body']));
    }

    public function test_leitor_extrai_so_contactos_validos_do_site(): void
    {
        $html = '<html><head><title>Clínica Vida</title><meta name="description" content="Consultas e exames"></head><body><h1>Saúde</h1>'
            . '<a href="mailto:Geral@ClinicaVida.ao">email</a> logo@2x.png <span>info@example.com</span> <span>x@sentry.io</span>'
            . 'Tel: +244 923 456 789 / 222 123 456 / 12345 / 99999999999</body></html>';
        $this->assertSame(['geral@clinicavida.ao'], SiteReader::emails($html));
        $this->assertSame(['+244 923 456 789', '+244 222 123 456'], SiteReader::phones($html));
        $this->assertStringContainsString('Clínica Vida', SiteReader::description($html));
        $this->assertStringContainsString('Consultas e exames', SiteReader::description($html));
    }

    public function test_leitor_segue_a_pagina_de_contacto_do_mesmo_site(): void
    {
        Http::fake([
            'loja.exemplo.ao/robots.txt' => Http::response('', 404),
            'loja.exemplo.ao/contactos' => Http::response('<html>Fale: vendas@loja.exemplo.ao</html>', 200, ['Content-Type' => 'text/html']),
            'loja.exemplo.ao/*' => Http::response('<html><a href="/contactos">Contactos</a> <a href="https://outro.exemplo.ao/contacto">outro</a></html>', 200, ['Content-Type' => 'text/html']),
        ]);
        $r = SiteReader::read('https://loja.exemplo.ao/');
        $this->assertSame(['vendas@loja.exemplo.ao'], $r['emails']);
    }

    public function test_osm_filtros_por_nicho_e_resultados(): void
    {
        $this->assertContains('["amenity"~"^(pharmacy)$"]', OsmFinder::filters('Farmácias'));
        $this->assertNotEmpty(OsmFinder::filters('Clínica dentária'));
        $this->assertStringContainsString('name', OsmFinder::filters('cerâmicas artesanais')[0]); // sem categoria: procura pelo nome
        $this->assertSame([], OsmFinder::filters('ab'));
        $this->assertSame('Luanda', OsmFinder::area('Luanda, Angola'));
        $this->assertDoesNotMatchRegularExpression('/["; ]{2}|[";]/', OsmFinder::area('Luanda"; out;'), 'sem aspas nem ; na consulta');
        $q = OsmFinder::query(['["office"="lawyer"]'], [-9.1, 12.9, -8.7, 13.5], 10);
        $this->assertStringContainsString('nwr(-9.1,12.9,-8.7,13.5)["office"="lawyer"]', $q);

        $rows = OsmFinder::parse([
            ['type' => 'node', 'id' => 1, 'tags' => ['name' => 'A', 'phone' => '+244 923 000 111']],
            ['type' => 'way', 'id' => 2, 'tags' => ['name' => 'B', 'website' => 'https://b.ao', 'email' => 'b@b.ao']],
            ['type' => 'node', 'id' => 3, 'tags' => ['name' => 'Sem contacto']],
            ['type' => 'node', 'id' => 4, 'tags' => ['website' => 'https://sem-nome.ao']],
            ['type' => 'node', 'id' => 5, 'tags' => ['name' => 'C', 'email' => 'invalido']],
        ], 'Luanda');
        $this->assertSame(['B', 'A'], array_column($rows, 'name'), 'mais completos primeiro, sem nome/contacto fora');
        $this->assertSame('https://www.openstreetmap.org/way/2', $rows[0]['sourceUrl']);
    }
}
