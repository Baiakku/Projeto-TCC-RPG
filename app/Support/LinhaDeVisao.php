<?php

namespace App\Support;

/**
 * Calcula quais células de névoa (mesa_fog_celulas trabalha em quadrados
 * de 1 unidade de mundo, independente do grid_tipo da mesa) estão
 * visíveis a partir de um ponto, respeitando paredes como bloqueio de
 * visão. Classe estática pura, sem Eloquent/Livewire -- mesmo espírito de
 * RolagemDados, fácil de testar isolada.
 */
class LinhaDeVisao
{
    /**
     * Testa um raio reto até o CENTRO de cada célula candidata (dentro de
     * um círculo de $raio unidades de mundo ao redor da origem) contra
     * cada segmento de parede. Simplificação aceita: não é um polígono de
     * visibilidade de verdade -- uma célula quase toda visível mas com o
     * centro exato atrás de uma quina de parede conta como oculta.
     * Suficiente pra uma mesa de tabuleiro, sem precisar de um algoritmo
     * de visibilidade completo.
     *
     * @param  array<int, array{x1: float, y1: float, x2: float, y2: float}>  $paredes
     * @return array<int, array{x: int, y: int}>
     */
    public static function celulasVisiveis(float $origemX, float $origemY, float $raio, array $paredes): array
    {
        $celulas = [];

        $minX = (int) floor($origemX - $raio);
        $maxX = (int) ceil($origemX + $raio);
        $minY = (int) floor($origemY - $raio);
        $maxY = (int) ceil($origemY + $raio);

        for ($x = $minX; $x <= $maxX; $x++) {
            for ($y = $minY; $y <= $maxY; $y++) {
                $centroX = $x + 0.5;
                $centroY = $y + 0.5;

                if (hypot($centroX - $origemX, $centroY - $origemY) > $raio) {
                    continue;
                }

                if (! self::bloqueadaPorParede($origemX, $origemY, $centroX, $centroY, $paredes)) {
                    $celulas[] = ['x' => $x, 'y' => $y];
                }
            }
        }

        return $celulas;
    }

    /**
     * @param  array<int, array{x1: float, y1: float, x2: float, y2: float}>  $paredes
     */
    protected static function bloqueadaPorParede(float $x1, float $y1, float $x2, float $y2, array $paredes): bool
    {
        foreach ($paredes as $parede) {
            if (self::segmentosSeCruzam($x1, $y1, $x2, $y2, $parede['x1'], $parede['y1'], $parede['x2'], $parede['y2'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Teste clássico de interseção de 2 segmentos via orientação de 3
     * pontos (produto vetorial) -- true se (x1,y1)-(x2,y2) cruza
     * (x3,y3)-(x4,y4) em algum ponto. Só detecta cruzamento PRÓPRIO --
     * casos degenerados (segmentos colineares, ou um tocando exatamente
     * na ponta do outro) contam como "não bloqueado". Mesmo nível de
     * simplificação já aceito em outras partes do projeto (ex: ciclo de
     * 2 nós em Campo::dado_combinado_id) -- não vale complicar por um
     * caso visual raríssimo.
     */
    protected static function segmentosSeCruzam(
        float $x1, float $y1, float $x2, float $y2,
        float $x3, float $y3, float $x4, float $y4
    ): bool {
        $d1 = self::orientacao($x3, $y3, $x4, $y4, $x1, $y1);
        $d2 = self::orientacao($x3, $y3, $x4, $y4, $x2, $y2);
        $d3 = self::orientacao($x1, $y1, $x2, $y2, $x3, $y3);
        $d4 = self::orientacao($x1, $y1, $x2, $y2, $x4, $y4);

        return (($d1 > 0 && $d2 < 0) || ($d1 < 0 && $d2 > 0))
            && (($d3 > 0 && $d4 < 0) || ($d3 < 0 && $d4 > 0));
    }

    protected static function orientacao(float $ax, float $ay, float $bx, float $by, float $px, float $py): float
    {
        return ($bx - $ax) * ($py - $ay) - ($by - $ay) * ($px - $ax);
    }
}
