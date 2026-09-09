<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Recria a tabela em vez de alterar a coluna (doctrine/dbal não está
     * instalado, e a tabela ainda está vazia -- não há dado real a perder).
     * ficha_id passa a ser opcional porque a criação de fichas ainda não
     * existe no app (ver comentário em routes/web.php), e o unique constraint
     * passa a considerar só sessão+jogador, já que uma "presença" é por
     * jogador na sessão, não por ficha.
     */
    public function up(): void
    {
        Schema::dropIfExists('sessao_jogadores');

        Schema::create('sessao_jogadores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sessao_id')
                ->constrained('sessoes')
                ->cascadeOnDelete()
                ->cascadeOnUpdate();
            $table->foreignId('jogador_id')
                ->constrained('jogadores')
                ->cascadeOnDelete()
                ->cascadeOnUpdate();
            $table->foreignId('ficha_id')
                ->nullable()
                ->constrained('fichas')
                ->nullOnDelete()
                ->cascadeOnUpdate();
            $table->boolean('presente')->default(true);
            $table->timestamps();
            $table->unique(['sessao_id', 'jogador_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessao_jogadores');
    }
};
