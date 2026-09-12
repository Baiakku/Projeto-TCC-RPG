<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campos', function (Blueprint $table) {
            // Ortogonal a 'modo' -- só faz sentido em tipo=numero de um
            // módulo papel=ficha (mesma trava de escopo do modo=orcamento).
            // true = este campo tem um "atual" (fichas_campos.valor_atual)
            // separado do "máximo" (o valor de sempre, digitado ou
            // calculado por fórmula). Ver docs/decisoes-estruturais.md.
            $table->boolean('rastreia_atual')->default(false)->after('orcamento_campo_custo_id');
        });
    }

    public function down(): void
    {
        Schema::table('campos', function (Blueprint $table) {
            $table->dropColumn('rastreia_atual');
        });
    }
};
