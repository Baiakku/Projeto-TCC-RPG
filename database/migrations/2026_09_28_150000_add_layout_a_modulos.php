<?php

use App\Models\Campo;
use App\Models\Modulo;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Terceiro passo do "layout da ficha": depois de campo ganhar posição/
 * tamanho dentro do SEU módulo (largura/posicao_x/posicao_y/altura), agora
 * é o MÓDULO que ganha posição/tamanho na FICHA -- pedido do usuário pra
 * poder colocar, por exemplo, "Perícias" do lado de "Atributos" e mais
 * comprida (alta) do que larga. Mesmo grid de 12 colunas e mesma unidade
 * de altura (cellHeight 70px) já usada pro grid de campos -- um módulo
 * "1 linha mais alto" aqui vale visualmente o mesmo que 1 linha de campo,
 * mantém só uma unidade mental pra tela inteira.
 *
 * Só usado por módulo papel=ficha -- é ali que faz sentido colocar seções
 * lado a lado (Atributos/Perícias/Combate são todas "grids de campo"
 * intercambiáveis). Módulo papel=catalogo continua empilhado com as setas
 * de reordenar (é um seletor de item, não um grid de campo -- não tem
 * "conteúdo interno" pra rearranjar largura/altura mudasse alguma coisa) --
 * ganha as mesmas colunas só por uniformidade de schema, mas ficam no
 * valor padrão e a tela não deixa editar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('modulos', function (Blueprint $table) {
            $table->unsignedTinyInteger('layout_x')->default(0)->after('ordem');
            $table->unsignedInteger('layout_y')->default(0)->after('layout_x');
            $table->unsignedTinyInteger('layout_largura')->default(12)->after('layout_y');
            $table->unsignedInteger('layout_altura')->default(3)->after('layout_largura');
        });

        // backfill: reproduz o empilhamento vertical de largura inteira que
        // já existia (um módulo embaixo do outro, na ordem de `ordem`) --
        // ponto de partida idêntico ao visual de antes, o Criador rearranja
        // dali em diante. Altura de cada módulo ficha = o tanto que os
        // campos dele já ocupam (mesma unidade, cellHeight 70) + 1 linha
        // pro cabeçalho/título da seção.
        DB::table('sistemas')->pluck('id')->each(function (int $sistemaId) {
            $y = 0;

            Modulo::where('sistema_id', $sistemaId)
                ->where('papel', Modulo::PAPEL_FICHA)
                ->orderBy('ordem')
                ->get(['id'])
                ->each(function (Modulo $modulo) use (&$y) {
                    $alturaConteudo = (int) Campo::where('modulo_id', $modulo->id)
                        ->selectRaw('MAX(posicao_y + altura) as m')
                        ->value('m');

                    $altura = max(2, $alturaConteudo + 1); // +1 = linha do cabeçalho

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
        Schema::table('modulos', function (Blueprint $table) {
            $table->dropColumn(['layout_x', 'layout_y', 'layout_largura', 'layout_altura']);
        });
    }
};
