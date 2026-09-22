<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Módulo catálogo (ex: "Criaturas") não tinha como o criador marcar
     * "isso é mais coisa de mestre, o jogador não precisa ver na ficha
     * dele" -- só existia `ativo`, que esconde de TODO MUNDO (inclusive
     * da mesa virtual do mestre). Default true preserva o comportamento
     * de todo módulo já existente (continua aparecendo na ficha).
     */
    public function up(): void
    {
        Schema::table('modulos', function (Blueprint $table) {
            $table->boolean('visivel_para_jogador')->default(true)->after('ativo');
        });
    }

    public function down(): void
    {
        Schema::table('modulos', function (Blueprint $table) {
            $table->dropColumn('visivel_para_jogador');
        });
    }
};
