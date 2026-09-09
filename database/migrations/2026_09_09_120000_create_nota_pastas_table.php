<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nota_pastas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('autor_id')
                  ->constrained('users')
                  ->cascadeOnDelete()
                  ->cascadeOnUpdate();
            $table->string('nome', 100);
            $table->string('cor', 7)->default('#C9A84C');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nota_pastas');
    }
};
