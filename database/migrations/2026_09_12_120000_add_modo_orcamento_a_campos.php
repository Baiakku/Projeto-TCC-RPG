<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campos', function (Blueprint $table) {
            // Campo::MODO_ORCAMENTO -- terceiro valor possível de 'modo'
            // (era só 'livre'/'formula' antes, ver add_modo_formula_a_campos),
            // só faz sentido em cima de tipo=referencia + multiplo=true (o
            // jogador escolhe VÁRIOS itens de um catálogo, e o total do que
            // escolheu não pode passar de um limite de pontos).
            $table->unsignedInteger('orcamento_maximo')->nullable()->after('formula_travada');

            // Qual Campo (do módulo REFERENCIADO, não deste) guarda o custo
            // em pontos de cada item -- ex: campo "Custo" no módulo
            // Habilidades e Magias, tipo=numero, preenchido pelo Criador em
            // cada item (1 pra ativa, 2 pra passiva, etc.). restrictOnDelete
            // pelo mesmo motivo de referencia_modulo_id: apagar esse campo
            // de custo sem antes desligar o orçamento deixaria a conta
            // impossível de fazer, silenciosamente.
            $table->foreignId('orcamento_campo_custo_id')->nullable()->after('orcamento_maximo')
                ->constrained('campos')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('campos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('orcamento_campo_custo_id');
            $table->dropColumn('orcamento_maximo');
        });
    }
};
