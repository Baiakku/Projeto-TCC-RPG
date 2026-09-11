<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Token "criatura": referencia um item do catálogo (ModuloConteudo) do
     * sistema da campanha. atributos_json é uma CÓPIA do data_json do
     * catálogo feita no momento da criação do token -- editar aqui (ex:
     * vida atual) não muda o item original do catálogo, só essa instância
     * na mesa. modulo_conteudo_id nulo = token "livre" (comportamento
     * anterior, só nome/cor).
     */
    public function up(): void
    {
        Schema::table('mesa_tokens', function (Blueprint $table) {
            $table->foreignId('modulo_conteudo_id')
                ->nullable()
                ->after('ficha_id')
                ->constrained('modulo_conteudos')
                ->nullOnDelete();
            $table->json('atributos_json')->nullable()->after('modulo_conteudo_id');
        });
    }

    public function down(): void
    {
        Schema::table('mesa_tokens', function (Blueprint $table) {
            $table->dropConstrainedForeignId('modulo_conteudo_id');
            $table->dropColumn('atributos_json');
        });
    }
};
