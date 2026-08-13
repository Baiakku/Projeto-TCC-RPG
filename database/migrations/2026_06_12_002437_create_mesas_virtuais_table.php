<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mesas_virtuais', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sessao_id')
                  ->constrained('sessoes')
                  ->onDelete('cascade')
                  ->cascadeOnUpdate();
            $table->string('nome', 100);
            $table->string('grid_tipo', 20)->default('quadrado'); // quadrado | hexagonal | sem_grid
            $table->integer('altura')->default(20);
            $table->integer('largura')->default(20);
            $table->json('config_json')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mesas_virtuais');
    }
};
