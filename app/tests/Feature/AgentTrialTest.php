<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Services\TrialNotices;
use App\Support\AgentSignature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Cache, Http};
use Tests\TestCase;

class AgentTrialTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'segredo-de-teste-com-mais-de-32-caracteres-aleatorios';
    private const NOTIFY = 'outro-segredo-de-teste-para-avisos-1234567890';

    protected function setUp(): void
    {
        parent::setUp();
        config(['marksuite.agent.secret' => self::SECRET, 'marksuite.agent.secret_prev' => '', 'marksuite.agent.allow_ips' => [],
            'marksuite.agent.url' => 'http://agente.test', 'marksuite.agent.notify_secret' => self::NOTIFY, 'marksuite.trial_days' => 7, 'marksuite.trial_enforce' => true]);
        Cache::flush();
    }

    private function signed(array $body, ?string $ts = null, ?string $nonce = null, ?string $secret = null)
    {
        $json = json_encode($body);
        $ts ??= (string) time(); $nonce ??= bin2hex(random_bytes(16));
        $sig = AgentSignature::sign($secret ?? self::SECRET, $ts, $nonce, 'POST', '/api/agent/trial', $json);
        return $this->call('POST', '/api/agent/trial', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_MS_TIMESTAMP' => $ts, 'HTTP_X_MS_NONCE' => $nonce, 'HTTP_X_MS_SIGNATURE' => $sig,
        ], $json);
    }

    private const BODY = ['companyName' => 'Neto Construções Lda', 'name' => 'Paulo Neto', 'email' => 'paulo@neto.test', 'phone' => '244923111222', 'chatPhone' => '244923111222'];

    public function test_rota_do_agente_recusa_tudo_sem_assinatura_valida(): void
    {
        $this->postJson('/api/agent/trial', self::BODY)->assertNotFound();                                   // sem cabeçalhos
        $this->signed(self::BODY, null, null, 'segredo-errado-com-mais-de-32-caracteres-xxxxxxxx')->assertNotFound(); // segredo errado
        $this->signed(self::BODY, (string) (time() - 600))->assertNotFound();                                // timestamp antigo
        config(['marksuite.agent.secret' => '']);
        $this->signed(self::BODY)->assertNotFound();                                                         // sem segredo configurado: desligada
        $this->assertDatabaseCount('tenants', 0);
        $this->assertDatabaseHas('security_events', ['type' => 'AGENTE_RECUSADO']);
    }

    public function test_mesmo_pedido_nao_pode_ser_repetido(): void
    {
        $ts = (string) time(); $nonce = bin2hex(random_bytes(16));
        $this->signed(self::BODY, $ts, $nonce)->assertCreated();
        $this->signed(self::BODY, $ts, $nonce)->assertNotFound(); // replay
    }

    public function test_corpo_alterado_invalida_a_assinatura(): void
    {
        $ts = (string) time(); $nonce = bin2hex(random_bytes(16));
        $sig = AgentSignature::sign(self::SECRET, $ts, $nonce, 'POST', '/api/agent/trial', json_encode(self::BODY));
        $tampered = json_encode(['email' => 'outro@x.test'] + self::BODY);
        $this->call('POST', '/api/agent/trial', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_MS_TIMESTAMP' => $ts, 'HTTP_X_MS_NONCE' => $nonce, 'HTTP_X_MS_SIGNATURE' => $sig], $tampered)->assertNotFound();
    }

    public function test_cria_empresa_de_teste_de_7_dias_com_senha_temporaria_que_obriga_a_trocar(): void
    {
        $r = $this->signed(self::BODY)->assertCreated()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame('paulo@neto.test', $r->json('email'));
        $pw = $r->json('password');
        $this->assertSame(16, strlen($pw));
        $this->assertMatchesRegularExpression('/[A-Za-z]/', $pw); $this->assertMatchesRegularExpression('/\d/', $pw);

        $t = Tenant::first();
        $this->assertSame('teste', $t->plan); $this->assertSame('agente', $t->source); $this->assertSame('244923111222', $t->agentChat);
        $this->assertEqualsWithDelta(7, now()->diffInDays($t->trialEndsAt, false), 0.1);
        $this->assertDatabaseHas('leads', ['email' => 'paulo@neto.test', 'source' => 'agente']);

        $login = $this->postJson('/api/auth/login', ['username' => 'paulo@neto.test', 'password' => $pw])->assertOk();
        $this->assertTrue($login->json('user.mustChangePassword'));
        $h = ['Authorization' => 'Bearer ' . $login->json('token')];
        $this->getJson('/api/dashboard', $h)->assertStatus(403)->assertJsonPath('code', 'PASSWORD_CHANGE_REQUIRED'); // bloqueado até trocar
        $this->getJson('/api/auth/me', $h)->assertOk();
        $this->postJson('/api/auth/password', ['current' => $pw, 'password' => $pw], $h)->assertStatus(422);        // tem de ser diferente
        $this->postJson('/api/auth/password', ['current' => $pw, 'password' => 'MinhaSenhaNova2026'], $h)->assertNoContent();
        $this->getJson('/api/dashboard', $h)->assertOk();
        $this->assertFalse($this->getJson('/api/auth/me', $h)->json('mustChangePassword'));
    }

    public function test_um_teste_por_email_e_por_telefone_e_tecto_diario(): void
    {
        $this->signed(self::BODY)->assertCreated();
        $this->signed(self::BODY)->assertStatus(409)->assertJsonPath('code', 'EMAIL_EXISTS');
        $this->signed(['email' => 'novo@neto.test'] + self::BODY)->assertStatus(409)->assertJsonPath('code', 'PHONE_EXISTS');
        config(['marksuite.agent.max_trials_per_day' => 1]);
        $this->signed(['email' => 'x@y.test', 'phone' => '244900000001'] + self::BODY)->assertStatus(429);
    }

    public function test_dados_invalidos_sao_recusados(): void
    {
        $this->signed(['email' => 'nao-e-email'] + self::BODY)->assertStatus(400);
        $this->signed(['phone' => '12ab'] + self::BODY)->assertStatus(400);
        $this->signed(['companyName' => 'A'] + self::BODY)->assertStatus(400);
    }

    public function test_teste_do_agente_libera_todos_os_modulos_durante_o_teste(): void
    {
        config(['marksuite.default_modules' => []]); // como em produção (DEFAULT_MODULES ausente)
        $pw = $this->signed(self::BODY)->assertCreated()->json('password');
        $t = Tenant::first();
        $this->assertNotNull($t->trialActivatedAt);
        $this->assertSame([], $t->modules); // nada comprado
        $this->assertEqualsCanonicalizing(\App\Support\Modules::keys(), \App\Support\Modules::of($t));

        $tok = $this->postJson('/api/auth/login', ['username' => 'paulo@neto.test', 'password' => $pw])->json('token');
        $h = ['Authorization' => "Bearer $tok"];
        $this->postJson('/api/auth/password', ['current' => $pw, 'password' => 'MinhaSenhaNova2026'], $h)->assertNoContent();
        $me = $this->getJson('/api/auth/me', $h)->assertOk();
        $this->assertEqualsCanonicalizing(array_merge(\App\Support\Modules::BASE, \App\Support\Modules::keys()), $me->json('tenant.modules'));
        $this->getJson('/api/opportunities', $h)->assertOk(); // CRM
        $this->getJson('/api/employees', $h)->assertOk();     // Pessoas
    }

    public function test_teste_terminado_entra_so_com_os_modulos_base(): void
    {
        $pw = $this->signed(self::BODY)->assertCreated()->json('password');
        $tok = $this->postJson('/api/auth/login', ['username' => 'paulo@neto.test', 'password' => $pw])->json('token');
        $h = ['Authorization' => "Bearer $tok"];
        $this->postJson('/api/auth/password', ['current' => $pw, 'password' => 'MinhaSenhaNova2026'], $h)->assertNoContent();
        $this->getJson('/api/dashboard', $h)->assertOk();

        Tenant::first()->forceFill(['trialEndsAt' => now()->subMinute()])->save();
        $this->app['auth']->forgetGuards(); // no teste o guard guarda o utilizador entre pedidos; em produção cada pedido começa limpo
        // já não bloqueia: a conta entra, mas só com os módulos base
        $this->getJson('/api/dashboard', $h)->assertOk();
        $me = $this->getJson('/api/auth/me', $h)->assertOk()->assertJsonPath('tenant.trialExpired', true);
        $this->assertEqualsCanonicalizing(\App\Support\Modules::BASE, $me->json('tenant.modules'));

        Tenant::first()->forceFill(['plan' => 'basico'])->save(); // passou a plano pago: volta a funcionar
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/dashboard', $h)->assertOk();
    }

    public function test_avisos_faltando_2_dias_1_dia_e_proposta_no_vencimento(): void
    {
        $this->signed(self::BODY)->assertCreated();
        $t = Tenant::first();
        $end = now(config('marksuite.timezone'))->startOfDay()->addDays(7)->addHours(15);
        $t->forceFill(['trialEndsAt' => $end])->save();
        $at = fn (int $daysFromStart, int $hour = 10) => $end->copy()->startOfDay()->subDays(7 - $daysFromStart)->setTime($hour, 0);

        $this->assertNull(TrialNotices::due($t->fresh(), $at(4)));          // faltam 3
        $this->assertSame('d2', TrialNotices::due($t->fresh(), $at(5)));    // faltam 2
        $this->assertSame('d1', TrialNotices::due($t->fresh(), $at(6)));    // falta 1
        $this->assertSame('d0', TrialNotices::due($t->fresh(), $at(7)));    // dia do vencimento
        $this->assertSame('d0', TrialNotices::due($t->fresh(), $at(9)));    // atrasado: ainda envia a proposta, uma vez

        Http::fake(['agente.test/*' => Http::response(['ok' => true], 200)]);
        $this->assertSame(['enviados' => 0, 'falhas' => 0], TrialNotices::run(false, $at(5, 3)));  // fora do horário comercial (03h)
        $this->assertSame(['enviados' => 1, 'falhas' => 0], TrialNotices::run(false, $at(5, 10)));
        $this->assertSame(['enviados' => 0, 'falhas' => 0], TrialNotices::run(false, $at(5, 11))); // não repete o mesmo aviso
        $this->assertSame(['enviados' => 1, 'falhas' => 0], TrialNotices::run(false, $at(6, 10)));
        $this->assertSame(['enviados' => 1, 'falhas' => 0], TrialNotices::run(false, $at(7, 10)));

        $sent = Http::recorded()->map(fn ($p) => $p[0]);
        $this->assertCount(3, $sent);
        $first = $sent->first();
        $this->assertSame('http://agente.test/internal/trial-notice', $first->url());
        $this->assertTrue(AgentSignature::valid([self::NOTIFY], $first->header('X-MS-Timestamp')[0], $first->header('X-MS-Nonce')[0], $first->header('X-MS-Signature')[0], 'POST', '/internal/trial-notice', $first->body()));
        $this->assertSame(['d2', 'd1', 'd0'], $sent->map(fn ($q) => json_decode($q->body(), true)['kind'])->all());
    }

    public function test_aviso_que_falha_e_repetido_na_proxima_execucao(): void
    {
        $this->signed(self::BODY)->assertCreated();
        $t = Tenant::first(); $end = now(config('marksuite.timezone'))->startOfDay()->addDays(2)->addHours(12);
        $t->forceFill(['trialEndsAt' => $end])->save();
        Http::fake(['agente.test/*' => Http::sequence()->push('erro', 500)->push(['ok' => true], 200)]);
        $this->assertSame(['enviados' => 0, 'falhas' => 1], TrialNotices::run(true));
        $this->assertNull($t->fresh()->trialNotice2At);
        $this->assertSame(['enviados' => 1, 'falhas' => 0], TrialNotices::run(true));
        $this->assertNotNull($t->fresh()->trialNotice2At);
    }
}
