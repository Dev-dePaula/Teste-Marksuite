<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Services\Saft;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Requisitos de validação da AGT: assinatura, impressão, imutabilidade, cronologia e SAF-T (AO). */
class AgtTest extends TestCase
{
    use RefreshDatabase;

    private array $h;
    private int $company;
    private string $public;

    protected function setUp(): void
    {
        parent::setUp();
        // chave descartável, gerada em cada execução (1024 bits = assinatura de 172 caracteres, como na especificação)
        $cnf = tempnam(sys_get_temp_dir(), 'ssl');
        file_put_contents($cnf, "[req]\ndistinguished_name=dn\n[dn]\n");
        $key = openssl_pkey_new(['private_key_bits' => 1024, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'config' => $cnf]);
        openssl_pkey_export($key, $pem, null, ['config' => $cnf]);
        unlink($cnf);
        $this->public = openssl_pkey_get_details($key)['key'];
        config(['agt.private_key' => $pem, 'agt.certificate_number' => '999/AGT/2026', 'agt.producer_nif' => '5002653630']);

        $r = $this->postJson('/api/auth/register', ['companyName' => 'Teste AGT Lda', 'name' => 'Admin', 'email' => 'agt@teste.ao', 'password' => 'Segredo12345'])->assertStatus(201);
        $this->h = ['Authorization' => 'Bearer ' . $r->json('token')];
        $this->company = $this->getJson('/api/companies', $this->h)->json()[0]['id'];
        $this->putJson("/api/companies/{$this->company}/fiscal", ['nif' => '5400123456', 'address' => 'Rua 20, Patriota', 'city' => 'Luanda', 'ivaRegime' => 'geral',
            'exemptionCode' => 'M02', 'exemptionReason' => 'Motivo de teste'], $this->h)->assertOk();
    }

    private function emit(string $type, array $extra = []): array
    {
        return $this->postJson('/api/documents', $extra + ['docType' => $type, 'companyId' => $this->company, 'issueDate' => now('Africa/Luanda')->toDateString(), 'emit' => true,
            'newClient' => ['name' => 'Cliente Um', 'nif' => '5001234567'], 'lines' => [['description' => 'Serviço', 'qty' => 2, 'price' => 1000, 'ivaRate' => 14]]], $this->h)
            ->assertStatus(201)->json();
    }

    public function test_assinatura_segue_a_especificacao(): void
    {
        $a = Invoice::find($this->emit('FT')['id']);
        $b = Invoice::find($this->emit('FT')['id']);
        $this->assertSame(172, strlen($a->signature));
        $check = fn (Invoice $d, string $prev) => openssl_verify("{$d->issueDate->toDateString()};{$d->systemEntryDate};{$d->docNumber};2280.00;$prev",
            base64_decode($d->signature), $this->public, OPENSSL_ALGO_SHA1);
        $this->assertSame(1, $check($a, ''));            // primeiro da série: campo anterior vazio
        $this->assertSame(1, $check($b, $a->signature));  // seguinte: assinatura do anterior
        $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d$/', $a->systemEntryDate);

        $mark = $a->signature[0] . $a->signature[10] . $a->signature[20] . $a->signature[30] . '-Processado por programa validado n.º 999/AGT/2026';
        $view = $this->getJson("/api/documents/{$a->id}", $this->h)->assertOk()->json();
        $this->assertSame($mark, $view['printMark']);
        $this->assertArrayNotHasKey('signature', $view);
        $this->get(parse_url($view['link'], PHP_URL_PATH))->assertOk()->assertSee($mark);
        $checks = collect($this->getJson("/api/compliance?companyId={$this->company}", $this->h)->json('checks'))->keyBy('id');
        $this->assertSame('ok', $checks['hash']['s']);
    }

    public function test_documento_emitido_e_imutavel_e_datas_por_ordem(): void
    {
        $d = $this->emit('FT');
        $this->putJson("/api/documents/{$d['id']}", ['docType' => 'FT', 'companyId' => $this->company, 'issueDate' => now()->toDateString(), 'lines' => []], $this->h)->assertStatus(409);
        $this->deleteJson("/api/documents/{$d['id']}", [], $this->h)->assertStatus(409);
        try { Invoice::find($d['id'])->update(['grossTotal' => 1]); $this->fail('permitiu alterar'); } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertSame(409, $e->getStatusCode()); }
        $this->putJson("/api/contacts/{$d['contactId']}", ['nif' => '5009999999'], $this->h)->assertStatus(409);

        $base = ['docType' => 'FT', 'companyId' => $this->company, 'contactId' => $d['contactId'], 'emit' => true, 'lines' => [['description' => 'x', 'qty' => 1, 'price' => 1, 'ivaRate' => 14]]];
        $this->postJson('/api/documents', $base + ['issueDate' => now()->subDays(3)->toDateString(), 'serie' => (string) now()->year], $this->h)->assertStatus(422);
        $this->postJson('/api/documents', $base + ['issueDate' => now()->addDays(3)->toDateString()], $this->h)->assertStatus(422);
    }

    public function test_venda_de_financas_tambem_e_assinada_e_nao_aceita_numero_externo(): void
    {
        $r = $this->postJson('/api/invoices', ['counterparty' => 'Balcão', 'docNumber' => 'INVENTADO 1', 'companyId' => $this->company, 'dueDate' => now()->toDateString(), 'subtotal' => 100, 'ivaRate' => 14], $this->h)->assertStatus(201)->json();
        $this->assertMatchesRegularExpression('/^FT \d{4}\/0001$/', $r['docNumber']);
        $this->assertSame(172, strlen(Invoice::find($r['id'])->signature));
    }

    public function test_sem_chave_um_programa_validado_nao_emite(): void
    {
        config(['agt.private_key' => null]);
        $this->postJson('/api/documents', ['docType' => 'FT', 'companyId' => $this->company, 'issueDate' => now()->toDateString(), 'emit' => true,
            'newClient' => ['name' => 'C'], 'lines' => [['description' => 'x', 'qty' => 1, 'price' => 1, 'ivaRate' => 14]]], $this->h)->assertStatus(503);
        $this->assertSame(0, Invoice::where('draft', false)->count());
    }

    public function test_saft_com_todos_os_tipos_valida_no_xsd(): void
    {
        $ft = $this->emit('FT', ['retPct' => 6.5, 'lines' => [['description' => 'Com IVA', 'qty' => 2, 'price' => 1000, 'discPct' => 10, 'ivaRate' => 14], ['description' => 'Isento', 'qty' => 1, 'price' => 50, 'ivaRate' => 0]]]);
        // retenção não altera o total do documento, só o valor a receber
        $this->assertSame(2102.0, (float) $ft['grossTotal']);
        $this->assertLessThan(2102.0, (float) $ft['amount']);
        $this->postJson("/api/invoices/{$ft['id']}/receipts", ['amount' => 500, 'paymentMethod' => 'multicaixa'], $this->h)->assertStatus(201);
        foreach (['FR', 'FA', 'ND', 'AF', 'FG'] as $t) $this->emit($t);
        $pf = $this->emit('PF');
        $this->emit('EN', ['delivery' => ['date' => now()->toDateString()]]);
        $this->emit('GT', ['transport' => ['loadDate' => now()->toDateString(), 'from' => ['addr' => 'Armazém', 'city' => 'Luanda'], 'to' => ['addr' => 'Obra', 'city' => 'Viana']]]);
        $this->postJson("/api/documents/{$this->emit('FT')['id']}/cancel", [], $this->h)->assertOk(); // gera nota de crédito
        $this->postJson("/api/documents/{$pf['id']}/cancel", [], $this->h)->assertOk();

        $today = now('Africa/Luanda')->toDateString();
        $res = $this->get("/api/saft?companyId={$this->company}&from=" . now()->startOfYear()->toDateString() . "&to=$today", $this->h)->assertOk();
        $xml = $res->getContent();
        $this->assertSame([], Saft::validate($xml));
        $x = simplexml_load_string($xml);
        $this->assertSame('999/AGT/2026', (string) $x->Header->SoftwareValidationNumber);
        $this->assertCount(8, $x->SourceDocuments->SalesInvoices->Invoice);      // FT, FT anulada, FR, FA, ND, AF, FG, NC
        $this->assertCount(2, $x->SourceDocuments->WorkingDocuments->WorkDocument);
        $this->assertCount(1, $x->SourceDocuments->MovementOfGoods->StockMovement);
        $this->assertCount(1, $x->SourceDocuments->Payments->Payment);            // a factura-recibo não se repete nos recibos
        foreach ($x->SourceDocuments->SalesInvoices->Invoice as $i) $this->assertSame(172, strlen((string) $i->Hash));
    }

    public function test_nota_de_credito_parcial(): void
    {
        $ft = $this->emit('FT', ['lines' => [['description' => 'Serviço', 'qty' => 4, 'price' => 1000, 'ivaRate' => 14]]]);
        $line = Invoice::find($ft['id'])->lines()->first()->id;
        $credit = fn (float $q) => $this->postJson("/api/documents/{$ft['id']}/credit", ['reason' => 'Devolução parcial', 'lines' => [['lineId' => $line, 'qty' => $q]]], $this->h);

        $nc = $credit(1)->assertStatus(201)->json();
        $this->assertSame(1140.0, (float) $nc['grossTotal']);
        $this->assertSame($ft['docNumber'], $nc['refNumber']);
        $this->assertSame(1140.0, (float) Invoice::find($ft['id'])->paidAmount);
        $credit(4)->assertStatus(422);                       // só restam 3
        $this->postJson("/api/documents/{$ft['id']}/cancel", [], $this->h)->assertStatus(409); // já parcialmente rectificada
        $credit(3)->assertStatus(201);
        $this->assertNotNull(Invoice::find($ft['id'])->paidAt);
        $credit(1)->assertStatus(422);
        $this->assertTrue($this->getJson("/api/accounting/balancete?companyId={$this->company}", $this->h)->json('balanced'));

        $today = now('Africa/Luanda')->toDateString();
        $xml = $this->get("/api/saft?companyId={$this->company}&from=$today&to=$today", $this->h)->assertOk()->getContent();
        $this->assertSame([], Saft::validate($xml));
    }

    public function test_impressao_com_varias_paginas_e_recibo(): void
    {
        $lines = array_map(fn ($i) => ['description' => "Item $i", 'qty' => 1, 'price' => 100, 'ivaRate' => 14], range(1, 30));
        $ft = $this->emit('FT', ['lines' => $lines, 'taxPointDate' => now()->toDateString()]);
        $html = $this->getJson("/api/documents/{$ft['id']}/html", $this->h)->assertOk()->json('html');
        foreach (['Página 1 de 2', 'Página 2 de 2', 'A transportar', 'Transportado', 'Disponibilizado em', 'Original'] as $t) $this->assertStringContainsString($t, $html);
        $this->assertSame(1, substr_count($html, 'Total por extenso'));
        $this->assertStringContainsString('2.ª via', $this->getJson("/api/documents/{$ft['id']}/html", $this->h)->json('html'));

        $this->postJson("/api/invoices/{$ft['id']}/receipts", ['amount' => 100], $this->h)->assertStatus(201);
        $receipt = $this->getJson("/api/invoices/{$ft['id']}/receipts", $this->h)->json()[0]['id'];
        $r = $this->getJson("/api/receipts/$receipt/html", $this->h)->assertOk()->json('html');
        $this->assertStringContainsString('Emitido por programa validado n.º 999/AGT/2026', $r);
        $this->assertStringContainsString('Original', $r);
    }
}
