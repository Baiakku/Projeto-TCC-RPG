<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mesas_virtuais', function (Blueprint $table) {
            $table->string('imagem_fundo')->nullable()->after('grid_tipo');
        });
    }

    public function down(): void
    {
        Schema::table('mesas_virtuais', function (Blueprint $table) {
            $table->dropColumn('imagem_fundo');
        });
    }
};
