<?php

use App\Models\Campo;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Primeiro passo do "layout da ficha" que o usuário pediu (ver
 * docs/decisoes-estruturais.md, 2026-09-21 -- na época ficou registrado
 * como pendência, "deixando o layout visual completo pra depois"): cada
 * Campo passa a ter uma largura própria (em 12 colunas), em vez de todos
 * caírem no mesmo grid auto-fill sem controle nenhum. Não é o editor
 * visual completo (arrastar/soltar, posição livre) -- é só a parte mais
 * barata: o criador escolhe se um campo ocupa 1/4, 1/3, metade, 2/3, 3/4
 * ou a linha inteira.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campos', function (Blueprint $table) {
            $table->unsignedTinyInteger('largura')->default(Campo::LARGURA_QUARTO)->after('ordem');
        });

        // backfill: TODO campo pré-existente nasce em 1/4, sem exceção por
        // tipo -- é o que mais se aproxima do grid auto-fill antigo
        // (~180px por caixa) que valia igual pra qualquer tipo. Uma
        // primeira versão desta migration dava largura=12 (linha inteira)
        // de cara pra todo campo tipo=texto -- parecia razoável em teoria
        // ("nome"/"descrição" precisam de mais espaço), mas na prática
        // quebrou a ficha de Krigers: as 23 perícias do módulo "pericias"
        // são tipo=texto (guardam um valor livre, não um número), e
        // viraram 23 linhas inteiras empilhadas em vez do grid compacto de
        // sempre. O tipo de um campo não diz nada sobre se o VALOR dele
        // costuma ser curto ou longo -- só o Criador sabe disso, e ele já
        // pode arrastar/redimensionar cada campo na tela "Layout da
        // Ficha" (ver App\Livewire\Criador\LayoutFichaEditor) depois desta
        // migration rodar. Continua valendo só pra CAMPO NOVO, ver
        // Campo::larguraPadraoParaTipo() -- ali faz sentido sugerir mais
        // espaço pra texto, porque é uma sugestão que o Criador vê e pode
        // corrigir na hora, não uma mudança retroativa em campo que ele
        // nunca escolheu a largura pra começo de conversa.
    }

    public function down(): void
    {
        Schema::table('campos', function (Blueprint $table) {
            $table->dropColumn('largura');
        });
    }
};
