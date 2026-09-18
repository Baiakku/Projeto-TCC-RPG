<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Parede tipo "janela" -- NUNCA bloqueia linha de visão (diferente da
     * porta, que bloqueia enquanto fechada). Sem estado "aberta/fechada"
     * próprio: é sempre transparente pra visão, só visualmente distinta de
     * uma parede comum no mapa. Mutuamente exclusiva com `eh_porta` (uma
     * parede é comum, OU porta, OU janela -- nunca duas coisas ao mesmo
     * tempo, garantido pela UI que cria o segmento, não por constraint de
     * banco).
     */
    public function up(): void
    {
        Schema::table('mesa_paredes', function (Blueprint $table) {
            $table->boolean('eh_janela')->default(false)->after('aberta');
        });
    }

    public function down(): void
    {
        Schema::table('mesa_paredes', function (Blueprint $table) {
            $table->dropColumn('eh_janela');
        });
    }
};
