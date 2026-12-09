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

    public function test_compra_de_modulo_por_iban_do_checkout_a_activacao(): void
    {
        config(['marksuite.default_modules' => []]);
        Storage::fake('local');
        $this->artisan('superadmin:create', ['email' => 'dono@marksuite.test', '--password' => 'SenhaForte2026x'])->assertSuccessful();
        $reg = $this->postJson('/api/auth/register', ['companyName' => 'Cliente', 'name' => 'Ana', 'email' => 'ana@c.test', 'password' => 'Segura12345x'])->assertCreated();
        $h = ['Authorization' => 'Bearer ' . $reg->json('token')];
        $body = ['modules' => ['fat'], 'billName' => 'Cliente Lda', 'billNif' => '5417000000', 'billEmail' => 'ana@c.test'];

        // sem IBAN configurado e sem preço: não dá para comprar
        $this->postJson('/api/store/orders', $body, $h)->assertStatus(422);

        // super admin define preço (Kz) e IBAN
        $this->post('/superadmin/login', ['email' => 'dono@marksuite.test', 'password' => 'SenhaForte2026x']);
        $this->post('/superadmin/precos', ['price' => ['fat' => '25000', 'crm' => ''], 'iban' => 'AO06 1234'])->assertSessionHasErrors('iban');
        $this->post('/superadmin/precos', ['price' => ['fat' => '25000', 'crm' => ''], 'bank' => 'BAI', 'holder' => 'MarkSuite Lda', 'iban' => 'AO06 0040 0000 1234 5678 9012 3'])->assertSessionHasNoErrors();
        $this->get('/superadmin/precos')->assertOk()->assertSee('25000');

        $this->app['auth']->forgetGuards();
        $cat = $this->getJson('/api/store', $h)->assertOk();
        $this->assertSame('AO06004000001234567890123', $cat->json('payment.iban'));
        $this->assertSame(25000, (int) collect($cat->json('modules'))->firstWhere('key', 'fat')['price']);

        // módulo sem preço não compra; preço enviado pelo cliente é ignorado
        $this->postJson('/api/store/orders', ['modules' => ['crm']] + $body, $h)->assertStatus(422);
        $o = $this->postJson('/api/store/orders', $body + ['total' => 1, 'price' => 1], $h)->assertCreated();
        $this->assertSame(25000, (int) $o->json('total'));
        $this->assertSame('MS-00001', $o->json('reference'));
        $this->postJson('/api/store/orders', $body, $h)->assertStatus(422); // já em curso

        // comprovativo: só pdf/imagem
        $this->post('/api/store/orders/' . $o->json('id') . '/proof', ['file' => UploadedFile::fake()->create('x.exe', 10)], $h + ['Accept' => 'application/json'])->assertStatus(400);
        $this->post('/api/store/orders/' . $o->json('id') . '/proof', ['file' => UploadedFile::fake()->create('comp.pdf', 100, 'application/pdf')], $h + ['Accept' => 'application/json'])->assertOk()->assertJson(['status' => 'COMPROVATIVO']);
        $this->assertNotContains('fat', Tenant::first()->modules);

        // super admin vê o comprovativo e confirma -> módulo activo
        $oid = $o->json('id');
        $this->get('/superadmin/encomendas')->assertOk()->assertSee('MS-00001');
        $this->get("/superadmin/encomendas/$oid")->assertOk()->assertSee('Ver comprovativo');
        $this->get("/superadmin/encomendas/$oid/comprovativo")->assertOk();
        $this->post("/superadmin/encomendas/$oid", ['action' => 'confirm'])->assertRedirect();
        $this->assertContains('fat', Tenant::first()->modules);
        $this->assertSame('PAGO', DB::table('module_orders')->value('status'));

        // o comprovativo nunca é público
        $this->app['auth']->forgetGuards();
        $this->get("/superadmin/encomendas/$oid/comprovativo")->assertOk(); // sessão do super admin
    }

    private function gemini(string $key): void
    {
        putenv("GEMINI_API_KEY=$key"); $_ENV['GEMINI_API_KEY'] = $_SERVER['GEMINI_API_KEY'] = $key;
    }

    public function test_prospeccao_so_se_vende_com_a_pesquisa_configurada(): void
    {
        $before = (string) env('GEMINI_API_KEY');
        try {
            $this->gemini('');
            config(['marksuite.default_modules' => []]);
            DB::table('platform_settings')->insert(['key' => 'iban', 'value' => 'AO06004000001234567890123']);
            DB::table('module_prices')->insert(['module' => 'prosp', 'price' => 100]);
            $h = ['Authorization' => 'Bearer ' . $this->postJson('/api/auth/register', ['companyName' => 'Empresa A', 'name' => 'Ana', 'email' => 'a@a.test', 'password' => 'Segura12345x'])->json('token')];
            $store = ['modules' => ['prosp'], 'billName' => 'Empresa A', 'billNif' => '12345', 'billEmail' => 'a@a.test'];
            $public = ['modules' => ['prosp'], 'companyName' => 'Nova Lda', 'nif' => '5417000000', 'name' => 'Rui', 'email' => 'rui@x.test', 'terms' => '1'];

            $m = collect($this->getJson('/api/store', $h)->assertOk()->json('modules'))->firstWhere('key', 'prosp');
            $this->assertTrue($m['soon']);
            $this->assertNull($m['price']);
            $this->postJson('/api/store/orders', $store, $h)->assertStatus(422);
            // renovação também não se cobra
            Tenant::first()->update(['modules' => ['prosp'], 'modulesExpiry' => ['prosp' => now()->addDays(5)->toDateTimeString()]]);
            $this->app['auth']->forgetGuards();
            $this->postJson('/api/store/orders', $store, $h)->assertStatus(422);
            $this->postJson('/api/public/checkout', $public)->assertStatus(422);
            $this->assertSame(0, DB::table('module_orders')->count());

            $this->gemini('teste');
            $this->postJson('/api/public/checkout', $public)->assertCreated();
        } finally {
            $this->gemini($before);
        }
    }

    public function test_outra_empresa_nao_ve_encomendas_e_comprovativo_exige_superadmin(): void
    {
        config(['marksuite.default_modules' => []]);
        DB::table('platform_settings')->insert(['key' => 'iban', 'value' => 'AO06004000001234567890123']);
        DB::table('module_prices')->insert(['module' => 'fat', 'price' => 100]);
        $a = $this->postJson('/api/auth/register', ['companyName' => 'Empresa A', 'name' => 'Ana', 'email' => 'a@a.test', 'password' => 'Segura12345x'])->json('token');
        $b = $this->postJson('/api/auth/register', ['companyName' => 'Empresa B', 'name' => 'Bia', 'email' => 'b@b.test', 'password' => 'Segura12345x'])->json('token');
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/store/orders', ['modules' => ['fat'], 'billName' => 'Empresa A', 'billNif' => '12345', 'billEmail' => 'a@a.test'], ['Authorization' => "Bearer $a"])->assertCreated();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/store/orders', ['Authorization' => "Bearer $b"])->assertOk()->assertExactJson([]);
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/store/orders/1/cancel', [], ['Authorization' => "Bearer $b"])->assertStatus(404);
        $this->get('/superadmin/encomendas/1/comprovativo')->assertRedirect('/superadmin/login');
    }
}
