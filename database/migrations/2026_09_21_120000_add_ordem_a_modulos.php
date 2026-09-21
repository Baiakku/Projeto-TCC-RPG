<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Módulo não tinha nenhuma ordem própria -- toda listagem (ficha do
     * jogador, catálogo, painel do criador) sempre exibia por `nome`
     * alfabético, sem o criador poder escolher a sequência das seções da
     * ficha (ex: Atributos antes de Combate). Mesmo padrão de `Campo.ordem`.
     */
    public function up(): void
    {
        Schema::table('modulos', function (Blueprint $table) {
            $table->unsignedInteger('ordem')->default(0)->after('nome');
        });

        // Backfill: a ordem alfabética que já era exibida até agora vira a
        // ordem inicial de cada módulo, por sistema -- ninguém vê os módulos
        // "embaralharem" só por causa desta migration; o criador reordena a
        // partir daqui se quiser outra sequência.
        DB::table('modulos')
            ->select('id', 'sistema_id')
            ->orderBy('sistema_id')
            ->orderBy('nome')
            ->get()
            ->groupBy('sistema_id')
            ->each(function ($modulosDoSistema) {
                foreach ($modulosDoSistema->values() as $i => $modulo) {
                    DB::table('modulos')->where('id', $modulo->id)->update(['ordem' => $i + 1]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('modulos', function (Blueprint $table) {
            $table->dropColumn('ordem');
        });
    }
};
