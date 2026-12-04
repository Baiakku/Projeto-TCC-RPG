<?php

use App\Models\Modulo;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A migration add_layout_a_modulos -> backfill_layout_catalogo_a_modulos já
 * tinha corrigido isso uma vez, mas ModuloController::store() nunca foi
 * atualizado junto: todo módulo papel=catalogo criado DEPOIS daquele
 * backfill nasceu com layout_x=layout_y=0 (puro default da coluna) de novo,
 * já que store() só calculava layout_y para papel=ficha. Resultado: hoje
 * todo módulo catálogo de todo sistema está empilhado em (0,0), se
 * sobrepondo na ficha do jogador. store() já foi corrigido (agora soma
 * TODOS os módulos do sistema, não só papel=ficha); esta migration refaz o
 * mesmo backfill de antes pra consertar os dados que já nasceram quebrados
 * com o bug.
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
        // backfill puro, sem estado anterior que valha restaurar (ver
        // mesma observação na migration de backfill original).
    }
};
