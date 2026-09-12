<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campos', function (Blueprint $table) {
            // Novo Campo::TIPO_REFERENCIA -- guarda o id (ou uma lista de ids,
            // se $multiplo) de ModuloConteudo de OUTRO módulo do mesmo
            // sistema, em vez de um valor solto. É o que faltava pra, por
            // exemplo, uma Classe ter uma "lista de magias iniciais" ligada
            // de verdade aos itens do módulo Magias, em vez de texto digitado
            // à mão. restrictOnDelete (não cascade): apagar o módulo
            // referenciado sem antes tirar essa referência deixaria o campo
            // "órfão" silenciosamente; preferimos barrar e avisar o criador
            // (mesmo padrão já usado em modulo_conteudo_prerequisitos).
            $table->foreignId('referencia_modulo_id')->nullable()->after('opcoes_json')
                ->constrained('modulos')->restrictOnDelete();
            $table->boolean('multiplo')->default(false)->after('referencia_modulo_id');
        });
    }

    public function down(): void
    {
        Schema::table('campos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('referencia_modulo_id');
            $table->dropColumn('multiplo');
        });
    }
};
