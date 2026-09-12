<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fichas_campos', function (Blueprint $table) {
            // Só preenchido quando campos.rastreia_atual=true. Coluna
            // PRÓPRIA (não reaproveita 'valor') de propósito: pra um campo
            // fórmula+travada, 'valor' nunca é usado (sempre recalculado ao
            // vivo, ver App\Support\ResolvedorFormulaCampos) -- mas a linha
            // PRECISA existir pra guardar o atual. 'valor' continua NOT
            // NULL (não virou nullable) porque este projeto não tem
            // doctrine/dbal instalado, e Schema::table(...)->change() exige
            // esse pacote -- ver docs/decisoes-estruturais.md pelo
            // contorno (placeholder '' em Ficha::persistirValorAtual()).
            $table->text('valor_atual')->nullable()->after('valor');
        });
    }

    public function down(): void
    {
        Schema::table('fichas_campos', function (Blueprint $table) {
            $table->dropColumn('valor_atual');
        });
    }
};
