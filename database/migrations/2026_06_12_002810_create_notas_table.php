<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('autor_id')
                  ->constrained('users')
                  ->restrictOnDelete()
                  ->cascadeOnUpdate();
            $table->foreignId('campanha_id')
                  ->nullable()
                  ->constrained('campanhas')
                  ->nullOnDelete()
                  ->cascadeOnUpdate();
            $table->foreignId('parent_id')
                  ->nullable()
                  ->constrained('notas')
                  ->nullOnDelete()
                  ->cascadeOnUpdate();
            $table->nullableMorphs('entidade');
            $table->enum('contexto', ['pessoal','mestre','jogador','criador',]);
            $table->string('titulo', 150);
            $table->text('conteudo');
            $table->string('tipo', 150)->default('geral');
            $table->string('cor', 7)->default('#C9A84C');
            $table->boolean('favorita')->default(false);
            $table->boolean('fixada')->default(false);
            $table->boolean('arquivada')->default(false);
            $table->enum('visibilidade', ['privada', 'jogadores', 'mestre', 'publico'])->default('privada');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notas');
    }
};
