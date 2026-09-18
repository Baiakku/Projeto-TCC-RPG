<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Uma "estrutura" -- um pedacinho reutilizável de mapa (paredes/
     * portas/janelas relativas a uma origem (0,0)) que o mestre monta
     * numa vez, num editor em branco (ver EstruturaEditor), e depois pode
     * carimbar em qualquer ponto da mesa de qualquer sessão sua, quantas
     * vezes quiser -- diferente de MesaLayout, que troca o mapa INTEIRO
     * (fundo, grade, TODAS as paredes, salas de névoa) de uma vez só.
     */
    public function up(): void
    {
        Schema::create('estruturas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mestre_id')->constrained('mestres')->cascadeOnDelete();
            $table->string('nome', 100);
            $table->text('descricao')->nullable();
            $table->string('grid_tipo', 20)->default('quadrado'); // quadrado | hexagonal | sem_grid
            // false = só o próprio mestre vê e usa; true = aparece pra
            // qualquer mestre em "Explorar Estruturas" (mesma ideia de
            // MesaLayout::publico).
            $table->boolean('publico')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('estruturas');
    }
};
