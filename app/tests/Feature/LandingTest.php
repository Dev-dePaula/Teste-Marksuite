<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LandingTest extends TestCase
{
    use RefreshDatabase;

    private function sa(): void
    {
        $this->artisan('superadmin:create', ['email' => 'dono@marksuite.test', '--password' => 'SenhaForte2026x'])->assertSuccessful();
        $this->post('/superadmin/login', ['email' => 'dono@marksuite.test', 'password' => 'SenhaForte2026x']);
    }

    public function test_home_em_slash_home_mostra_pacotes_sem_preco_por_modulo(): void
    {
        DB::table('module_prices')->insert(['module' => 'fat', 'price' => 25000]);
        $r = $this->get('/home')->assertOk()->assertSee('Faturação')->assertSee('Escolha a cobertura certa para o momento da empresa.')
            ->assertSee('79.950 Kz')->assertSee('159.900 Kz')->assertSee('239.850 Kz')->assertDontSee('25.000')->assertDontSee('Kz/mês');
        $this->assertSame(3, substr_count($r->getContent(), 'data-pack="'));
        $this->assertSame(0, substr_count($r->getContent(), 'addcart"')); // nenhum módulo vai sozinho ao carrinho
        $r->assertSee('/home/proj', false)->assertSee('id="cart"', false);
        $this->assertStringNotContainsString('<script>', $r->getContent()); // CSP: sem scripts inline
        $this->get('/home/crm')->assertOk()->assertSee('Ver pacotes');
    }

    public function test_home_nao_promete_validade_fiscal_nem_ia_por_configurar(): void
    {
        if (\App\Services\Ai::configured()) $this->markTestSkipped('Há chave de IA neste ambiente.');
        DB::table('module_prices')->insert(['module' => 'prosp', 'price' => 10000]);
        $this->get('/home')->assertOk()->assertDontSee('Em breve')
            ->assertDontSee('Fatura-recibo')->assertDontSee('Conformidade AGT')->assertDontSee('data-key="prosp"', false);
        $this->get('/home/prosp')->assertOk()->assertSee('Avisem-me quando abrir')->assertDontSee('/home/checkout?add=prosp', false);
        $this->get('/home/crm')->assertOk()->assertDontSee('Propostas com IA');
        $this->get('/contacto?modulo=prosp')->assertOk()->assertSee('Quero saber o preço do módulo');
    }

    public function test_pagina_do_modulo_tem_funcionalidades_e_leva_aos_pacotes(): void
    {
        DB::table('module_prices')->insert(['module' => 'fat', 'price' => 25000]);
        $this->get('/home/fat')->assertOk()->assertSee('10 tipos de documento')->assertSee('Incluído nos pacotes')->assertSee('Ver pacotes')
            ->assertDontSee('25.000')->assertDontSee('/home/checkout?add=fat', false)->assertDontSee('class="addcart', false);
        $this->get('/home/inexistente')->assertNotFound();
        $this->get('/sitemap.xml')->assertOk()->assertSee('/home/cont', false);
    }

    public function test_o_erp_e_as_rotas_antigas_continuam_a_funcionar(): void
    {
        $this->get('/api/status')->assertOk();
        $this->get('/superadmin/login')->assertOk();
        $this->get('/superadmin/home')->assertRedirect('/superadmin/login');
    }

    public function test_super_admin_edita_a_home_textos_visibilidade_precos_faq_e_imagens(): void
    {
        Storage::fake('local');
        $this->sa();
        $this->get('/superadmin/home')->assertOk()->assertSee('Editar home');

        // textos
        $this->post('/superadmin/home/textos', ['hero_title' => 'Novo título', 'hero_grad' => '', 'hero_sub' => '', 'closing_title' => '', 'closing_sub' => ''])->assertSessionHasNoErrors();
        $this->get('/home')->assertSee('Novo título')->assertSee('o mesmo sistema.'); // vazio = original

        // preço + ocultar o módulo CRM (exclusão)
        $show = array_fill_keys(['prosp', 'proj', 'fin', 'cont', 'pes', 'ops', 'decisoes', 'memoria', 'estr', 'bi', 'analise', 'ia'], '1');
        $this->post('/superadmin/home/modulos', ['price' => ['cont' => '30000', 'crm' => ''], 'show' => $show])->assertSessionHasNoErrors();
        $this->get('/home')->assertDontSee('30.000'); // preço por módulo já não aparece no site
        $this->get('/home/crm')->assertNotFound();
        $this->assertSame(11, substr_count($this->get('/home')->getContent(), 'class="theatre-tab')); // 12 módulos visíveis menos o crm oculto, menos a Prospecção IA sem chave de IA
        $this->post('/superadmin/home/modulos', ['show' => $show + ['crm' => '1']]);
        $this->get('/home/crm')->assertOk();

        $first = \App\Support\SiteModules::DATA['proj'][4][0][0];
        // editar funcionalidades (apagar linha = excluir) e repor
        $this->post('/superadmin/home/modulo/proj', ['tag' => 'Frase nova', 'items' => "Primeira | Descrição A\nSegunda | Descrição B"])->assertSessionHasNoErrors();
        $this->get('/home/proj')->assertSee('Frase nova')->assertSee('Descrição B')->assertDontSee($first);
        $this->post('/superadmin/home/modulo/proj/repor')->assertRedirect();
        $this->get('/home/proj')->assertSee($first);

        // FAQ editável
        $this->post('/superadmin/home/faq', ['faq' => "Pergunta nova?\nResposta nova.\n\nOutra?\nOutra resposta."])->assertSessionHasNoErrors();
        $this->get('/home')->assertSee('Pergunta nova?')->assertDontSee('Posso comprar só um módulo?');

        // imagens: só imagens, aparecem no cartão e na página; apagar remove
        $this->post('/superadmin/home/imagem/proj', ['image' => UploadedFile::fake()->create('x.php', 10, 'text/plain')])->assertSessionHasErrors('image');
        $this->post('/superadmin/home/imagem/proj', ['image' => UploadedFile::fake()->image('cap.png', 800, 500), 'caption' => 'Ecrã de facturas'])->assertSessionHasNoErrors();
        $id = DB::table('site_images')->value('id');
        $this->get('/home')->assertSee("/home-img/$id", false);
        $this->get('/home/proj')->assertSee('Ecrã de facturas');
        $img = $this->get("/home-img/$id")->assertOk();
        $this->assertSame('image/png', $img->headers->get('Content-Type'));
        $this->post("/superadmin/home/imagem/$id/apagar")->assertRedirect();
        $this->assertSame(0, DB::table('site_images')->count());
        $this->get("/home-img/$id")->assertNotFound();

        // imagem do topo substitui as maquetas
        $this->post('/superadmin/home/imagem/topo', ['image' => UploadedFile::fake()->image('hero.jpg', 1200, 800)])->assertSessionHasNoErrors();
        // a home redesenhada já não mostra imagens do topo (substituíam as maquetas): o envio é aceite mas não há onde as mostrar
    }
}
