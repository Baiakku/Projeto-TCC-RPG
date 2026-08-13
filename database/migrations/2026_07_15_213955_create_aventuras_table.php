<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aventuras', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sistema_id')
                ->constrained('sistemas')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
            // Autor direto no User (não em Mestre/Criador específico): tanto um Mestre
            // quanto um Criador podem escrever e publicar uma aventura.
            $table->foreignId('autor_id')
                ->constrained('users')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
            $table->string('titulo', 150);
            $table->text('resumo')->nullable();          // texto de "contracapa"
            $table->unsignedTinyInteger('nivel_min')->nullable();
            $table->unsignedTinyInteger('nivel_max')->nullable();
            $table->string('capa')->nullable();           // caminho/URL da imagem de capa
            $table->enum('visibilidade', ['privado', 'publico'])->default('privado');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aventuras');
    }
};