<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Canal por onde a proposta foi enviada (EMAIL ou WHATSAPP, este último enviado por uma pessoa). */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('prospects', fn (Blueprint $t) => $t->string('sentVia', 10)->nullable());
    }

    public function down(): void
    {
        Schema::table('prospects', fn (Blueprint $t) => $t->dropColumn('sentVia'));
    }
};
