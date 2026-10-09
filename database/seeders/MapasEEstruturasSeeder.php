<?php

namespace Database\Seeders;

use App\Models\Estrutura;
use App\Models\EstruturaParede;
use App\Models\Mestre;
use App\Models\MesaLayout;
use App\Models\MesaLayoutGrupo;
use App\Models\MesaLayoutGrupoCelula;
use App\Models\MesaLayoutParede;
use Illuminate\Support\Collection;

/**
 * Exemplos de Estrutura (pedaço de mapa reutilizável, carimbado num
 * ponto da Mesa Virtual) e MesaLayout (mapa salvo inteiro, carregado
 * substituindo grade/paredes/névoa da mesa) -- só dados de demonstração
 * pro painel "Minhas Estruturas"/"Explorar Estruturas" e "Meus
 * Layouts"/"Explorar Layouts" não ficarem vazios num banco recém-
 * semeado. Ver docs/decisoes-estruturais.md, 2026-10-09.
 *
 * Coordenadas em unidades de mundo (1 = 1 célula), perto da origem --
 * mesma convenção da Mesa Virtual ao vivo (MesaParede), pra aparecer
 * inteiro na tela sem precisar afastar o zoom ou arrastar a câmera.
 *
 * EstruturaParede só tem eh_porta/eh_janela (nunca "aberta" -- isso é
 * estado de jogo, não do molde salvo). MesaLayoutParede não tem
 * nenhum dos dois -- parede de layout é sempre segmento liso; vira
 * App\Models\MesaParede comum ao ser carregada numa mesa de verdade.
 */
class MapasEEstruturasSeeder
{
    /**
     * @param  Mestre  $mestre  dono de parte dos exemplos (aparecem em
     *                          "Minhas Estruturas"/"Meus Layouts" pra
     *                          quem loga como esse mestre)
     * @param  Collection<int, Mestre>  $mestresExtras  donos do resto
     *                          (aparecem em "Comunidade" pro $mestre acima)
     */
    public function seed(Mestre $mestre, Collection $mestresExtras): void
    {
        $this->seedEstruturas($mestre, $mestresExtras);
        $this->seedLayouts($mestre, $mestresExtras);
    }

    private function seedEstruturas(Mestre $mestre, Collection $mestresExtras): void
    {
        // Quarto 4x4 com uma porta no meio da parede de baixo -- o
        // exemplo mais simples de "sala fechada com uma entrada".
        $quarto = Estrutura::create([
            'mestre_id' => $mestre->id,
            'nome' => 'Quarto Simples',
            'descricao' => 'Uma sala quadrada 4x4 com uma porta na parede de baixo -- o molde mais básico pra começar um dungeon.',
            'grid_tipo' => 'quadrado',
            'publico' => true,
        ]);
        $this->paredesRetangulo($quarto, 0, 0, 4, 4, portaNaParede: 'baixo');

        // Cela pequena 2x2, só pro próprio mestre de teste (privada) --
        // mostra que "Minhas Estruturas" pode ter item que não aparece
        // na Comunidade de ninguém.
        $cela = Estrutura::create([
            'mestre_id' => $mestre->id,
            'nome' => 'Cela de Masmorra',
            'descricao' => 'Uma cela minúscula 2x2, só com uma porta -- pra enfileirar várias lado a lado num corredor de prisão.',
            'grid_tipo' => 'quadrado',
            'publico' => false,
        ]);
        $this->paredesRetangulo($cela, 0, 0, 2, 2, portaNaParede: 'baixo');

        // Corredor reto de 6 unidades com uma porta cruzando no meio --
        // exemplo de "porta bloqueando passagem" em vez de porta numa sala.
        $corredor = Estrutura::create([
            'mestre_id' => $mestresExtras[0]->id,
            'nome' => 'Corredor com Porta',
            'descricao' => 'Um corredor reto de 6 células com uma porta cruzando no meio do caminho.',
            'grid_tipo' => 'quadrado',
            'publico' => true,
        ]);
        EstruturaParede::create(['estrutura_id' => $corredor->id, 'x1' => 0, 'y1' => 0, 'x2' => 6, 'y2' => 0]);
        EstruturaParede::create(['estrutura_id' => $corredor->id, 'x1' => 0, 'y1' => 2, 'x2' => 6, 'y2' => 2]);
        EstruturaParede::create(['estrutura_id' => $corredor->id, 'x1' => 3, 'y1' => 0, 'x2' => 3, 'y2' => 2, 'eh_porta' => true]);

        // Casa 5x5 com porta e uma janela -- mostra os 2 tipos de
        // abertura (janela nunca bloqueia visão, diferente de porta).
        $casa = Estrutura::create([
            'mestre_id' => $mestresExtras[1]->id,
            'nome' => 'Casa Pequena com Janela',
            'descricao' => 'Uma casa 5x5 com porta de entrada e uma janela na parede lateral.',
            'grid_tipo' => 'quadrado',
            'publico' => true,
        ]);
        EstruturaParede::create(['estrutura_id' => $casa->id, 'x1' => 0, 'y1' => 0, 'x2' => 5, 'y2' => 0]);
        EstruturaParede::create(['estrutura_id' => $casa->id, 'x1' => 5, 'y1' => 0, 'x2' => 5, 'y2' => 5]);
        EstruturaParede::create(['estrutura_id' => $casa->id, 'x1' => 0, 'y1' => 5, 'x2' => 1, 'y2' => 5]);
        EstruturaParede::create(['estrutura_id' => $casa->id, 'x1' => 1, 'y1' => 5, 'x2' => 2, 'y2' => 5, 'eh_porta' => true]);
        EstruturaParede::create(['estrutura_id' => $casa->id, 'x1' => 2, 'y1' => 5, 'x2' => 5, 'y2' => 5]);
        EstruturaParede::create(['estrutura_id' => $casa->id, 'x1' => 0, 'y1' => 5, 'x2' => 0, 'y2' => 3]);
        EstruturaParede::create(['estrutura_id' => $casa->id, 'x1' => 0, 'y1' => 3, 'x2' => 0, 'y2' => 1.5, 'eh_janela' => true]);
        EstruturaParede::create(['estrutura_id' => $casa->id, 'x1' => 0, 'y1' => 1.5, 'x2' => 0, 'y2' => 0]);
    }

    private function seedLayouts(Mestre $mestre, Collection $mestresExtras): void
    {
        // Taverna com salão principal + cozinha nos fundos, separados
        // por uma porta -- layout "pronto pra jogar" com grupo de névoa
        // já marcando o salão como área normalmente revelada de cara.
        $taverna = MesaLayout::create([
            'mestre_id' => $mestre->id,
            'nome' => 'Taverna do Javali Dourado',
            'descricao' => 'Salão principal com mesas e uma cozinha nos fundos, separados por uma porta.',
            'grid_tipo' => 'quadrado',
            'publico' => true,
        ]);
        $this->paredesRetangulo($taverna, 0, 0, 10, 8);
        MesaLayoutParede::create(['mesa_layout_id' => $taverna->id, 'x1' => 6, 'y1' => 0, 'x2' => 6, 'y2' => 3]);
        MesaLayoutParede::create(['mesa_layout_id' => $taverna->id, 'x1' => 6, 'y1' => 4, 'x2' => 6, 'y2' => 8]);
        $salao = MesaLayoutGrupo::create(['mesa_layout_id' => $taverna->id, 'nome' => 'Salão Principal']);
        $this->celulasRetangulo($salao, 1, 1, 4, 6);

        // Duas salas conectadas por uma porta -- início clássico de
        // dungeon, sem névoa pré-revelada (mestre descobre aos poucos).
        $masmorra = MesaLayout::create([
            'mestre_id' => $mestresExtras[0]->id,
            'nome' => 'Masmorra Inicial',
            'descricao' => 'Duas salas conectadas por uma porta -- ponto de partida clássico pra uma masmorra.',
            'grid_tipo' => 'quadrado',
            'publico' => true,
        ]);
        MesaLayoutParede::create(['mesa_layout_id' => $masmorra->id, 'x1' => 0, 'y1' => 0, 'x2' => 4, 'y2' => 0]);
        MesaLayoutParede::create(['mesa_layout_id' => $masmorra->id, 'x1' => 0, 'y1' => 0, 'x2' => 0, 'y2' => 4]);
        MesaLayoutParede::create(['mesa_layout_id' => $masmorra->id, 'x1' => 0, 'y1' => 4, 'x2' => 4, 'y2' => 4]);
        MesaLayoutParede::create(['mesa_layout_id' => $masmorra->id, 'x1' => 4, 'y1' => 0, 'x2' => 4, 'y2' => 1.5]);
        MesaLayoutParede::create(['mesa_layout_id' => $masmorra->id, 'x1' => 4, 'y1' => 2.5, 'x2' => 4, 'y2' => 4]);
        MesaLayoutParede::create(['mesa_layout_id' => $masmorra->id, 'x1' => 4, 'y1' => 0, 'x2' => 8, 'y2' => 0]);
        MesaLayoutParede::create(['mesa_layout_id' => $masmorra->id, 'x1' => 8, 'y1' => 0, 'x2' => 8, 'y2' => 4]);
        MesaLayoutParede::create(['mesa_layout_id' => $masmorra->id, 'x1' => 4, 'y1' => 4, 'x2' => 8, 'y2' => 4]);

        // Clareira ao ar livre, grade hexagonal e sem parede nenhuma --
        // mostra que um layout também serve pra área aberta/natureza,
        // não só interior de prédio. Grupo de névoa pequeno já revelado.
        $clareira = MesaLayout::create([
            'mestre_id' => $mestresExtras[1]->id,
            'nome' => 'Clareira na Floresta',
            'descricao' => 'Área aberta sem paredes, grade hexagonal -- pra encontros ao ar livre.',
            'grid_tipo' => 'hexagonal',
            'publico' => true,
        ]);
        $grupoClareira = MesaLayoutGrupo::create(['mesa_layout_id' => $clareira->id, 'nome' => 'Clareira']);
        $this->celulasRetangulo($grupoClareira, -2, -2, 4, 4);
    }

    /**
     * 4 paredes formando um retângulo de (x,y) até (x+largura,y+altura).
     * $portaNaParede (opcional: 'baixo'/'cima'/'esquerda'/'direita')
     * abre um vão de 1 unidade no meio dessa parede, marcado como porta
     * -- funciona tanto pra Estrutura quanto MesaLayout (a diferença de
     * eh_porta/eh_janela só importa quando o alvo é EstruturaParede).
     */
    private function paredesRetangulo(Estrutura|MesaLayout $alvo, float $x, float $y, float $largura, float $altura, ?string $portaNaParede = null): void
    {
        $classe = $alvo instanceof Estrutura ? EstruturaParede::class : MesaLayoutParede::class;
        $coluna = $alvo instanceof Estrutura ? 'estrutura_id' : 'mesa_layout_id';

        $lados = [
            'cima'      => [$x, $y, $x + $largura, $y],
            'direita'   => [$x + $largura, $y, $x + $largura, $y + $altura],
            'baixo'     => [$x + $largura, $y + $altura, $x, $y + $altura],
            'esquerda'  => [$x, $y + $altura, $x, $y],
        ];

        foreach ($lados as $nome => [$x1, $y1, $x2, $y2]) {
            if ($nome !== $portaNaParede) {
                $classe::create([$coluna => $alvo->id, 'x1' => $x1, 'y1' => $y1, 'x2' => $x2, 'y2' => $y2]);
                continue;
            }

            // divide esse lado em 3 pedaços (parede, porta de 1 unidade
            // no meio, parede) -- funciona em qualquer direção porque
            // interpola linearmente do ponto 1 até o ponto 2.
            $comprimento = max(abs($x2 - $x1), abs($y2 - $y1));
            $meio = $comprimento / 2;
            $t1 = ($meio - 0.5) / $comprimento;
            $t2 = ($meio + 0.5) / $comprimento;

            $pontoEm = fn (float $t) => [$x1 + ($x2 - $x1) * $t, $y1 + ($y2 - $y1) * $t];
            [$px1, $py1] = $pontoEm($t1);
            [$px2, $py2] = $pontoEm($t2);

            $classe::create([$coluna => $alvo->id, 'x1' => $x1, 'y1' => $y1, 'x2' => $px1, 'y2' => $py1]);
            $dadosPorta = [$coluna => $alvo->id, 'x1' => $px1, 'y1' => $py1, 'x2' => $px2, 'y2' => $py2];
            if ($alvo instanceof Estrutura) {
                $dadosPorta['eh_porta'] = true;
            }
            $classe::create($dadosPorta);
            $classe::create([$coluna => $alvo->id, 'x1' => $px2, 'y1' => $py2, 'x2' => $x2, 'y2' => $y2]);
        }
    }

    /**
     * Preenche um grupo de névoa com todas as células inteiras de
     * (x,y) até (x+largura,y+altura) -- mesmo formato que
     * criarGrupoFog() grava em produção (ver App\Livewire\Concerns\
     * GerenciaNevoaDeGuerra), só que direto no banco em lote.
     */
    private function celulasRetangulo(MesaLayoutGrupo $grupo, int $x, int $y, int $largura, int $altura): void
    {
        for ($celX = $x; $celX < $x + $largura; $celX++) {
            for ($celY = $y; $celY < $y + $altura; $celY++) {
                MesaLayoutGrupoCelula::create(['grupo_id' => $grupo->id, 'cel_x' => $celX, 'cel_y' => $celY]);
            }
        }
    }
}
