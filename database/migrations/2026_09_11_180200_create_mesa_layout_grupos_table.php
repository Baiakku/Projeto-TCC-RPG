<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mesa_layout_grupos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mesa_layout_id')->constrained('mesa_layouts')->cascadeOnDelete();
            $table->string('nome', 80);
            $table->timestamps();
        });

        Schema::create('mesa_layout_grupo_celulas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('grupo_id')->constrained('mesa_layout_grupos')->cascadeOnDelete();
            $table->integer('cel_x');
            $table->integer('cel_y');
            $table->timestamps();

            $table->unique(['grupo_id', 'cel_x', 'cel_y']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mesa_layout_grupo_celulas');
        Schema::dropIfExists('mesa_layout_grupos');
    }
};
