<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A mesa deixa de ter largura/altura fixas (um tabuleiro 0-100% de
     * tamanho definido) e passa a ser um plano sem limite, medido em
     * "células de mundo" (1 unidade = 1 célula). Isso exige duas coisas
     * antes de largura/altura sumirem:
     *
     * 1. Converter as posições existentes (percentual do tabuleiro antigo)
     *    pra a nova escala de célula, senão os tokens das mesas já criadas
     *    ficariam com posição sem sentido nenhum quando o grid virar infinito.
     * 2. Alargar pos_x/pos_y -- eram decimal(5,2), faixa de só -999.99 a
     *    999.99, insuficiente pra um plano sem limite onde a câmera pode
     *    andar bem mais longe que isso.
     */
    public function up(): void
    {
        $mesas = DB::table('mesas_virtuais')->get(['id', 'grid_tipo', 'largura', 'altura']);
        $tokensConvertidos = [];

        foreach ($mesas as $mesa) {
            $tokens = DB::table('mesa_tokens')->where('mesa_id', $mesa->id)->get(['id', 'pos_x', 'pos_y']);

            foreach ($tokens as $token) {
                // sem_grid nunca teve célula de verdade (só limitava 0-100),
                // então mantém o valor como está -- só quadrado/hexagonal
                // tinham uma escala de célula (largura/altura) pra converter.
                $novoX = $mesa->grid_tipo === 'sem_grid'
                    ? (float) $token->pos_x
                    : (float) $token->pos_x * $mesa->largura / 100;

                $novoY = $mesa->grid_tipo === 'sem_grid'
                    ? (float) $token->pos_y
                    : (float) $token->pos_y * $mesa->altura / 100;

                $tokensConvertidos[$token->id] = ['pos_x' => $novoX, 'pos_y' => $novoY];
            }
        }

        Schema::table('mesa_tokens', function (Blueprint $table) {
            $table->dropColumn(['pos_x', 'pos_y']);
        });

        Schema::table('mesa_tokens', function (Blueprint $table) {
            $table->double('pos_x')->default(0.5)->after('controlado_por_jogador_id');
            $table->double('pos_y')->default(0.5)->after('pos_x');
        });

        foreach ($tokensConvertidos as $id => $pos) {
            DB::table('mesa_tokens')->where('id', $id)->update($pos);
        }

        Schema::table('mesas_virtuais', function (Blueprint $table) {
            $table->dropColumn(['largura', 'altura']);
        });
    }

    public function down(): void
    {
        Schema::table('mesas_virtuais', function (Blueprint $table) {
            $table->integer('altura')->default(20);
            $table->integer('largura')->default(20);
        });

        Schema::table('mesa_tokens', function (Blueprint $table) {
            $table->dropColumn(['pos_x', 'pos_y']);
        });

        Schema::table('mesa_tokens', function (Blueprint $table) {
            $table->decimal('pos_x', 5, 2)->default(50)->after('controlado_por_jogador_id');
            $table->decimal('pos_y', 5, 2)->default(50)->after('pos_x');
        });
    }
};
