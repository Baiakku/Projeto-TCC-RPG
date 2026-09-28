<?php

use App\Models\Modulo;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Segundo passo do "layout da ficha" pedido pelo usuário -- depois da
 * largura por campo (2026-09-25, mais cedo hoje), usuário confirmou que
 * queria ir direto pro editor visual completo (arrastar/soltar, já
 * registrado como possibilidade em aberto na rodada anterior). `largura`
 * continua sendo a largura (colunas de 12) -- somam-se aqui `posicao_x`/
 * `posicao_y` (onde o campo começa no grid) e `altura` (quantas linhas
 * ocupa, pra um campo poder ficar mais alto que os outros, não só mais
 * largo -- ex: uma "Perícias" de texto livre ocupando 2 linhas).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campos', function (Blueprint $table) {
            $table->unsignedTinyInteger('posicao_x')->default(0)->after('largura');
            $table->unsignedInteger('posicao_y')->default(0)->after('posicao_x');
            $table->unsignedTinyInteger('altura')->default(1)->after('posicao_y');
        });

        // backfill: reproduz o fluxo visual que já existia (esquerda pra
        // direita, quebrando linha quando não cabe mais) como ponto de
        // partida do editor livre -- assim ninguém abre o editor e vê os
        // campos embaralhados ou empilhados um em cima do outro.
        //
        // rastreia_atual (ex: "Pontos de Vida") renderiza um bloco "Atual/
        // Máximo" ABAIXO do input normal (ver _campo-input-ficha.blade.php)
        // -- precisa de 2 linhas de altura, não 1, senão o conteúdo dele
        // vaza visualmente por cima da linha seguinte (bug real, achado
        // testando num browser de verdade antes de aplicar isto ao vivo).
        // $alturaLinhaAtual rastreia a MAIOR altura entre os campos já
        // colocados na linha corrente, pra quebrar de linha pulando o
        // suficiente e não sobrepor um campo mais alto com o de baixo.
        Modulo::where('papel', 'ficha')->get(['id'])->each(function (Modulo $modulo) {
            $x = 0;
            $y = 0;
            $alturaLinhaAtual = 1;

            DB::table('campos')->where('modulo_id', $modulo->id)->orderBy('ordem')->get(['id', 'largura', 'rastreia_atual'])
                ->each(function (object $campo) use (&$x, &$y, &$alturaLinhaAtual) {
                    $largura = min(12, max(1, $campo->largura));
                    $altura = $campo->rastreia_atual ? 2 : 1;

                    if ($x + $largura > 12) {
                        $x = 0;
                        $y += $alturaLinhaAtual;
                        $alturaLinhaAtual = 1;
                    }

                    DB::table('campos')->where('id', $campo->id)->update(['posicao_x' => $x, 'posicao_y' => $y, 'altura' => $altura]);

                    $x += $largura;
                    $alturaLinhaAtual = max($alturaLinhaAtual, $altura);
                });
        });
    }

    public function down(): void
    {
        Schema::table('campos', function (Blueprint $table) {
            $table->dropColumn(['posicao_x', 'posicao_y', 'altura']);
        });
    }
};
