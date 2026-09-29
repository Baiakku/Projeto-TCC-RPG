<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pedido do usuário: um módulo papel=catalogo (ex: "Raça", "Antecedente")
 * poder ser marcado como "escolha única" -- até aqui TODO catálogo deixava
 * o jogador escolher quantos itens quisesse, sem limite (correto pra
 * "Classes", que já suporta multiclasse de propósito -- ver
 * Ficha::classesAtuais() -- mas errado pra algo como raça, onde só faz
 * sentido ter uma). Só afeta módulo papel=catalogo -- ver
 * ModuloController::update() e FichaEditor::adicionarConteudo().
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('modulos', function (Blueprint $table) {
            $table->boolean('selecao_unica')->default(false)->after('visivel_para_jogador');
        });
    }

    public function down(): void
    {
        Schema::table('modulos', function (Blueprint $table) {
            $table->dropColumn('selecao_unica');
        });
    }
};
