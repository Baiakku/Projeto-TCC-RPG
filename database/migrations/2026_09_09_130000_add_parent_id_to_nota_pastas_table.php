<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nota_pastas', function (Blueprint $table) {
            $table->foreignId('parent_id')
                  ->nullable()
                  ->after('autor_id')
                  ->constrained('nota_pastas')
                  ->nullOnDelete()
                  ->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::table('nota_pastas', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_id');
        });
    }
};
