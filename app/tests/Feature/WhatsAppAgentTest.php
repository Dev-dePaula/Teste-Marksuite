<?php

namespace Tests\Feature;

use App\Models\{WaMessage, WaSession};
use App\Services\WhatsApp\{Leads, Router};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Cache, DB, Http};
use Tests\TestCase;

class WhatsAppAgentTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'app-secret-de-teste';
    private const OWNER = '5517992853162';
    private const CLIENT = '244923111222';

    protected function setUp(): void
    {
        parent::setUp();
        config(['marksuite.whatsapp_agent.token' => 'tok', 'marksuite.whatsapp_agent.phone_number_id' => '123456',
            'marksuite.whatsapp_agent.app_secret' => self::SECRET, 'marksuite.whatsapp_agent.verify_token' => 'verifica',
            'marksuite.whatsapp_agent.owner_phones' => [self::OWNER], 'marksuite.whatsapp_agent.async' => 'sync',
            'marksuite.whatsapp_agent.gemini_key' => '', 'marksuite.whatsapp_agent.max_msgs_per_hour' => 40]);
        Cache::flush();
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.OUT' . uniqid()]]], 200)]);
    }

    private function inbound(array $msg, bool $sign = true)
    {
        $body = json_encode(['entry' => [['changes' => [['value' => ['messages' => [$msg]]]]]]]);
        $sig = 'sha256=' . hash_hmac('sha256', $body, $sign ? self::SECRET : 'errado');
        return $this->call('POST', '/api/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => $sig], $body);
    }

    private function text(string $from, string $body, ?string $id = null): array
    {
        return ['from' => $from, 'id' => $id ?? 'wamid.' . uniqid(), 'type' => 'text', 'text' => ['body' => $body]];
    }

    private function sent(): array
    {
        $out = [];
        foreach (Http::recorded() as [$req]) if (str_contains($req->url(), '/123456/messages')) $out[] = $req->data();
        return $out;
    }

    public function test_verificacao_do_webhook(): void
    {
        $this->get('/api/webhooks/whatsapp?hub_mode=subscribe&hub_verify_token=verifica&hub_challenge=abc123')->assertOk()->assertSee('abc123');
        $this->get('/api/webhooks/whatsapp?hub_mode=subscribe&hub_verify_token=errado&hub_challenge=abc123')->assertForbidden();
    }

    public function test_post_sem_assinatura_valida_e_recusado(): void
    {
        $this->inbound($this->text(self::CLIENT, 'olá'), false)->assertStatus(401);
        config(['marksuite.whatsapp_agent.app_secret' => '']);
        $this->inbound($this->text(self::CLIENT, 'olá'))->assertStatus(401);
        $this->assertSame(0, WaMessage::count());
    }

    public function test_saudacao_devolve_menu_sem_ia(): void
    {
        $this->inbound($this->text(self::CLIENT, 'Olá'))->assertOk();
        $sent = $this->sent();
        $this->assertNotEmpty($sent);
        $this->assertSame(self::CLIENT, $sent[0]['to']);
        $this->assertSame('interactive', $sent[0]['type']);
    }

    public function test_mensagem_repetida_pela_meta_e_tratada_uma_vez(): void
    {
        $m = $this->text(self::CLIENT, 'Olá', 'wamid.DUP');
        $this->inbound($m)->assertOk();
        $n = count($this->sent());
        $this->inbound($m)->assertOk();
        $this->assertSame($n, count($this->sent()));
        $this->assertSame(1, WaMessage::where('waId', 'wamid.DUP')->count());
    }

    public function test_pedir_equipa_sem_ia_regista_lead_e_avisa_o_dono(): void
    {
        $this->inbound($this->text(self::CLIENT, 'quero falar com a equipa'))->assertOk();
        $this->assertTrue((bool) WaSession::where('phone', self::CLIENT)->value('handoff'));
        $this->assertSame('whatsapp', DB::table('leads')->where('waPhone', self::CLIENT)->value('source'));
        $tos = array_column($this->sent(), 'to');
        $this->assertContains(self::OWNER, $tos);
        $this->assertContains(self::CLIENT, $tos);
    }

    public function test_cliente_com_a_equipa_nao_chama_a_ia(): void
    {
        WaSession::create(['phone' => self::CLIENT, 'handoff' => true]);
        $this->inbound($this->text(self::CLIENT, 'e então?'))->assertOk();
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'generativelanguage'));
        $this->assertContains(self::OWNER, array_column($this->sent(), 'to'));
    }

    public function test_comandos_do_dono_so_funcionam_para_o_dono(): void
    {
        DB::table('leads')->insert(['name' => 'Paulo', 'company' => 'Neto', 'status' => 'NOVO', 'waPhone' => self::CLIENT, 'created_at' => now(), 'updated_at' => now()]);
        WaSession::create(['phone' => self::CLIENT, 'handoff' => true]);
        $this->inbound($this->text(self::OWNER, '/convertido ' . self::CLIENT))->assertOk();
        $this->assertSame('CONVERTIDO', DB::table('leads')->where('waPhone', self::CLIENT)->value('status'));
        $this->inbound($this->text(self::OWNER, '/devolver ' . self::CLIENT))->assertOk();
        $this->assertFalse((bool) WaSession::where('phone', self::CLIENT)->value('handoff'));
        // um cliente comum não executa comandos
        $this->inbound($this->text(self::CLIENT, '/perdido ' . self::CLIENT))->assertOk();
        $this->assertSame('CONVERTIDO', DB::table('leads')->where('waPhone', self::CLIENT)->value('status'));
    }

    public function test_dono_responde_ao_cliente_pelo_numero_da_empresa(): void
    {
        DB::table('leads')->insert(['name' => 'Paulo', 'company' => 'Neto', 'status' => 'NOVO', 'waPhone' => self::CLIENT, 'created_at' => now(), 'updated_at' => now()]);
        $this->inbound($this->text(self::OWNER, '/r ' . self::CLIENT . ' Olá, sou o Paulo'))->assertOk();
        $found = collect($this->sent())->first(fn ($d) => $d['to'] === self::CLIENT && ($d['text']['body'] ?? '') === 'Olá, sou o Paulo');
        $this->assertNotNull($found);
    }

    public function test_botao_de_lista_e_entendido(): void
    {
        $this->inbound(['from' => self::CLIENT, 'id' => 'wamid.L1', 'type' => 'interactive', 'interactive' => ['type' => 'list_reply', 'list_reply' => ['id' => 'menu_precos', 'title' => 'Preços']]])->assertOk();
        $this->assertNotEmpty($this->sent());
    }

    public function test_audio_recebe_resposta_amigavel(): void
    {
        $this->inbound(['from' => self::CLIENT, 'id' => 'wamid.A1', 'type' => 'audio', 'audio' => ['id' => 'x']])->assertOk();
        $this->assertStringContainsString('áudio', $this->sent()[0]['text']['body']);
    }

    public function test_anuncio_de_origem_fica_guardado(): void
    {
        $m = $this->text(self::CLIENT, 'Olá') + ['referral' => ['headline' => 'Facture sem Excel', 'body' => 'Teste grátis', 'source_url' => 'https://fb.me/x', 'source_id' => '1']];
        $this->inbound($m)->assertOk();
        $this->assertSame('Facture sem Excel', WaSession::where('phone', self::CLIENT)->first()->ad['headline']);
    }

    public function test_texto_livre_com_ia_conversa_e_regista_lead_e_entrega_a_equipa(): void
    {
        config(['marksuite.whatsapp_agent.gemini_key' => 'k']);
        Http::fake([
            'graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.OUT' . uniqid()]]], 200),
            'generativelanguage.googleapis.com/*' => Http::sequence()
                ->push(['candidates' => [['content' => ['role' => 'model', 'parts' => [['functionCall' => ['name' => 'save_lead', 'args' => [
                    'name' => 'Paulo Neto', 'company' => 'Neto Lda', 'email' => 'paulo@neto.test', 'consent' => true, 'decisor' => true, 'urgencia' => 'agora', 'users' => 6]]]]]]]])
                ->push(['candidates' => [['content' => ['role' => 'model', 'parts' => [['functionCall' => ['name' => 'handoff_to_human', 'args' => ['motivo' => 'fecho', 'resumo' => 'Quer começar o teste.']]]]]]]])
                ->push(['candidates' => [['content' => ['role' => 'model', 'parts' => [['text' => 'Perfeito, um colega continua por aqui.']]]]]]),
        ]);
        $this->inbound($this->text(self::CLIENT, 'Quero contratar para a minha construtora, sou o dono e somos 6'))->assertOk();
        $lead = DB::table('leads')->where('waPhone', self::CLIENT)->first();
        $this->assertSame('QUENTE', $lead->scoreLevel);
        $this->assertNotNull($lead->handoffAt);
        $this->assertTrue((bool) WaSession::where('phone', self::CLIENT)->value('handoff'));
        $tos = array_column($this->sent(), 'to');
        $this->assertContains(self::OWNER, $tos);
        $this->assertSame('Perfeito, um colega continua por aqui.', collect($this->sent())->last(fn ($d) => $d['to'] === self::CLIENT)['text']['body']);
    }

    public function test_falha_da_ia_nao_derruba_e_avisa_o_cliente(): void
    {
        config(['marksuite.whatsapp_agent.gemini_key' => 'k']);
        Http::fake([
            'graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.X' . uniqid()]]], 200),
            'generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'API key not valid']], 401),
        ]);
        $this->inbound($this->text(self::CLIENT, 'preciso de ajuda com a minha contabilidade e facturas atrasadas na empresa'))->assertOk();
        $this->assertStringContainsString('instabilidade', collect($this->sent())->last()['text']['body']);
        $this->assertNull(WaSession::where('phone', self::CLIENT)->value('history'));
    }

    public function test_limite_por_hora_protege_a_ia(): void
    {
        config(['marksuite.whatsapp_agent.max_msgs_per_hour' => 2]);
        foreach (range(1, 4) as $i) $this->inbound($this->text(self::CLIENT, 'Olá'));
        $last = collect($this->sent())->last()['text']['body'] ?? '';
        $this->assertStringContainsString('muitas mensagens', $last);
    }

    public function test_validacao_do_cadastro(): void
    {
        $r = Leads::save(self::CLIENT, ['name' => 'A', 'company' => '', 'email' => 'x', 'nif' => '123', 'consent' => false], null);
        $this->assertFalse($r['ok']);
        $this->assertEqualsCanonicalizing(['name', 'company', 'email', 'nif', 'consent'], array_keys($r['erros']));
        $this->assertSame('244923111222', Leads::normPhone('923111222'));
        $this->assertTrue(Leads::nifValid('5417123456'));
    }

    public function test_router_resolve_sem_ia(): void
    {
        $this->assertNotNull(Router::route('quanto custa?', null, false));
        $this->assertNotNull(Router::route('Olá', null, false));
    }
}
