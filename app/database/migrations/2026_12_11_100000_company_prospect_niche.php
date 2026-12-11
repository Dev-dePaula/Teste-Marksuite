<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Nicho de prospecção por empresa do grupo (aprendido pela IA ou definido por uma pessoa) + histórico das alterações. */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $t) {
            $t->string('prospectNiche', 160)->nullable();
            $t->string('prospectLocation', 160)->nullable();
            $t->string('prospectNicheSource', 10)->nullable(); // AUTO | MANUAL
            $t->timestamp('prospectNicheAt')->nullable();
        });
        Schema::create('prospect_niche_log', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenantId')->index();
            $t->unsignedBigInteger('companyId')->index();
            $t->string('oldNiche', 160)->nullable();
            $t->string('oldLocation', 160)->nullable();
            $t->string('newNiche', 160);
            $t->string('newLocation', 160);
            $t->string('source', 10);
            $t->unsignedBigInteger('userId')->nullable();
            $t->timestamp('createdAt')->nullable();
            $t->timestamp('updatedAt')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prospect_niche_log');
        Schema::table('companies', fn (Blueprint $t) => $t->dropColumn(['prospectNiche', 'prospectLocation', 'prospectNicheSource', 'prospectNicheAt']));
    }
};
