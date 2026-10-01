<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pivot N:N -- um token (de qualquer tipo: livre, criatura ou
     * personagem) pode ter várias condições "ligadas" (Envenenado,
     * Atordoado...) ao mesmo tempo, e a mesma condição do catálogo pode
     * estar em vários tokens. Não guarda nada além do vínculo -- a
     * condição é só leitura aqui (nome/descrição vêm do ModuloConteudo
     * de verdade no catálogo, ver Modulo::ehCondicao()).
     */
    public function up(): void
    {
        Schema::create('mesa_token_condicoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mesa_token_id')->constrained('mesa_tokens')->cascadeOnDelete();
            $table->foreignId('modulo_conteudo_id')->constrained('modulo_conteudos')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['mesa_token_id', 'modulo_conteudo_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mesa_token_condicoes');
    }
};
