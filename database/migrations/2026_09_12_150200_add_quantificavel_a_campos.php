<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campos', function (Blueprint $table) {
            // Só faz sentido em tipo=referencia + multiplo=true, num módulo
            // papel=ficha (mesmo escopo de modo=orcamento, com quem é
            // mutuamente exclusivo nesta rodada -- ver docs/decisoes-
            // estruturais.md) -- muda o FORMATO salvo em fichas_campos.valor
            // de "lista de ids" ([3,7,9]) pra "mapa id => quantidade"
            // ({"3":2,"7":1}).
            $table->boolean('quantificavel')->default(false)->after('rastreia_atual');
        });
    }

    public function down(): void
    {
        Schema::table('campos', function (Blueprint $table) {
            $table->dropColumn('quantificavel');
        });
    }
};
