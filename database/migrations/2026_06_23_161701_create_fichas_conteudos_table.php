<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // O que o jogador escolheu do catálogo: classe, raça, magias...
        Schema::create('fichas_conteudos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ficha_id')
                  ->constrained('fichas')
                  ->onDelete('cascade')
                  ->cascadeOnUpdate();
            $table->foreignId('modulo_conteudo_id')
                  ->constrained('modulo_conteudos')
                  ->cascadeOnDelete()
                  ->cascadeOnUpdate();
            $table->integer('level')->nullable()->default(1);
            $table->json('extra_data_json')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fichas_conteudos');
    }
};
