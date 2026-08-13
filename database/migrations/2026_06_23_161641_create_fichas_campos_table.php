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
        Schema::create('fichas_campos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ficha_id')
                ->constrained('fichas')
                ->cascadeOnDelete()
                ->cascadeOnUpdate();
            $table->foreignId('campo_id')
                ->constrained('campos')
                ->cascadeOnDelete()
                ->cascadeOnUpdate();
            $table->text('valor');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('fichas_campos');
    }
};
