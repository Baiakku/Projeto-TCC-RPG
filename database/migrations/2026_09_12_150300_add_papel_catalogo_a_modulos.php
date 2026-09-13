<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('modulos', function (Blueprint $table) {
            // Ortogonal a 'papel' -- só faz sentido em papel=catalogo.
            // Identifica qual PAPEL DENTRO DO CATÁLOGO este módulo tem
            // ('classe' concede nível via fichas_conteudos.level, 'raca'
            // é só uma escolha de traço fixo; null = catálogo genérico,
            // ex: magias, itens). Nullable e sem backfill de propósito --
            // um módulo já existente continua identificado pelo NOME
            // ('classes'/'racas', convenção antiga) até o Criador marcar
            // explicitamente; nenhuma suposição automática sobre dado que
            // já existe. Ver Modulo::ehClasse()/ehRaca() e
            // docs/decisoes-estruturais.md.
            $table->string('papel_catalogo')->nullable()->after('papel');
        });
    }

    public function down(): void
    {
        Schema::table('modulos', function (Blueprint $table) {
            $table->dropColumn('papel_catalogo');
        });
    }
};
