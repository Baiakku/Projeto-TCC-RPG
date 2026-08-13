<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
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
                ->constrained('fichas')
                ->cascadeOnDelete()
                ->cascadeOnUpdate();
            $table->boolean('presente')->default(true);
            $table->timestamps();
            $table->unique(['sessao_id', 'jogador_id', 'ficha_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sessao_jogadores');
    }
};
