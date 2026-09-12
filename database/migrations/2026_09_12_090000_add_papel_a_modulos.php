<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('modulos', function (Blueprint $table) {
            // 'catalogo' (padrão, comportamento de sempre -- uma lista de itens
            // que o jogador escolhe, tipo classes/raças/magias/itens) ou
            // 'ficha' (os campos deste módulo aparecem direto na ficha de
            // qualquer personagem do sistema, tipo Força/Vida/CA). Default
            // 'catalogo' preserva o comportamento de todo módulo já existente.
            $table->string('papel', 20)->default('catalogo')->after('nome');
        });
    }

    public function down(): void
    {
        Schema::table('modulos', function (Blueprint $table) {
            $table->dropColumn('papel');
        });
    }
};
