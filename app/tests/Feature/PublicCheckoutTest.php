<?php

namespace Tests\Feature;

use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PublicCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private array $body = ['pack' => 'start', 'companyName' => 'Cliente Novo Lda', 'nif' => '5417000000', 'name' => 'Ana Silva', 'email' => 'ana@novo.test', 'phone' => '923000000', 'address' => 'Luanda', 'terms' => '1'];

    private function setup_store(): void
    {
        config(['marksuite.default_modules' => []]);
        DB::table('platform_settings')->insert([['key' => 'iban', 'value' => 'AO06004000001234567890123'], ['key' => 'bank', 'value' => 'BAI'], ['key' => 'holder', 'value' => 'MarkSuite Lda']]);
        $this->artisan('superadmin:create', ['email' => 'dono@marksuite.test', '--password' => 'SenhaForte2026x'])->assertSuccessful();
    }

    private function mails(): array { return $this->app['mailer']->getSymfonyTransport()->messages()->all(); }

    public function test_checkout_cria_empresa_bloqueada_envia_acesso_e_so_liberta_apos_confirmar(): void
    {
        Storage::fake('local');
        $this->setup_store();

        // páginas públicas, sem botões de entrar / criar conta
        $this->get('/home')->assertOk()->assertDontSee('/app/?register', false)->assertSee('data-pack="start"', false);
        $this->get('/home/checkout?pacote=start')->assertOk()->assertSee('data-packs', false)->assertSee('Dados da sua empresa')->assertSee('Criar conta e ver o IBAN')->assertSee('Finalizar compra');

        // preço do cliente é ignorado; só se compram pacotes
        $this->postJson('/api/public/checkout', ['pack' => 'xyz'] + $this->body)->assertStatus(400); // validação
        $this->postJson('/api/public/checkout', ['modules' => ['fat']] + array_diff_key($this->body, ['pack' => 1]))->assertStatus(400);
        $this->postJson('/api/public/checkout', $this->body + ['fax' => 'robot'])->assertStatus(422); // honeypot
        $res = $this->postJson('/api/public/checkout', $this->body + ['total' => 1])->assertCreated();
        $token = $res->json('token');
        $this->assertMatchesRegularExpression('/^[a-f0-9]{48}$/', $token);
        $this->assertSame('MS-00001', $res->json('reference'));

        $t = Tenant::first();
        $this->assertTrue((bool) $t->pendingPayment);
        $this->assertSame('basico', $t->plan);
        $this->assertSame(79950, (int) DB::table('module_orders')->value('total'));
        $this->assertNotSame($token, DB::table('module_orders')->value('payTokenHash')); // só o hash fica guardado
        $this->assertSame('5417000000', DB::table('companies')->value('nif')); // NIF pré-preenchido

        // email com utilizador + palavra-passe temporária + link de pagamento
        $mail = quoted_printable_decode($this->mails()[0]->toString());
        $this->assertStringContainsString('ana@novo.test', $mail);
        $this->assertStringContainsString("/home/pagamento/$token", $mail);
        preg_match('/Palavra-passe tempor[^:]*:\s*(\S+)/u', $mail, $m);
        $this->assertNotEmpty($m[1]);

        // ANTES de pagar: login recusado, mesmo com a palavra-passe certa
        $login = $this->postJson('/api/auth/login', ['username' => 'ana@novo.test', 'password' => $m[1]])->assertStatus(403);
        $this->assertSame('PAYMENT_PENDING', $login->json('code'));

        // página de pagamento por token: IBAN, referência, sem login
        $this->get("/home/pagamento/$token")->assertOk()->assertSee('AO06004000001234567890123')->assertSee('MS-00001')->assertSee('Pacote Start')->assertSee('Enviámos os seus dados de acesso');
        $this->get('/home/pagamento/' . str_repeat('a', 48))->assertNotFound();

        // comprovativo (só PDF/imagem) -> aviso ao dono
        $before = count($this->mails());
        $this->post("/api/public/orders/$token/proof", ['file' => UploadedFile::fake()->create('x.exe', 10)], ['Accept' => 'application/json'])->assertStatus(400);
        $this->post("/api/public/orders/$token/proof", ['file' => UploadedFile::fake()->create('c.pdf', 50, 'application/pdf')], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame($before + 1, count($this->mails()));
        $this->assertSame('COMPROVATIVO', DB::table('module_orders')->value('status'));
        $this->postJson('/api/auth/login', ['username' => 'ana@novo.test', 'password' => $m[1]])->assertStatus(403); // continua bloqueado

        // super admin confirma -> liberta o acesso e activa os módulos
        $this->post('/superadmin/login', ['email' => 'dono@marksuite.test', 'password' => 'SenhaForte2026x']);
        $oid = DB::table('module_orders')->value('id');
        $this->get('/superadmin/empresas')->assertSee('aguarda pagamento');
        $this->post("/superadmin/encomendas/$oid", ['action' => 'confirm'])->assertRedirect();
        $this->assertFalse((bool) Tenant::first()->pendingPayment);
        $this->assertEqualsCanonicalizing(['crm', 'fat', 'fin', 'proj', 'pes'], Tenant::first()->modules);
        $this->assertStringContainsString('libertado', $this->mails()[array_key_last($this->mails())]->toString());
        $this->get("/home/pagamento/$token")->assertSee('Pagamento confirmado');

        // agora sim entra (e é obrigado a trocar a palavra-passe temporária)
        $ok = $this->postJson('/api/auth/login', ['username' => 'ana@novo.test', 'password' => $m[1]])->assertOk();
        $this->assertTrue($ok->json('user.mustChangePassword'));
        $this->assertContains('fat', $ok->json('user.tenant.modules'));
    }

    public function test_pagamento_mostra_qr_e_proforma_pdf(): void
    {
        Storage::fake('local');
        $this->setup_store();
        $token = $this->postJson('/api/public/checkout', $this->body)->assertCreated()->json('token');

        $this->get("/home/pagamento/$token")->assertOk()->assertSee('<svg', false)->assertSee("/home/pagamento/$token/proforma", false);
        $pf = $this->get("/home/pagamento/$token/proforma")->assertOk();
        $this->assertStringStartsWith('%PDF', $pf->getContent());
        $this->assertSame('application/pdf', $pf->headers->get('Content-Type'));
        $this->assertStringContainsString('/Subtype /Image', $pf->getContent()); // o QR foi realmente desenhado no PDF (PNG)
        $this->get('/home/pagamento/' . str_repeat('a', 48) . '/proforma')->assertNotFound();

        // sem IBAN configurado não há QR
        DB::table('platform_settings')->where('key', 'iban')->update(['value' => '']);
        $this->get("/home/pagamento/$token")->assertOk()->assertDontSee('QR com os dados', false);
    }

    public function test_email_repetido_e_registo_directo_fechado(): void
    {
        $this->setup_store();
        $this->postJson('/api/public/checkout', $this->body)->assertCreated();
        $n = count($this->mails());
        // mesmo email com compra pendente: reenvia o link, não cria outra empresa
        $this->postJson('/api/public/checkout', $this->body)->assertStatus(409)->assertJson(['code' => 'RESENT']);
        $this->assertSame($n + 1, count($this->mails()));
        $this->assertSame(1, Tenant::count());

        // sem IBAN configurado não há checkout
        DB::table('platform_settings')->where('key', 'iban')->delete();
        $this->postJson('/api/public/checkout', ['email' => 'outro@x.test'] + $this->body)->assertStatus(422);

        // registo directo no sistema desligável (produção)
        config(['marksuite.registration_open' => false]);
        $this->postJson('/api/auth/register', ['companyName' => 'Directo', 'name' => 'Rui', 'email' => 'rui@d.test', 'password' => 'Segura12345x'])->assertStatus(403);
    }
}
