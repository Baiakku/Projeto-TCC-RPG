<?php

use App\Models\Modulo;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Módulo papel=catalogo ganhou as colunas layout_x/y/largura/altura junto
 * com papel=ficha (add_layout_a_modulos.php, mais cedo hoje), mas só
 * papel=ficha foi de fato backfilled naquela hora -- decisão daquele
 * momento (só módulo ficha entrava no grid livre; catálogo continuava só
 * reordenável por setas). Usuário pediu pra também poder arrastar/
 * redimensionar os módulos catálogo agora ("faça poder alterar os outros
 * módulos") -- sem este backfill, todo módulo catálogo estaria empilhado
 * em layout_x=0/layout_y=0 (o default puro da coluna), sobrepondo uns aos
 * outros assim que aparecessem no mesmo grid livre dos módulos ficha.
 *
 * Empilha cada módulo catálogo (largura inteira, uma linha embaixo da
 * outra, na ordem de `ordem`) começando logo ABAIXO de onde os módulos
 * ficha daquele sistema já terminam -- mesmo ponto de partida visual que
 * a tela já tinha antes desta mudança (ficha primeiro, catálogo depois).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('sistemas')->pluck('id')->each(function (int $sistemaId) {
            $y = (int) (DB::table('modulos')->where('sistema_id', $sistemaId)
                ->where('papel', Modulo::PAPEL_FICHA)
                ->selectRaw('MAX(layout_y + layout_altura) as m')
                ->value('m') ?? 0);

            Modulo::where('sistema_id', $sistemaId)
                ->where('papel', Modulo::PAPEL_CATALOGO)
                ->orderBy('ordem')
                ->get(['id', 'layout_altura'])
                ->each(function (Modulo $modulo) use (&$y) {
                    $altura = max(2, $modulo->layout_altura);

                    DB::table('modulos')->where('id', $modulo->id)->update([
                        'layout_x' => 0,
                        'layout_y' => $y,
                        'layout_largura' => 12,
                        'layout_altura' => $altura,
                    ]);

                    $y += $altura;
                });
        });
    }

    public function down(): void
    {
        // backfill puro (não cria/remove coluna nenhuma) -- não existe um
        // "estado anterior" que valha a pena restaurar, o que tinha antes
        // era só o default cru da coluna (tudo sobreposto em 0,0).
    }
};
