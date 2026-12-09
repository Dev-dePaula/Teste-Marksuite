<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LegalTest extends TestCase
{
    use RefreshDatabase;

    public function test_paginas_legais_publicas_e_aceitacao_obrigatoria(): void
    {
        $this->get('/home/termos')->assertOk()->assertSee('Termos de Utilização')->assertSee('71/25');
        $this->get('/home/privacidade')->assertOk()->assertSee('Lei n.º 22/11', false);
        $this->get('/home/teste')->assertSee('name="terms"', false);
        $this->get('/home/checkout')->assertSee('name="terms"', false);

        $body = ['companyName' => 'Sem Aceite Lda', 'nif' => '5417111111', 'name' => 'Rui', 'email' => 'rui@x.test'];
        $this->postJson('/api/public/trial', $body)->assertStatus(400)->assertSee('terms:', false);
        $this->postJson('/api/public/checkout', $body + ['modules' => ['fat']])->assertStatus(400)->assertSee('terms:', false);
        $this->assertDatabaseCount('tenants', 0);

        $this->postJson('/api/public/trial', $body + ['terms' => '1'])->assertCreated();
        $this->assertDatabaseHas('tenants', ['termsVersion' => config('marksuite.terms_version')]);
    }
}
