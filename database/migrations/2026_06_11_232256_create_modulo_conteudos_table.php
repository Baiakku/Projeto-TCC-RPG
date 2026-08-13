<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('modulo_conteudos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('modulo_id')
                ->constrained('modulos')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
            $table->foreignId('criador_id')
                ->constrained('criadores')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
            $table->foreignId('prerequisito_id')->nullable()
                ->constrained('modulo_conteudos')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
            $table->string('nome');
            $table->text('descricao')->nullable();
            $table->enum('visibilidade', ['privado', 'campanha', 'publico'])->default('privado');
            $table->json('data_json')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('modulo_conteudos');
    }
};