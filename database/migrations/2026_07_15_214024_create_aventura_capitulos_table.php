<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aventura_capitulos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aventura_id')
                ->constrained('aventuras')
                ->cascadeOnDelete()
                ->cascadeOnUpdate();
            $table->string('titulo');
            $table->longText('conteudo'); // texto/markdown do capítulo
            $table->unsignedInteger('ordem')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aventura_capitulos');
    }
};