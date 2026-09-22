<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Módulo catálogo (ex: "habilidades") sempre listava os itens pra quem
     * escolhe (jogador na ficha, mestre na mesa virtual) em ordem
     * alfabética, sem jeito nenhum do criador escolher outra ordem (ex:
     * por "Nível"). `nullOnDelete()` de propósito, não `restrict` -- ao
     * contrário de referencia_modulo_id/orcamento_campo_custo_id/
     * dado_combinado_id (Campo.php), perder este Campo não deixa nada
     * quebrado: o módulo só volta a ordenar por nome, o padrão de sempre.
     */
    public function up(): void
    {
        Schema::table('modulos', function (Blueprint $table) {
            $table->foreignId('ordenar_conteudo_por_campo_id')->nullable()->after('visivel_para_jogador')
                ->constrained('campos')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('modulos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ordenar_conteudo_por_campo_id');
        });
    }
};
