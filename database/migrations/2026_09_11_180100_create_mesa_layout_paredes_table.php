<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mesa_layout_paredes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mesa_layout_id')->constrained('mesa_layouts')->cascadeOnDelete();
            $table->float('x1');
            $table->float('y1');
            $table->float('x2');
            $table->float('y2');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mesa_layout_paredes');
    }
};
