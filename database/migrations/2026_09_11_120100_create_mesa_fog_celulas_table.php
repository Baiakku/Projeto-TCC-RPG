<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mesa_fog_celulas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mesa_id')->constrained('mesas_virtuais')->cascadeOnDelete();
            $table->integer('cel_x');
            $table->integer('cel_y');
            $table->timestamps();

            $table->unique(['mesa_id', 'cel_x', 'cel_y']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mesa_fog_celulas');
    }
};
