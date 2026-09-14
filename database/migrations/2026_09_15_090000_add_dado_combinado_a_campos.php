<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campos', function (Blueprint $table) {
            // Só faz sentido em cima de tipo=dado, num módulo papel=ficha --
            // ao rolar esse campo pelo token "personagem" da mesa virtual
            // (MesaVirtualBoard::rolarValorFichaToken()), soma o valor do
            // campo vinculado ao invés de rolar só este sozinho (ex: um
            // "teste" que sempre soma 1 dado de Atributo + 1 dado de
            // Perícia, ver docs/decisoes-estruturais.md). nullOnDelete
            // (não restrictOnDelete como orcamento_campo_custo_id) --
            // deliberado: excluir o campo vinculado não deveria travar a
            // exclusão dele, só deixa este campo rolável sozinho depois.
            $table->foreignId('dado_combinado_id')->nullable()->after('quantificavel')
                ->constrained('campos')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('campos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('dado_combinado_id');
        });
    }
};
