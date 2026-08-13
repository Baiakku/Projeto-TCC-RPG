<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campanha_jogadores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campanha_id')
                  ->constrained('campanhas')
                  ->onDelete('cascade')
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
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campanha_jogadores');
    }
};
