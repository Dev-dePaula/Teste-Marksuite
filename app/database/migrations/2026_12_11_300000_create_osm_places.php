<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Locais do OpenStreetMap importados (dados públicos, partilhados por todas as contas; não pertencem a nenhum tenant). */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('osm_places', function (Blueprint $t) {
            $t->id();
            $t->string('osmKey', 40);                  // node/123
            $t->string('citySlug', 60)->index();     // luanda
            $t->string('groupKey', 30)->index();     // saude
            $t->string('name', 160);
            $t->string('website', 255)->nullable();
            $t->string('phone', 60)->nullable();
            $t->string('email', 255)->nullable();
            $t->string('city', 120)->nullable();
            $t->timestamp('importedAt')->nullable();
            $t->unique(['osmKey', 'groupKey']);
            $t->index(['citySlug', 'groupKey']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('osm_places');
    }
};
