<?php

namespace Tests\Feature;

use App\Models\{Prospect, ProspectRun};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Http, Mail};
use Tests\TestCase;

class ProspectTest extends TestCase
{
    use RefreshDatabase;

    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $this->app['auth']->forgetGuards();
        Tenancy::set(null);
        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }

    private function register(string $company, string $email): array
    {
        $r = $this->postJson('/api/auth/register', ['companyName' => $company, 'name' => 'Admin', 'email' => $email, 'password' => 'Segredo12345', 'demo' => false])->assertStatus(201);
        return ['h' => ['Authorization' => 'Bearer ' . $r->json('token')], 'tenant' => $r->json('user.tenantId')];
    }

    public function test_prospeccao_pesquisa_pdf_envio_e_isolamento(): void
    {
        putenv('GEMINI_API_KEY=teste'); $_ENV['GEMINI_API_KEY'] = 'teste';
        config(['mail.default' => 'array', 'app.key' => 'base64:' . base64_encode(str_repeat('k', 32))]);
        $a = $this->register('Alfa Lda', 'a@alfa.ao');
        $b = $this->register('Beta SA', 'b@beta.ao');
        $companyId = $this->getJson('/api/companies', $a['h'])->json('0.id');

        $this->fakeWeb();

        // a pesquisa corre após a resposta; no teste corre no fim do pedido
        $this->putJson("/api/prospect/companies/$companyId/niche", ['niche' => 'construção', 'location' => 'Luanda, Angola'], $a['h'])->assertOk()->assertJsonPath('source', 'MANUAL');
        // o nicho do pedido é ignorado: manda o que está gravado na empresa
        $this->postJson('/api/prospect/runs', ['companyId' => $companyId, 'niche' => 'outro', 'location' => 'Huambo', 'max' => 5], $a['h'])->assertStatus(202);

        $runs = $this->getJson('/api/prospect/runs', $a['h'])->assertOk()->json();
        $this->assertCount(1, $runs);
        $run = $this->getJson('/api/prospect/runs/' . $runs[0]['id'], $a['h'])->assertOk()->json();
        $this->assertSame('CONCLUIDA', $run['status']);
        $this->assertSame('construção', $run['niche']);
        $this->assertCount(1, $run['prospects']);
        $pid = $run['prospects'][0]['id'];
        // contactos vêm do site da empresa; as dores vêm da IA, que não mexe nos contactos
        $this->assertSame('geral@kwanza.ao', $run['prospects'][0]['email']);
        $this->assertSame('+244 923 456 789', $run['prospects'][0]['phone']);
        $this->assertStringContainsString('Facturação manual', $run['prospects'][0]['pains']);

        // PDF
        $pdf = $this->get("/api/prospect/$pid/pdf", $a['h'])->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        // sem aprovação humana nada sai
        $this->postJson("/api/prospect/$pid/send", [], $a['h'])->assertStatus(409);
        $this->assertSame('NOVO', Prospect::withoutGlobalScopes()->find($pid)->status);

        // editar o texto depois de aprovar invalida a aprovação
        $this->postJson("/api/prospect/$pid/approve", [], $a['h'])->assertOk()->assertJsonPath('approved', true);
        $this->putJson("/api/prospect/$pid", ['proposal' => 'Texto novo'], $a['h'])->assertOk()->assertJsonPath('approved', false);
        $this->postJson("/api/prospect/$pid/send", [], $a['h'])->assertStatus(409);

        // B não consegue aprovar o prospect de A
        $this->postJson("/api/prospect/$pid/approve", [], $b['h'])->assertStatus(404);

        // aprovado -> envio -> oportunidade no CRM
        $this->postJson("/api/prospect/runs/{$runs[0]['id']}/approve", [], $a['h'])->assertOk()->assertJsonPath('approved', 1);
        $this->postJson("/api/prospect/$pid/send", [], $a['h'])->assertOk()->assertJsonPath('status', 'ENVIADA');
        $sent = Mail::mailer('array')->getSymfonyTransport()->messages()->last()->getOriginalMessage();
        $this->assertStringContainsString('/prospect/optout/', $sent->getBody()->bodyToString());
        $this->assertTrue($sent->getHeaders()->has('List-Unsubscribe'));
        $opps = $this->getJson('/api/opportunities', $a['h'])->json();
        $this->assertSame('PROPOSTA', collect($opps)->firstWhere('client', 'Construtora Kwanza')['stage']);
        $this->postJson("/api/prospect/$pid/send", [], $a['h'])->assertStatus(400);
        $this->postJson("/api/prospect/$pid/reply", [], $a['h'])->assertOk()->assertJsonPath('status', 'RESPONDEU');

        // descadastro público: só com link assinado
        $url = preg_match("~https?://\\S+/prospect/optout/\\S+~", quoted_printable_decode($sent->getBody()->bodyToString()), $m) ? $m[0] : '';
        $this->assertNotSame('', $url);
        $this->get(preg_replace('~signature=\w+~', 'signature=x', $url))->assertStatus(403);
        $this->get($url)->assertOk();
        $this->assertTrue((bool) Prospect::withoutGlobalScopes()->find($pid)->optOut);

        // isolamento: B não vê nada de A
        $this->assertCount(0, $this->getJson('/api/prospect/runs', $b['h'])->json());
        $this->getJson('/api/prospect/runs/' . $runs[0]['id'], $b['h'])->assertStatus(404);
        $this->get("/api/prospect/$pid/pdf", $b['h'])->assertStatus(404);
    }

    public function test_nicho_aprendido_uma_vez_manual_nao_e_sobreposto_e_fica_registado(): void
    {
        putenv('GEMINI_API_KEY=teste'); $_ENV['GEMINI_API_KEY'] = 'teste';
        config(['mail.default' => 'array']);
        $a = $this->register('Alfa Lda', 'a@alfa.ao');
        $b = $this->register('Beta SA', 'b@beta.ao');
        $cid = $this->getJson('/api/companies', $a['h'])->json('0.id');

        $this->getJson("/api/prospect/companies/$cid/niche", $a['h'])->assertOk()->assertJsonPath('niche', null);

        $reco = json_encode(['niche' => 'software de gestão', 'location' => 'Luanda, Angola', 'evidence' => 'x']);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => $reco]]]]]])]);
        $this->postJson("/api/prospect/companies/$cid/niche/learn", [], $a['h'])->assertOk()->assertJsonPath('niche', 'software de gestão')->assertJsonPath('source', 'AUTO');
        // já tem nicho: não volta a chamar a IA
        $this->postJson("/api/prospect/companies/$cid/niche/learn", [], $a['h'])->assertOk();
        Http::assertSentCount(1);

        // muda por pedido de uma pessoa -> MANUAL; a IA já não mexe
        $this->putJson("/api/prospect/companies/$cid/niche", ['niche' => 'hotelaria', 'location' => 'Benguela, Angola'], $a['h'])->assertOk()->assertJsonPath('source', 'MANUAL');
        $this->postJson("/api/prospect/companies/$cid/niche/learn", [], $a['h'])->assertOk()->assertJsonPath('niche', 'hotelaria');
        Http::assertSentCount(1);

        // histórico: 2 registos (AUTO e MANUAL, com o valor anterior)
        $log = \App\Models\ProspectNicheLog::withoutGlobalScopes()->where('companyId', $cid)->orderBy('id')->get();
        $this->assertCount(2, $log);
        $this->assertSame('software de gestão', $log[1]->oldNiche);
        $this->assertSame('MANUAL', $log[1]->source);

        // outra conta não vê nem altera
        $this->getJson("/api/prospect/companies/$cid/niche", $b['h'])->assertStatus(404);
        $this->putJson("/api/prospect/companies/$cid/niche", ['niche' => 'x1', 'location' => 'y1'], $b['h'])->assertStatus(404);
    }

    private function fakeWeb(array $extra = []): void
    {
        putenv('GEMINI_API_KEY=teste'); $_ENV['GEMINI_API_KEY'] = 'teste';
        \App\Services\Prospecting\SafeHttp::reset();
        \App\Services\Prospecting\SafeHttp::$resolver = fn (string $h) => ['93.184.216.34'];
        $pains = json_encode(['summary' => ['common' => ['x'], 'commonPains' => ['y'], 'opportunity' => 'z'],
            'companies' => [['i' => 0, 'pains' => ['Facturação manual'], 'solutions' => ['CRM -> menos erros'], 'intro' => 'Olá'],
                ['i' => 7, 'pains' => ['empresa que não existe'], 'solutions' => [], 'intro' => 'x']]]);
        Http::fake($extra + [
            'nominatim.openstreetmap.org/*' => Http::response([['boundingbox' => ['-9.2', '-8.6', '12.9', '13.6']]]),
            'overpass-api.de/*' => Http::response(['elements' => [
                ['type' => 'node', 'id' => 1, 'tags' => ['name' => 'Construtora Kwanza', 'website' => 'https://kwanza.ao', 'office' => 'construction_company']],
                ['type' => 'node', 'id' => 2, 'tags' => ['name' => 'Sem Contacto Lda', 'office' => 'construction_company']],
            ]]),
            'kwanza.ao/robots.txt' => Http::response('User-agent: *\nDisallow: /privado', 200),
            'kwanza.ao/*' => Http::response('<html><head><title>Kwanza Obras</title><meta name="description" content="Obras e reabilitação"></head><body><h1>Construção civil</h1>Email: <a href="mailto:geral@kwanza.ao">geral@kwanza.ao</a> Tel +244 923 456 789 <img src="logo@2x.png"></body></html>', 200, ['Content-Type' => 'text/html']),
            'generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => "```json\n$pains\n```"]]]]]]),
            '*' => Http::response('pedido não simulado', 500), // nada sai para a rede real nos testes
        ]);
    }

    public function test_limite_diario_de_pesquisas(): void
    {
        config(['mail.default' => 'array', 'app.key' => 'base64:' . base64_encode(str_repeat('k', 32))]);
        $a = $this->register('Alfa Lda', 'a@alfa.ao');
        $cid = $this->getJson('/api/companies', $a['h'])->json('0.id');
        $this->fakeWeb();
        $this->putJson("/api/prospect/companies/$cid/niche", ['niche' => 'construção', 'location' => 'Luanda, Angola'], $a['h'])->assertOk();
        $this->getJson('/api/prospect/config', $a['h'])->assertOk()->assertJsonPath('runsPerDay', 2)->assertJsonPath('runsToday', 0);
        $this->postJson('/api/prospect/runs', ['companyId' => $cid], $a['h'])->assertStatus(202);
        $this->postJson('/api/prospect/runs', ['companyId' => $cid], $a['h'])->assertStatus(202);
        $this->postJson('/api/prospect/runs', ['companyId' => $cid], $a['h'])->assertStatus(429);
        // o Director-Geral pode aumentar o limite
        $this->putJson('/api/prospect/config', ['runsPerDay' => 3], $a['h'])->assertOk()->assertJsonPath('runsPerDay', 3);
        $this->postJson('/api/prospect/runs', ['companyId' => $cid], $a['h'])->assertStatus(202);
    }

    public function test_pesquisa_sem_ia_conclui_com_contactos_e_sem_textos(): void
    {
        config(['mail.default' => 'array', 'app.key' => 'base64:' . base64_encode(str_repeat('k', 32))]);
        $a = $this->register('Alfa Lda', 'a@alfa.ao');
        $cid = $this->getJson('/api/companies', $a['h'])->json('0.id');
        $this->fakeWeb();
        putenv('GEMINI_API_KEY'); unset($_ENV['GEMINI_API_KEY']);
        $this->putJson("/api/prospect/companies/$cid/niche", ['niche' => 'construção', 'location' => 'Luanda, Angola'], $a['h'])->assertOk();
        $this->postJson('/api/prospect/runs', ['companyId' => $cid], $a['h'])->assertStatus(202);
        $run = $this->getJson('/api/prospect/runs/' . $this->getJson('/api/prospect/runs', $a['h'])->json('0.id'), $a['h'])->json();
        $this->assertSame('CONCLUIDA', $run['status']);
        $this->assertSame('geral@kwanza.ao', $run['prospects'][0]['email']);
        $this->assertSame('[]', $run['prospects'][0]['pains']);
    }

    public function test_fonte_indisponivel_marca_a_pesquisa_como_falhada(): void
    {
        config(['mail.default' => 'array', 'app.key' => 'base64:' . base64_encode(str_repeat('k', 32))]);
        $a = $this->register('Alfa Lda', 'a@alfa.ao');
        $cid = $this->getJson('/api/companies', $a['h'])->json('0.id');
        $this->fakeWeb(['overpass-api.de/*' => Http::response('busy', 502), 'z.overpass-api.de/*' => Http::response('busy', 502), 'overpass.private.coffee/*' => Http::response('busy', 504), 'overpass.kumi.systems/*' => Http::response('busy', 502)]);
        $this->putJson("/api/prospect/companies/$cid/niche", ['niche' => 'construção', 'location' => 'Luanda, Angola'], $a['h'])->assertOk();
        $this->postJson('/api/prospect/runs', ['companyId' => $cid], $a['h'])->assertStatus(202);
        $run = $this->getJson('/api/prospect/runs/' . $this->getJson('/api/prospect/runs', $a['h'])->json('0.id'), $a['h'])->json();
        $this->assertSame('FALHOU', $run['status']);
        $this->assertStringContainsString('OpenStreetMap', $run['error']);
    }

    public function test_resposta_vazia_com_remark_tenta_o_servidor_seguinte(): void
    {
        config(['mail.default' => 'array', 'app.key' => 'base64:' . base64_encode(str_repeat('k', 32))]);
        $a = $this->register('Alfa Lda', 'a@alfa.ao');
        $cid = $this->getJson('/api/companies', $a['h'])->json('0.id');
        $this->fakeWeb(['overpass-api.de/*' => Http::response(['elements' => [], 'remark' => 'runtime error: Query timed out'])]);
        $this->putJson("/api/prospect/companies/$cid/niche", ['niche' => 'construção', 'location' => 'Luanda, Angola'], $a['h'])->assertOk();
        $this->postJson('/api/prospect/runs', ['companyId' => $cid], $a['h'])->assertStatus(202);
        $run = $this->getJson('/api/prospect/runs/' . $this->getJson('/api/prospect/runs', $a['h'])->json('0.id'), $a['h'])->json();
        $this->assertSame('FALHOU', $run['status'], 'sem outro servidor a responder, falha em vez de dizer que não há empresas');
        $this->assertStringContainsString('OpenStreetMap', $run['error']);
    }

    public function test_numero_whatsapp_so_para_telemoveis_de_angola(): void
    {
        foreach (['+244 923 456 789' => '244923456789', '923456789' => '244923456789', '244 923-456-789' => '244923456789', '00244923456789' => null,
            '+244 222 123 456' => null, '222123456' => null, '+55 17 99285-3162' => null, '12345' => null, '' => null, null => null] as $in => $out) {
            $this->assertSame($out, \App\Models\Prospect::whatsappNumber($in === '' ? '' : $in), "entrada: $in");
        }
    }

    public function test_envio_por_whatsapp_exige_aprovacao_registo_no_crm_e_respeita_regras(): void
    {
        config(['mail.default' => 'array', 'app.key' => 'base64:' . base64_encode(str_repeat('k', 32))]);
        $a = $this->register('Alfa Lda', 'a@alfa.ao');
        $b = $this->register('Beta SA', 'b@beta.ao');
        $cid = $this->getJson('/api/companies', $a['h'])->json('0.id');
        $this->fakeWeb();
        $this->putJson("/api/prospect/companies/$cid/niche", ['niche' => 'construção', 'location' => 'Luanda, Angola'], $a['h'])->assertOk();
        $this->postJson('/api/prospect/runs', ['companyId' => $cid], $a['h'])->assertStatus(202);
        $run = $this->getJson('/api/prospect/runs/' . $this->getJson('/api/prospect/runs', $a['h'])->json('0.id'), $a['h'])->json();
        $pid = $run['prospects'][0]['id'];
        $this->assertSame('244923456789', $run['prospects'][0]['whatsapp']);

        // sem aprovação nada é registado como enviado
        $this->postJson("/api/prospect/$pid/whatsapp-sent", [], $a['h'])->assertStatus(409);
        $this->postJson("/api/prospect/$pid/approve", [], $a['h'])->assertOk();
        $this->postJson("/api/prospect/$pid/whatsapp-sent", [], $b['h'])->assertStatus(404);

        $this->postJson("/api/prospect/$pid/whatsapp-sent", [], $a['h'])->assertOk()->assertJsonPath('status', 'ENVIADA')->assertJsonPath('sentVia', 'WHATSAPP');
        $opp = collect($this->getJson('/api/opportunities', $a['h'])->json())->firstWhere('client', 'Construtora Kwanza');
        $this->assertSame('PROPOSTA', $opp['stage']);
        $this->assertStringContainsString('WhatsApp', $opp['nextAction']);
        $this->postJson("/api/prospect/$pid/whatsapp-sent", [], $a['h'])->assertStatus(400); // já enviada

    }

    public function test_whatsapp_recusa_fixo_e_quem_pediu_para_nao_ser_contactado(): void
    {
        config(['mail.default' => 'array', 'app.key' => 'base64:' . base64_encode(str_repeat('k', 32))]);
        $a = $this->register('Alfa Lda', 'a@alfa.ao');
        $cid = $this->getJson('/api/companies', $a['h'])->json('0.id');
        $this->fakeWeb();
        $this->putJson("/api/prospect/companies/$cid/niche", ['niche' => 'construção', 'location' => 'Luanda, Angola'], $a['h'])->assertOk();
        $this->postJson('/api/prospect/runs', ['companyId' => $cid], $a['h'])->assertStatus(202);
        $pid = $this->getJson('/api/prospect/runs/' . $this->getJson('/api/prospect/runs', $a['h'])->json('0.id'), $a['h'])->json('prospects.0.id');

        $this->putJson("/api/prospect/$pid", ['phone' => '222 123 456'], $a['h'])->assertOk()->assertJsonPath('whatsapp', null);
        $this->postJson("/api/prospect/$pid/approve", [], $a['h'])->assertOk();
        $this->postJson("/api/prospect/$pid/whatsapp-sent", [], $a['h'])->assertStatus(400);

        $this->putJson("/api/prospect/$pid", ['phone' => '923 456 789'], $a['h'])->assertOk()->assertJsonPath('whatsapp', '244923456789');
        $this->postJson("/api/prospect/$pid/optout", [], $a['h'])->assertOk();
        $this->postJson("/api/prospect/$pid/whatsapp-sent", [], $a['h'])->assertStatus(400);
    }
}
