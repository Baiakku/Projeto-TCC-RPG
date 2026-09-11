<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sem isso, duas requisições simultâneas (duas abas abrindo a mesma
     * sessão pela primeira vez, por exemplo) podiam cada uma criar sua
     * própria mesa_virtual pra mesma sessão -- daí qual delas era "a" mesa
     * dependia de qual query rodava por último, tokens sumindo/reaparecendo
     * dependendo de qual mesa a página carregava naquele momento.
     */
    public function up(): void
    {
        Schema::table('mesas_virtuais', function (Blueprint $table) {
            $table->unique('sessao_id');
        });
    }

    public function down(): void
    {
        Schema::table('mesas_virtuais', function (Blueprint $table) {
            $table->dropUnique(['sessao_id']);
        });
    }
};
