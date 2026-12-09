<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Teste grátis pedido na home: o prazo de 7 dias só começa quando o cliente insere o código de teste no primeiro acesso.
        Schema::table('tenants', function (Blueprint $t) {
            $t->string('trialCodeHash', 64)->nullable();   // preenchido enquanto o teste NÃO foi activado; apagado na activação
            $t->timestamp('trialActivatedAt')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tenants', fn (Blueprint $t) => $t->dropColumn(['trialCodeHash', 'trialActivatedAt']));
    }
};
