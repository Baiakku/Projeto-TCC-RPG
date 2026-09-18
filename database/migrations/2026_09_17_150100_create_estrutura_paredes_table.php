<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Segmento de parede/porta/janela de uma Estrutura, em coordenadas
     * RELATIVAS à origem (0,0) da estrutura -- quando ela é carimbada
     * numa mesa de verdade (ver MesaVirtualBoard::posicionarEstrutura()),
     * cada (x1,y1,x2,y2) é somado ao ponto clicado. Sem `aberta` (existe
     * em mesa_paredes) -- uma porta recém-carimbada sempre nasce fechada,
     * esse estado é de jogo em andamento, não faz parte do molde salvo.
     */
    public function up(): void
    {
        Schema::create('estrutura_paredes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('estrutura_id')->constrained('estruturas')->cascadeOnDelete();
            $table->float('x1');
            $table->float('y1');
            $table->float('x2');
            $table->float('y2');
            $table->boolean('eh_porta')->default(false);
            $table->boolean('eh_janela')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('estrutura_paredes');
    }
};
