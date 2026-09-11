<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mesa_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mesa_id')
                ->constrained('mesas_virtuais')
                ->cascadeOnDelete()
                ->cascadeOnUpdate();
            $table->string('nome', 100);
            $table->string('cor', 7)->default('#C9A84C');
            $table->foreignId('ficha_id')
                ->nullable()
                ->constrained('fichas')
                ->nullOnDelete()
                ->cascadeOnUpdate();
            // null = só o mestre move (NPCs, monstros); preenchido = o próprio
            // jogador também pode mover esse token.
            $table->foreignId('controlado_por_jogador_id')
                ->nullable()
                ->constrained('jogadores')
                ->nullOnDelete()
                ->cascadeOnUpdate();
            // posição em percentual (0-100) do tabuleiro, não em pixels --
            // assim funciona independente do tamanho de tela de quem olha.
            $table->decimal('pos_x', 5, 2)->default(50);
            $table->decimal('pos_y', 5, 2)->default(50);
            $table->boolean('visivel')->default(true);
            $table->unsignedInteger('ordem')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mesa_tokens');
    }
};
