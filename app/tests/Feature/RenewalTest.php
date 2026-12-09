<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Services\RenewalNotices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RenewalTest extends TestCase
{
    use RefreshDatabase;

    private function mails(): int { return count($this->app['mailer']->getSymfonyTransport()->messages()); }

    public function test_pagamento_gera_validade_mensal_fatura_pdf_e_emails(): void
    {
        config(['marksuite.default_modules' => []]);
        Storage::fake('local');
        $this->artisan('superadmin:create', ['email' => 'dono@marksuite.test', '--password' => 'SenhaForte2026x'])->assertSuccessful();
        DB::table('platform_settings')->insert([['key' => 'iban', 'value' => 'AO06004000001234567890123'], ['key' => 'issuer_name', 'value' => 'MarkSuite Lda'], ['key' => 'issuer_nif', 'value' => '5000000000']]);
        DB::table('module_prices')->insert(['module' => 'fat', 'price' => 25000]);
        $reg = $this->postJson('/api/auth/register', ['companyName' => 'Cliente Lda', 'name' => 'Ana', 'email' => 'ana@c.test', 'password' => 'Segura12345x'])->assertCreated();
        $h = ['Authorization' => 'Bearer ' . $reg->json('token'), 'Accept' => 'application/json'];
        $body = ['modules' => ['fat'], 'billName' => 'Cliente Lda', 'billNif' => '5417000000', 'billEmail' => 'fatura@c.test'];

        $o = $this->postJson('/api/store/orders', $body, $h)->assertCreated();
        $before = $this->mails();
        $this->post('/api/store/orders/' . $o->json('id') . '/proof', ['file' => UploadedFile::fake()->create('c.pdf', 50, 'application/pdf')], $h)->assertOk();
        $this->assertSame($before + 1, $this->mails(), 'aviso ao dono quando chega o comprovativo');

        $this->post('/superadmin/login', ['email' => 'dono@marksuite.test', 'password' => 'SenhaForte2026x']);
        $this->post('/superadmin/encomendas/' . $o->json('id'), ['action' => 'confirm'])->assertRedirect();
        $this->assertSame($before + 2, $this->mails(), 'comprovativo de pagamento enviado ao cliente');

        $t = Tenant::first();
        $this->assertTrue($t->modulesExpiry['fat'] >= now()->addMonth()->subMinute()->toDateTimeString());
        $row = DB::table('module_orders')->first();
        $this->assertMatchesRegularExpression('/^CP \d{4}\/00001$/', $row->invoiceNumber);

        $this->app['auth']->forgetGuards();
        $pdf = $this->get('/api/store/orders/' . $row->id . '/invoice', $h)->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->get('/superadmin/encomendas/' . $row->id . '/fatura')->assertOk();

        // dentro da janela de 30 dias já se pode renovar; a validade soma-se
        $this->app['auth']->forgetGuards();
        $t->update(['modulesExpiry' => ['fat' => now()->addDays(10)->toDateTimeString()]]);
        $r = $this->postJson('/api/store/orders', $body, $h)->assertCreated();
        $this->post('/superadmin/encomendas/' . $r->json('id'), ['action' => 'confirm'])->assertRedirect();
        $this->assertGreaterThan(now()->addDays(38)->toDateTimeString(), Tenant::first()->modulesExpiry['fat']);
        $this->assertSame('CP ' . now()->year . '/00002', DB::table('module_orders')->where('id', $r->json('id'))->value('invoiceNumber'));
    }

    public function test_modulo_expirado_bloqueia_e_avisos_saem_uma_so_vez(): void
    {
        config(['marksuite.default_modules' => []]);
        $reg = $this->postJson('/api/auth/register', ['companyName' => 'Cliente Lda', 'name' => 'Ana', 'email' => 'ana@c.test', 'password' => 'Segura12345x'])->assertCreated();
        $h = ['Authorization' => 'Bearer ' . $reg->json('token')];
        $t = Tenant::first();
        $t->update(['modules' => ['fat'], 'modulesExpiry' => ['fat' => now()->addDays(3)->toDateTimeString()]]);
        $this->getJson('/api/documents', $h)->assertOk();

        $a = $this->mails();
        $this->assertSame(1, RenewalNotices::run()['enviados']);
        $this->assertSame(0, RenewalNotices::run()['enviados']); // não repete
        $this->assertSame($a + 1, $this->mails());

        // passou a validade: módulo some e a API bloqueia sozinha
        $this->app['auth']->forgetGuards();
        $t->update(['modulesExpiry' => ['fat' => now()->subMinute()->toDateTimeString()]]);
        $this->assertNotContains('fat', $this->getJson('/api/auth/me', $h)->json('tenant.modules'));
        $this->postJson('/api/documents', [], $h)->assertStatus(403)->assertJson(['code' => 'MODULE_LOCKED']);
        $this->assertSame(1, RenewalNotices::run()['enviados']); // aviso "expirou"
    }
}
