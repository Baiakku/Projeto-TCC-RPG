<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mesa_layouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mestre_id')->constrained('mestres')->cascadeOnDelete();
            $table->string('nome', 100);
            $table->text('descricao')->nullable();
            $table->string('grid_tipo', 20)->default('quadrado'); // quadrado | hexagonal | sem_grid
            $table->string('imagem_fundo')->nullable();
            $table->json('config_json')->nullable();
            // false = só o próprio mestre vê e usa; true = aparece pra
            // qualquer mestre em "Explorar Layouts" (mesma ideia do
            // Sistema::publico do Criador).
            $table->boolean('publico')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mesa_layouts');
    }
};
