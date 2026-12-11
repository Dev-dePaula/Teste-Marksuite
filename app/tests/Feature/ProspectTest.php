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

        $json = json_encode(['summary' => ['common' => ['x'], 'commonPains' => ['y'], 'opportunity' => 'z'],
            'companies' => [['name' => 'Construtora Kwanza', 'email' => 'geral@kwanza.ao', 'phone' => null, 'website' => 'kwanza.ao', 'city' => 'Luanda', 'sourceUrl' => 'https://kwanza.ao',
                'pains' => ['Facturação manual'], 'solutions' => ['Facturação AGT -> menos erros'], 'intro' => 'Olá']]]);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => "```json\n$json\n```"]]]]]])]);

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
}
