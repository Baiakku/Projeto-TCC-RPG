<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mesa_paredes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mesa_id')->constrained('mesas_virtuais')->cascadeOnDelete();
            // extremidades do segmento, em unidades de mundo (mesmo sistema
            // de coordenadas dos tokens e da névoa) -- floats porque encaixam
            // nos CANTOS da grade (números inteiros), mas nada impede um
            // valor livre se um dia vier de um layout sem grid.
            $table->float('x1');
            $table->float('y1');
            $table->float('x2');
            $table->float('y2');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mesa_paredes');
    }
};
