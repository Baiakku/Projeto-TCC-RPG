<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campanhas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mestre_id')
                  ->constrained('mestres')
                  ->restrictOnDelete()
                  ->cascadeOnUpdate();
            $table->foreignId('sistema_id')
                  ->constrained('sistemas')
                  ->restrictOnDelete()
                  ->cascadeOnUpdate();
            $table->string('nome', 150);
            $table->text('descricao')->nullable();
            $table->string('codigo', 10)->unique();
            $table->string('status', 20)->default('ativa');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campanhas');
    }
};
