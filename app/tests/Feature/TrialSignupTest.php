<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Services\{ModuleMail, TrialNotices};
use App\Support\Modules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Teste grátis pedido na home: cadastro, código de teste no 1.º acesso, 7 dias corridos, avisos e fim do teste. */
class TrialSignupTest extends TestCase
{
    use RefreshDatabase;

    private array $body = ['companyName' => 'Teste Novo Lda', 'nif' => '5417999999', 'name' => 'Rita Lopes', 'email' => 'rita@teste.test', 'phone' => '923111222', 'address' => 'Luanda', 'terms' => '1'];

    private function mails(): array { return $this->app['mailer']->getSymfonyTransport()->messages()->all(); }

    private function lastMail(): string { $m = $this->mails(); return $m[count($m) - 1]->toString(); }

    /** Cria o teste e devolve [palavra-passe temporária, código de teste] lidos do email. */
    private function signup(?array $over = null): array
    {
        $this->postJson('/api/public/trial', ($over ?? []) + $this->body)->assertCreated();
        $mail = $this->lastMail();
        preg_match('/Palavra-passe tempor[^:]*:\s*(\S+)/u', $mail, $p);
        preg_match('/DE TESTE:\s*(\d{6})/', $mail, $c);
        $this->assertNotEmpty($p[1] ?? null); $this->assertNotEmpty($c[1] ?? null);
        return [$p[1], $c[1]];
    }

    public function test_home_tem_botao_flutuante_e_pagina_de_cadastro_do_teste(): void
    {
        $this->get('/home')->assertOk()->assertSee('trialfab', false)->assertSee('/home/teste', false);
        $this->get('/home/teste')->assertOk()->assertSee('name="companyName"', false)->assertSee('/site/trial.js', false);
        $this->get('/home/teste')->assertDontSee('trialfab', false); // sem o botão na própria página do teste
    }

    public function test_cadastro_cria_teste_sem_prazo_ate_activar_e_envia_acesso_com_codigo(): void
    {
        $this->postJson('/api/public/trial', $this->body + ['fax' => 'robot'])->assertStatus(422); // honeypot
        [$pw, $code] = $this->signup();
        $t = Tenant::first();
        $this->assertSame('teste', $t->plan);
        $this->assertNull($t->trialEndsAt);          // os 7 dias ainda não começaram
        $this->assertNotNull($t->trialCodeHash);
        $this->assertNotSame($code, $t->trialCodeHash); // só o hash fica guardado
        $this->assertSame([], $t->modules);          // nada comprado: o teste liberta tudo virtualmente
        $this->assertSame(1, DB::table('leads')->where('source', 'teste')->count());
        $this->assertStringContainsString('rita@teste.test', $this->lastMail());

        // um teste por email e por NIF
        $this->postJson('/api/public/trial', $this->body)->assertStatus(409)->assertJsonPath('code', 'EXISTS');
        $this->postJson('/api/public/trial', ['email' => 'outra@teste.test'] + $this->body)->assertStatus(409)->assertJsonPath('code', 'NIF_EXISTS');
    }

    public function test_primeiro_acesso_exige_o_codigo_e_so_entao_comecam_os_7_dias(): void
    {
        [$pw, $code] = $this->signup();
        $cred = ['username' => 'rita@teste.test', 'password' => $pw];

        // credenciais certas sem código: não entra e pede o código
        $this->postJson('/api/auth/login', $cred)->assertStatus(403)->assertJsonPath('code', 'TRIAL_CODE_REQUIRED')->assertJsonPath('needTrialCode', true);
        $this->assertNull(Tenant::first()->trialEndsAt);
        // código errado: recusa
        $wrong = $code === '123456' ? '654321' : '123456';
        $this->postJson('/api/auth/login', $cred + ['trialCode' => $wrong])->assertStatus(401)->assertJsonPath('code', 'TRIAL_CODE_INVALID');
        $this->assertNull(Tenant::first()->trialEndsAt);
        // código certo: entra e o prazo de 7 dias corridos começa agora
        $res = $this->postJson('/api/auth/login', $cred + ['trialCode' => $code])->assertOk();
        $t = Tenant::first();
        $this->assertNull($t->trialCodeHash);
        $this->assertEqualsWithDelta(now()->addDays(7)->timestamp, $t->trialEndsAt->timestamp, 5);
        $this->assertNotNull($t->trialActivatedAt);
        // durante o teste: TODOS os módulos
        $this->assertEqualsCanonicalizing(array_merge(Modules::BASE, Modules::keys()), $res->json('user.tenant.modules'));
        $this->assertTrue($res->json('user.mustChangePassword'));
        $this->assertSame(7, $res->json('user.tenant.trialDaysLeft'));

        // o código é de uma só vez: o login seguinte já não o pede
        $this->postJson('/api/auth/login', $cred)->assertOk();
    }

    public function test_email_sem_cadastro_mostra_aviso_e_conta_existente_com_senha_errada_nao(): void
    {
        $this->postJson('/api/auth/login', ['username' => 'ninguem@x.test', 'password' => 'qualquer12345'])->assertStatus(401)->assertJsonPath('code', 'NOT_REGISTERED');
        $this->signup();
        $r = $this->postJson('/api/auth/login', ['username' => 'rita@teste.test', 'password' => 'errada12345x'])->assertStatus(401);
        $this->assertNull($r->json('code'));
        $this->assertSame('Credenciais inválidas.', $r->json('error'));
    }

    public function test_teste_vencido_entra_so_com_modulos_base_e_pode_comprar(): void
    {
        [$pw, $code] = $this->signup();
        $tok = $this->postJson('/api/auth/login', ['username' => 'rita@teste.test', 'password' => $pw, 'trialCode' => $code])->json('token');
        $h = ['Authorization' => "Bearer $tok"];
        $this->postJson('/api/auth/password', ['current' => $pw, 'password' => 'MinhaSenhaNova2026'], $h)->assertNoContent();
        $this->assertNotSame(403, $this->postJson('/api/opportunities', ['title' => 'X'], $h)->getStatusCode()); // CRM liberto no teste (passa o portão de módulos; pode falhar só a validação)

        Tenant::first()->forceFill(['trialEndsAt' => now()->subMinute()])->save();
        $this->app['auth']->forgetGuards();
        $me = $this->getJson('/api/auth/me', $h)->assertOk()->assertJsonPath('tenant.trialExpired', true);
        $this->assertEqualsCanonicalizing(Modules::BASE, $me->json('tenant.modules'));   // como no menu da foto: só os módulos base
        $this->getJson('/api/dashboard', $h)->assertOk();                                 // entra normalmente
        $this->getJson('/api/opportunities', $h)->assertOk()->assertExactJson([]);        // módulo fechado
        $this->postJson('/api/opportunities', ['title' => 'x', 'value' => 1, 'stage' => 'LEAD'], $h)->assertStatus(403)->assertJsonPath('code', 'MODULE_LOCKED');
        $this->getJson('/api/store', $h)->assertOk();                                      // a loja continua aberta para comprar
    }

    public function test_avisos_por_email_faltando_2_dias_1_dia_e_no_vencimento_uma_so_vez(): void
    {
        [$pw, $code] = $this->signup();
        $this->postJson('/api/auth/login', ['username' => 'rita@teste.test', 'password' => $pw, 'trialCode' => $code])->assertOk();
        $t = Tenant::first();
        $fim = $t->trialEndsAt->copy();
        $hora = fn ($d) => $d->copy()->setTimezone(config('marksuite.timezone'))->setTime(10, 0);
        $antes = count($this->mails());

        $this->assertNull(TrialNotices::due($t, $hora($fim->copy()->subDays(5))));     // longe do fim: nada
        $r = TrialNotices::run(false, $hora($fim->copy()->subDays(2)));
        $this->assertSame(1, $r['enviados']);
        $this->assertStringContainsString('Faltam 2 dias', $this->lastMail());
        $this->assertSame(0, TrialNotices::run(false, $hora($fim->copy()->subDays(2)))['enviados']); // só uma vez

        $this->assertSame(1, TrialNotices::run(false, $hora($fim->copy()->subDay()))['enviados']);
        $this->assertStringContainsString('Falta 1 dia', $this->lastMail());
        $this->assertSame(1, TrialNotices::run(false, $hora($fim->copy()))['enviados']);
        $this->assertStringContainsString('terminou', $this->lastMail());
        $this->assertSame($antes + 3, count($this->mails()));
    }

    public function test_confirmar_pagamento_converte_o_teste_em_cliente_com_os_modulos_comprados(): void
    {
        $this->artisan('superadmin:create', ['email' => 'dono@marksuite.test', '--password' => 'SenhaForte2026x'])->assertSuccessful();
        [$pw, $code] = $this->signup();
        $this->postJson('/api/auth/login', ['username' => 'rita@teste.test', 'password' => $pw, 'trialCode' => $code])->assertOk();
        $t = Tenant::first();
        $oid = DB::table('module_orders')->insertGetId(['tenantId' => $t->id, 'reference' => 'MS-00001', 'status' => 'COMPROVATIVO', 'items' => json_encode([['module' => 'fat', 'label' => 'Faturação', 'price' => 25000]]),
            'total' => 25000, 'billName' => 'Teste Novo Lda', 'billNif' => '5417999999', 'billEmail' => 'rita@teste.test', 'billAddress' => 'x', 'payTokenHash' => str_repeat('b', 64), 'createdAt' => now(), 'updatedAt' => now()]);
        $this->post('/superadmin/login', ['email' => 'dono@marksuite.test', 'password' => 'SenhaForte2026x']);
        $this->post("/superadmin/encomendas/$oid", ['action' => 'confirm'])->assertSessionHas('ok');
        $t = Tenant::first();
        $this->assertSame('basico', $t->plan);
        $this->assertSame(['fat'], Modules::of($t)); // deixa de ter "todos": só o que pagou
    }
}
