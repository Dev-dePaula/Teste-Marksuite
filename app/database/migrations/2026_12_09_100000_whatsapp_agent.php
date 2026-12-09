<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Agente de vendas no WhatsApp: conversas, mensagens (anti-duplicados) e campos de lead qualificado. */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('wa_sessions', function (Blueprint $t) {
            $t->id();
            $t->string('phone', 30)->unique();           // número do cliente (só dígitos, com indicativo)
            $t->boolean('handoff')->default(false);      // true = já está com uma pessoa; o agente não responde
            $t->boolean('handoffAcked')->default(false); // já confirmámos ao cliente que a equipa recebeu
            $t->json('ad')->nullable();                  // anúncio de origem (Click-to-WhatsApp)
            $t->json('history')->nullable();             // conversa com a IA (formato Gemini)
            $t->timestamp('lastInboundAt')->nullable();
            $t->timestamps();
        });
        Schema::create('wa_messages', function (Blueprint $t) {
            $t->id();
            $t->string('waId', 190)->nullable()->unique(); // id da Meta (wamid...): evita processar a mesma mensagem duas vezes
            $t->string('phone', 30)->index();
            $t->string('direction', 3);                    // in | out
            $t->string('type', 20)->default('text');
            $t->text('body')->nullable();
            $t->string('status', 20)->nullable();          // sent | failed (saídas)
            $t->string('error', 300)->nullable();
            $t->timestamps();
        });
        Schema::table('leads', function (Blueprint $t) {
            $t->string('waPhone', 30)->nullable()->index();   // número do WhatsApp da conversa
            $t->unsignedSmallInteger('score')->nullable();    // 0–100
            $t->string('scoreLevel', 10)->nullable();         // FRIO | MORNO | QUENTE
            $t->timestamp('consentAt')->nullable();           // consentimento de contacto (Lei n.º 22/11)
            $t->timestamp('handoffAt')->nullable();           // quando passou à equipa
            $t->json('profile')->nullable();                  // cargo, nº utilizadores, interesses, dor, sistema actual, urgência...
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $t) {
            $t->dropIndex(['waPhone']);
            $t->dropColumn(['waPhone', 'score', 'scoreLevel', 'consentAt', 'handoffAt', 'profile']);
        });
        Schema::dropIfExists('wa_messages');
        Schema::dropIfExists('wa_sessions');
    }
};
