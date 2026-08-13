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
        Schema::create('sistemas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('criador_id')
                ->constrained('criadores')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
            $table->foreignId('sistema_base_id')
                ->nullable()
                ->constrained('sistemas')
                ->nullOnDelete()
                ->cascadeOnUpdate();
            $table->string('nome', 100);
            $table->text('descricao')->nullable();
            $table->boolean('publico')->default(false);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sistemas');
    }
};
