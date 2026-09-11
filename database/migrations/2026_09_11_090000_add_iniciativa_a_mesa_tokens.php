<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mesa_tokens', function (Blueprint $table) {
            $table->integer('iniciativa')->nullable()->after('tamanho');
        });
    }

    public function down(): void
    {
        Schema::table('mesa_tokens', function (Blueprint $table) {
            $table->dropColumn('iniciativa');
        });
    }
};
