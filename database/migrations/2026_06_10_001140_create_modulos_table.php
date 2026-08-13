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
        Schema::create('modulos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sistema_id')
                ->constrained('sistemas')
                ->onDelete('cascade')
                ->cascadeOnUpdate();
            $table->string('nome', 80);  // 'classes' | 'racas' | 'magias' | 'itens' | 'condicoes'
            $table->boolean('ativo')->default(true);
            $table->json('config_json')->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('modulos');
    }
};
