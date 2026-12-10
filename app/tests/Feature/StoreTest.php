<?php

namespace Tests\Feature;

use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StoreTest extends TestCase
{
    use RefreshDatabase;

    public function test_compra_de_pacote_por_iban_do_checkout_a_activacao(): void
    {
        config(['marksuite.default_modules' => []]);
        Storage::fake('local');
        $this->artisan('superadmin:create', ['email' => 'dono@marksuite.test', '--password' => 'SenhaForte2026x'])->assertSuccessful();
        $reg = $this->postJson('/api/auth/register', ['companyName' => 'Cliente', 'name' => 'Ana', 'email' => 'ana@c.test', 'password' => 'Segura12345x'])->assertCreated();
        $h = ['Authorization' => 'Bearer ' . $reg->json('token')];
        $body = ['pack' => 'start', 'billName' => 'Cliente Lda', 'billNif' => '5417000000', 'billEmail' => 'ana@c.test'];

        // sem IBAN configurado não dá para comprar
        $this->postJson('/api/store/orders', $body, $h)->assertStatus(422);

        // super admin define o IBAN (os preços por módulo já não contam para a venda)
        $this->post('/superadmin/login', ['email' => 'dono@marksuite.test', 'password' => 'SenhaForte2026x']);
        $this->post('/superadmin/precos', ['price' => ['fat' => '25000', 'crm' => ''], 'iban' => 'AO06 1234'])->assertSessionHasErrors('iban');
        $this->post('/superadmin/precos', ['price' => ['fat' => '25000', 'crm' => ''], 'bank' => 'BAI', 'holder' => 'MarkSuite Lda', 'iban' => 'AO06 0040 0000 1234 5678 9012 3'])->assertSessionHasNoErrors();

        $this->app['auth']->forgetGuards();
        $cat = $this->getJson('/api/store', $h)->assertOk();
        $this->assertSame('AO06004000001234567890123', $cat->json('payment.iban'));
        $this->assertSame(['start', 'business', 'enterprise'], array_column($cat->json('packs'), 'key'));
        $start = collect($cat->json('packs'))->firstWhere('key', 'start');
        $this->assertSame(79950, (int) $start['price']);
        $this->assertSame(['crm', 'fat', 'fin', 'proj', 'pes'], array_column($start['modules'], 'key'));
        $this->assertArrayNotHasKey('price', $cat->json('modules.0')); // nenhum preço por módulo

        // pacote inexistente recusado; preço enviado pelo cliente é ignorado
        $this->postJson('/api/store/orders', ['pack' => 'xyz'] + $body, $h)->assertStatus(400); // validação
        $this->postJson('/api/store/orders', ['modules' => ['fat']] + array_diff_key($body, ['pack' => 1]), $h)->assertStatus(400);
        $o = $this->postJson('/api/store/orders', $body + ['total' => 1, 'price' => 1], $h)->assertCreated();
        $this->assertSame(79950, (int) $o->json('total'));
        $this->assertSame('MS-00001', $o->json('reference'));
        $this->assertCount(5, $o->json('items'));
        foreach ($o->json('items') as $i) { $this->assertNull($i['price']); $this->assertSame('Start', $i['packName']); }
        $this->postJson('/api/store/orders', $body, $h)->assertStatus(422); // já em curso
        $this->postJson('/api/store/orders', ['pack' => 'business'] + $body, $h)->assertStatus(422); // partilha módulos com a encomenda em curso

        // comprovativo: só pdf/imagem
        $this->post('/api/store/orders/' . $o->json('id') . '/proof', ['file' => UploadedFile::fake()->create('x.exe', 10)], $h + ['Accept' => 'application/json'])->assertStatus(400);
        $this->post('/api/store/orders/' . $o->json('id') . '/proof', ['file' => UploadedFile::fake()->create('comp.pdf', 100, 'application/pdf')], $h + ['Accept' => 'application/json'])->assertOk()->assertJson(['status' => 'COMPROVATIVO']);
        $this->assertNotContains('fat', Tenant::first()->modules);

        // super admin vê o comprovativo e confirma -> todos os módulos do pacote activos
        $oid = $o->json('id');
        $this->get('/superadmin/encomendas')->assertOk()->assertSee('MS-00001')->assertSee('Pacote Start');
        $this->get("/superadmin/encomendas/$oid")->assertOk()->assertSee('Ver comprovativo')->assertSee('Pacote Start')->assertDontSee('25.000');
        $this->get("/superadmin/encomendas/$oid/comprovativo")->assertOk();
        $this->post("/superadmin/encomendas/$oid", ['action' => 'confirm'])->assertRedirect();
        $this->assertEqualsCanonicalizing(['crm', 'fat', 'fin', 'proj', 'pes'], Tenant::first()->modules);
        $this->assertSame('PAGO', DB::table('module_orders')->value('status'));

        // pacote activo (longe do fim) não se volta a comprar
        $this->app['auth']->forgetGuards();
        $this->assertTrue(collect($this->getJson('/api/store', $h)->json('packs'))->firstWhere('key', 'start')['covered']);
        $this->postJson('/api/store/orders', $body, $h)->assertStatus(422);
        $this->get("/superadmin/encomendas/$oid/comprovativo")->assertOk(); // sessão do super admin
    }

    private function gemini(string $key): void
    {
        putenv("GEMINI_API_KEY=$key"); $_ENV['GEMINI_API_KEY'] = $_SERVER['GEMINI_API_KEY'] = $key;
    }

    public function test_prospeccao_so_entra_no_pacote_com_a_pesquisa_configurada(): void
    {
        $before = (string) env('GEMINI_API_KEY');
        try {
            $this->gemini('');
            config(['marksuite.default_modules' => []]);
            DB::table('platform_settings')->insert(['key' => 'iban', 'value' => 'AO06004000001234567890123']);
            $h = ['Authorization' => 'Bearer ' . $this->postJson('/api/auth/register', ['companyName' => 'Empresa A', 'name' => 'Ana', 'email' => 'a@a.test', 'password' => 'Segura12345x'])->json('token')];
            $store = ['pack' => 'enterprise', 'billName' => 'Empresa A', 'billNif' => '12345', 'billEmail' => 'a@a.test'];
            $public = ['pack' => 'enterprise', 'companyName' => 'Nova Lda', 'nif' => '5417000000', 'name' => 'Rui', 'email' => 'rui@x.test', 'terms' => '1'];

            $ent = collect($this->getJson('/api/store', $h)->assertOk()->json('packs'))->firstWhere('key', 'enterprise');
            $this->assertNotContains('prosp', array_column($ent['modules'], 'key'));
            $o = $this->postJson('/api/store/orders', $store, $h)->assertCreated();
            $this->assertNotContains('prosp', array_column($o->json('items'), 'module'));
            $this->assertSame(239850, (int) $o->json('total'));

            $this->gemini('teste');
            $p = $this->postJson('/api/public/checkout', $public)->assertCreated();
            $this->assertContains('prosp', array_column(json_decode(DB::table('module_orders')->orderByDesc('id')->value('items'), true), 'module'));
        } finally {
            $this->gemini($before);
        }
    }

    public function test_outra_empresa_nao_ve_encomendas_e_comprovativo_exige_superadmin(): void
    {
        config(['marksuite.default_modules' => []]);
        DB::table('platform_settings')->insert(['key' => 'iban', 'value' => 'AO06004000001234567890123']);
        $a = $this->postJson('/api/auth/register', ['companyName' => 'Empresa A', 'name' => 'Ana', 'email' => 'a@a.test', 'password' => 'Segura12345x'])->json('token');
        $b = $this->postJson('/api/auth/register', ['companyName' => 'Empresa B', 'name' => 'Bia', 'email' => 'b@b.test', 'password' => 'Segura12345x'])->json('token');
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/store/orders', ['pack' => 'start', 'billName' => 'Empresa A', 'billNif' => '12345', 'billEmail' => 'a@a.test'], ['Authorization' => "Bearer $a"])->assertCreated();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/store/orders', ['Authorization' => "Bearer $b"])->assertOk()->assertExactJson([]);
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/store/orders/1/cancel', [], ['Authorization' => "Bearer $b"])->assertStatus(404);
        $this->get('/superadmin/encomendas/1/comprovativo')->assertRedirect('/superadmin/login');
    }

    public function test_modulos_escondidos_somem_do_menu_dos_pacotes_e_do_site(): void
    {
        config(['marksuite.default_modules' => 'all', 'marksuite.hidden_modules' => ['fat', 'uni']]);
        DB::table('platform_settings')->insert(['key' => 'iban', 'value' => 'AO06004000001234567890123']);
        $reg = $this->postJson('/api/auth/register', ['companyName' => 'Empresa A', 'name' => 'Ana', 'email' => 'a@a.test', 'password' => 'Segura12345x'])->assertCreated();
        $h = ['Authorization' => 'Bearer ' . $reg->json('token')];
        $mods = $this->getJson('/api/auth/me', $h)->json('user.tenant.modules') ?? $reg->json('user.tenant.modules');
        $this->assertNotContains('fat', $mods);
        $this->assertNotContains('uni', $mods);
        $this->assertContains('crm', $mods);
        $this->assertContains('fat', Tenant::first()->modules); // o que está gravado não se perde

        $cat = $this->getJson('/api/store', $h)->assertOk();
        $this->assertNotContains('fat', array_column($cat->json('modules'), 'key'));
        $this->assertSame(['crm', 'fin', 'proj', 'pes'], array_column(collect($cat->json('packs'))->firstWhere('key', 'start')['modules'], 'key'));
        $this->postJson('/api/documents', [], $h)->assertStatus(403)->assertJson(['code' => 'MODULE_LOCKED']);
        $this->postJson('/api/courses', [], $h)->assertStatus(403)->assertJson(['code' => 'MODULE_LOCKED']);

        $home = $this->get('/home')->assertOk()->getContent();
        $this->assertStringNotContainsString('/home/fat', $home);
        $this->assertStringNotContainsString('/home/uni', $home);
        $this->get('/home/fat')->assertNotFound();
        $this->get('/home/uni')->assertNotFound();
    }
}
