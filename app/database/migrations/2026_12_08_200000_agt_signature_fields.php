<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Só acrescenta colunas. Documentos já emitidos ficam como estavam (sem systemEntryDate = esquema antigo).
return new class extends Migration {
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $t) {
            $t->string('systemEntryDate', 19)->nullable();   // AAAA-MM-DDTHH:MM:SS, hora de Luanda, tal como foi assinado
            $t->string('clientAddress', 500)->nullable();    // morada do cliente à data da emissão
        });
        Schema::table('invoice_lines', function (Blueprint $t) {
            $t->string('exemptionCode', 3)->nullable();
            $t->string('exemptionReason', 60)->nullable();
        });
        Schema::table('companies', function (Blueprint $t) {
            $t->string('city', 50)->nullable();
            $t->string('exemptionCode', 3)->nullable();
            $t->string('exemptionReason', 60)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('invoices', fn (Blueprint $t) => $t->dropColumn(['systemEntryDate', 'clientAddress']));
        Schema::table('invoice_lines', fn (Blueprint $t) => $t->dropColumn(['exemptionCode', 'exemptionReason']));
        Schema::table('companies', fn (Blueprint $t) => $t->dropColumn(['city', 'exemptionCode', 'exemptionReason']));
    }
};
