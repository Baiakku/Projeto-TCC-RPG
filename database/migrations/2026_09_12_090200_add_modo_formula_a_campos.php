<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campos', function (Blueprint $table) {
            // 'modo' é ORTOGONAL a 'tipo' -- tipo diz a FORMA do valor
            // (texto/número/lista/booleano/dado/referência), modo diz COMO
            // ele é preenchido. Hoje só existe 'livre' (o jogador digita, é
            // o comportamento de sempre -- default retrocompatível, nenhum
            // campo existente muda). 'formula' é o novo: o valor é
            // calculado a partir de outros campos (ver App\Support\
            // FormulaCampo e App\Support\ResolvedorFormulaCampos), só faz
            // sentido com tipo=numero (validado em CamposManager, não aqui).
            $table->string('modo')->default('livre')->after('tipo');

            // Só preenchido quando modo=formula. Guarda a expressão em texto
            // (ex: "piso((destreza - 10) / 2)") -- ver App\Support\
            // FormulaCampo pela gramática aceita.
            $table->text('formula')->nullable()->after('modo');

            // Só relevante quando modo=formula. true (padrão) = campo fica
            // só leitura na ficha, sempre o valor calculado. false = campo
            // continua editável normalmente (o jogador digita o que quiser,
            // como sempre foi), e o valor calculado aparece só como uma
            // sugestão ao lado -- responde ao pedido de "deixar o jogador
            // colocar o valor que quer" sem abrir mão de ter fórmula pra
            // quem preferir usar o valor calculado.
            $table->boolean('formula_travada')->default(true)->after('formula');
        });
    }

    public function down(): void
    {
        Schema::table('campos', function (Blueprint $table) {
            $table->dropColumn(['modo', 'formula', 'formula_travada']);
        });
    }
};
