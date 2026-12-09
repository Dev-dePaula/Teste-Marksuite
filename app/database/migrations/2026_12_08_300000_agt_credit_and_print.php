<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Só acrescenta colunas.
return new class extends Migration {
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $t) {
            $t->date('taxPointDate')->nullable();                  // data em que os bens/serviços foram disponibilizados
            $t->decimal('creditedAmount', 18, 2)->default(0);      // já abatido por notas de crédito parciais
        });
        Schema::table('invoice_lines', fn (Blueprint $t) => $t->unsignedBigInteger('originLineId')->nullable());
        Schema::table('receipts', fn (Blueprint $t) => $t->integer('printCount')->default(0));
    }

    public function down(): void
    {
        Schema::table('invoices', fn (Blueprint $t) => $t->dropColumn(['taxPointDate', 'creditedAmount']));
        Schema::table('invoice_lines', fn (Blueprint $t) => $t->dropColumn('originLineId'));
        Schema::table('receipts', fn (Blueprint $t) => $t->dropColumn('printCount'));
    }
};
