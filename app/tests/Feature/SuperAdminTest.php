<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SuperAdminTest extends TestCase
{
    use RefreshDatabase;

    private function sa(): void
    {
        $this->artisan('superadmin:create', ['email' => 'dono@marksuite.test', '--password' => 'SenhaForte2026x'])->assertSuccessful();
    }

    public function test_painel_exige_login_e_utilizador_do_erp_nao_entra(): void
    {
        $this->get('/superadmin')->assertRedirect('/superadmin/login');
        $this->get('/superadmin/empresas')->assertRedirect('/superadmin/login');
        $this->sa();
        $reg = $this->postJson('/api/auth/register', ['companyName' => 'Cliente Lda', 'name' => 'Ana', 'email' => 'ana@cliente.test', 'password' => 'Segura12345x'])->assertSuccessful();
        // o token do ERP nunca abre o painel
        $this->withHeader('Authorization', 'Bearer ' . $reg->json('token'))->get('/superadmin')->assertRedirect('/superadmin/login');
        // login do ERP não funciona no painel
        $this->post('/superadmin/login', ['email' => 'ana@cliente.test', 'password' => 'Segura12345x'])->assertSessionHasErrors('email');
        $this->post('/superadmin/login', ['email' => 'dono@marksuite.test', 'password' => 'errada'])->assertSessionHasErrors('email');
    }

    public function test_excluir_empresa_apaga_so_os_dados_dela_e_exige_o_nome(): void
    {
        $this->sa();
        $a = $this->postJson('/api/auth/register', ['companyName' => 'Cliente A Lda', 'name' => 'Ana', 'email' => 'ana@a.test', 'password' => 'Segura12345x'])->assertSuccessful();
        $this->postJson('/api/auth/register', ['companyName' => 'Cliente B Lda', 'name' => 'Beto', 'email' => 'beto@b.test', 'password' => 'Segura12345x'])->assertSuccessful();
        $this->postJson('/api/feedback', ['type' => 'ELOGIO', 'rating' => 5, 'message' => 'Bom'], ['Authorization' => 'Bearer ' . $a->json('token')])->assertCreated();
        $ta = DB::table('tenants')->where('name', 'Cliente A Lda')->value('id');
        $tb = DB::table('tenants')->where('name', 'Cliente B Lda')->value('id');
        DB::table('module_orders')->insert(['tenantId' => $ta, 'reference' => 'MS-00001', 'status' => 'PAGO', 'items' => '[]', 'total' => 100, 'billName' => 'Cliente A Lda', 'billNif' => '1', 'billEmail' => 'ana@a.test', 'billAddress' => 'x', 'payTokenHash' => str_repeat('a', 64), 'createdAt' => now(), 'updatedAt' => now()]);
        $this->post('/superadmin/login', ['email' => 'dono@marksuite.test', 'password' => 'SenhaForte2026x']);

        // a lista de utilizadores mostra a opção
        $this->get('/superadmin/utilizadores')->assertOk()->assertSee('Excluir empresa')->assertSee('name="confirm"', false)->assertDontSee('onsubmit="var n=prompt', false); // CSP bloqueia JS inline

        // nome errado: nada é excluído
        $this->post("/superadmin/empresas/$ta/excluir", ['confirm' => 'Outro nome'])->assertSessionHas('err');
        $this->assertSame(1, DB::table('tenants')->where('id', $ta)->count());
        $this->post("/superadmin/empresas/$ta/excluir", [])->assertSessionHasErrors('confirm');
        $this->assertSame('Escreva o nome exacto da empresa para confirmar a exclusão.', session('errors')->first('confirm'));

        // nome certo: apaga a empresa A e os dados dela; B fica intacta
        $this->post("/superadmin/empresas/$ta/excluir", ['confirm' => 'Cliente A Lda'])->assertRedirect('/superadmin/empresas')->assertSessionHas('ok');
        $this->assertSame(0, DB::table('tenants')->where('id', $ta)->count());
        foreach (['users', 'companies', 'feedbacks', 'settings'] as $tbl) $this->assertSame(0, DB::table($tbl)->where('tenantId', $ta)->count(), $tbl);
        $this->assertSame(1, DB::table('tenants')->where('id', $tb)->count());
        $this->assertGreaterThan(0, DB::table('users')->where('tenantId', $tb)->count());

        // login do cliente excluído deixa de funcionar; encomenda paga continua visível
        $this->postJson('/api/auth/login', ['username' => 'ana@a.test', 'password' => 'Segura12345x'])->assertStatus(401);
        $this->assertSame(1, DB::table('module_orders')->where('tenantId', $ta)->count());
        $oid = DB::table('module_orders')->value('id');
        $this->get('/superadmin/encomendas')->assertOk()->assertSee('MS-00001')->assertSee('empresa excluída');
        $this->get("/superadmin/encomendas/$oid")->assertOk()->assertSee('empresa excluída');
        $this->assertSame(1, DB::table('security_events')->where('type', 'SA_EMPRESA_EXCLUIDA')->count());
    }
    public function test_super_admin_gere_empresas_utilizadores_leads_e_feedbacks(): void
    {
        $this->sa();
        $reg = $this->postJson('/api/auth/register', ['companyName' => 'Cliente Lda', 'name' => 'Ana', 'email' => 'ana@cliente.test', 'password' => 'Segura12345x'])->assertSuccessful();
        $h = ['Authorization' => 'Bearer ' . $reg->json('token')];
        $this->postJson('/api/feedback', ['type' => 'ELOGIO', 'rating' => 5, 'message' => 'Muito bom!'], $h)->assertCreated();
        $this->postJson('/api/public/lead', ['name' => 'Rui', 'email' => 'rui@x.test', 'message' => 'Quero saber preços'])->assertCreated();
        $this->assertSame(1, DB::table('leads')->where('source', 'registo')->count()); // o registo gera lead
        $this->assertSame(1, DB::table('feedbacks')->whereNotNull('tenantId')->count());

        $this->post('/superadmin/login', ['email' => 'dono@marksuite.test', 'password' => 'SenhaForte2026x'])->assertRedirect('/superadmin');
        foreach (['/superadmin', '/superadmin/empresas', '/superadmin/utilizadores', '/superadmin/leads', '/superadmin/feedbacks', '/superadmin/seguranca', '/superadmin/leads?export=csv'] as $u) {
            $this->get($u)->assertOk();
        }
        $this->get('/superadmin')->assertSee('Cliente Lda');
        $tid = DB::table('tenants')->value('id');
        $this->get("/superadmin/empresas/$tid")->assertOk()->assertSee('ana@cliente.test');

        // suspender empresa: o cliente perde o acesso
        $this->post("/superadmin/empresas/$tid", ['active' => 0])->assertRedirect();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/auth/me', $h)->assertStatus(401); // sessões terminadas
        $this->post("/superadmin/empresas/$tid", ['active' => 1]);
        $this->post("/superadmin/empresas/$tid", ['plan' => 'pro'])->assertRedirect();
        $this->assertSame('pro', DB::table('tenants')->where('id', $tid)->value('plan'));

        // repor senha de utilizador
        $uid = DB::table('users')->value('id');
        $this->post("/superadmin/utilizadores/$uid", ['action' => 'reset'])->assertSessionHas('ok');
        $this->postJson('/api/auth/login', ['username' => 'ana@cliente.test', 'password' => 'Segura12345x'])->assertStatus(401);

        $lid = DB::table('leads')->value('id');
        $this->post("/superadmin/leads/$lid", ['status' => 'CONTACTADO', 'notes' => 'ligar amanhã'])->assertRedirect();
        $this->assertSame('CONTACTADO', DB::table('leads')->where('id', $lid)->value('status'));
    }

    public function test_formularios_publicos_e_honeypot(): void
    {
        $this->get('/contacto')->assertOk();
        $this->get('/feedback')->assertOk();
        $this->post('/contacto', ['name' => 'Bot', 'email' => 'b@x.test', 'website' => 'spam'])->assertStatus(204);
        $this->assertSame(0, DB::table('leads')->count());
        $this->post('/feedback', ['type' => 'PROBLEMA', 'message' => 'Erro ao emitir fatura'])->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('feedbacks')->count());
    }
}
