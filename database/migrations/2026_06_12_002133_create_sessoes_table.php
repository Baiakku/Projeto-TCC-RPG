<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sessoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campanha_id')
                  ->constrained('campanhas')
                  ->onDelete('cascade')
                  ->cascadeOnUpdate();
            $table->string('nome', 100);
            $table->string('status', 20)->default('aguardando'); // aguardando | em_andamento | encerrado
            $table->string('codigo_acesso', 10)->nullable();
            $table->timestamp('comecou_em')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessoes');
    }
};
