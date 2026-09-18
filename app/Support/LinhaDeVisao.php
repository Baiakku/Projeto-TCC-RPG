<?php

namespace App\Support;

/**
 * Calcula quais células de névoa estão visíveis a partir de um ponto,
 * respeitando paredes como bloqueio de visão. Classe estática pura, sem
 * Eloquent/Livewire -- mesmo espírito de RolagemDados, fácil de testar
 * isolada.
 *
 * IMPORTANTE: o índice (x, y) de uma célula de névoa NÃO é sempre um
 * quadrado de 1 unidade de mundo -- isso só vale pra grid_tipo=quadrado.
 * Em grid_tipo=hexagonal, (x, y) é o ÍNDICE hexagonal "odd-r" (col, row)
 * -- mesmo esquema de `celulaHexIndice()`/`hexIndiceParaMundo()` no
 * Alpine e `MesaVirtual::celulaHexagonal()` no PHP: linhas ímpares
 * deslocadas meia célula, espaçamento vertical de sqrt(3)/2 (não 1.0).
 * Usar a conta de quadrado (`x+0.5, y+0.5`) pra decidir quais células
 * hexagonais revelar gera um círculo ESTICADO/TORTO -- exatamente o bug
 * relatado (achado nesta correção, não fica só num comentário).
 */
class LinhaDeVisao
{
    private const ESPACAMENTO_LINHA_HEX = 0.8660254037844386; // sqrt(3)/2
    private const ALTURA_HEX = 1.1547005383792517; // 2/sqrt(3)

    /**
     * Testa um raio reto até o CENTRO de cada célula candidata (dentro de
     * um círculo de $raio unidades de mundo ao redor da origem) contra
     * cada segmento de parede. Simplificação aceita: não é um polígono de
     * visibilidade de verdade -- uma célula quase toda visível mas com o
     * centro exato atrás de uma quina de parede conta como oculta.
     * Suficiente pra uma mesa de tabuleiro, sem precisar de um algoritmo
     * de visibilidade completo.
     *
     * $gridTipo decide como o índice (x, y) da célula candidata vira uma
     * posição de mundo de verdade (ver aviso na classe acima) -- qualquer
     * valor diferente de 'hexagonal' cai no cálculo de quadrado (inclui
     * 'quadrado'; 'sem_grid' nunca chega aqui, ver MesaVirtualBoard::
     * moverToken()).
     *
     * @param  array<int, array{x1: float, y1: float, x2: float, y2: float}>  $paredes
     * @return array<int, array{x: int, y: int}>
     */
    public static function celulasVisiveis(float $origemX, float $origemY, float $raio, array $paredes, string $gridTipo): array
    {
        return $gridTipo === 'hexagonal'
            ? self::celulasVisiveisHexagonal($origemX, $origemY, $raio, $paredes)
            : self::celulasVisiveisQuadrado($origemX, $origemY, $raio, $paredes);
    }

    /**
     * @param  array<int, array{x1: float, y1: float, x2: float, y2: float}>  $paredes
     * @return array<int, array{x: int, y: int}>
     */
    protected static function celulasVisiveisQuadrado(float $origemX, float $origemY, float $raio, array $paredes): array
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
     * Mesma ideia de celulasVisiveisQuadrado(), só que (col, row) vira
     * posição de mundo pelo esquema hexagonal "odd-r" (mesma fórmula de
     * hexIndiceParaMundo() no Alpine e MesaVirtual::celulaHexagonal() no
     * PHP) -- linha ímpar desloca meia célula, espaçamento vertical
     * ESPACAMENTO_LINHA_HEX (não 1.0).
     *
     * @param  array<int, array{x1: float, y1: float, x2: float, y2: float}>  $paredes
     * @return array<int, array{x: int, y: int}>
     */
    protected static function celulasVisiveisHexagonal(float $origemX, float $origemY, float $raio, array $paredes): array
    {
        $celulas = [];

        $linhaMin = (int) floor(($origemY - $raio) / self::ESPACAMENTO_LINHA_HEX) - 1;
        $linhaMax = (int) ceil(($origemY + $raio) / self::ESPACAMENTO_LINHA_HEX) + 1;

        for ($row = $linhaMin; $row <= $linhaMax; $row++) {
            $offset = ($row % 2 !== 0) ? 0.5 : 0.0;
            $colMin = (int) floor($origemX - $raio - $offset) - 1;
            $colMax = (int) ceil($origemX + $raio - $offset) + 1;

            for ($col = $colMin; $col <= $colMax; $col++) {
                $centroX = $col + 0.5 + $offset;
                $centroY = $row * self::ESPACAMENTO_LINHA_HEX + (self::ALTURA_HEX / 2);

                if (hypot($centroX - $origemX, $centroY - $origemY) > $raio) {
                    continue;
                }

                if (! self::bloqueadaPorParede($origemX, $origemY, $centroX, $centroY, $paredes)) {
                    $celulas[] = ['x' => $col, 'y' => $row];
                }
            }
        }

        return $celulas;
    }

    /**
     * Distância de um ponto até o segmento (x1,y1)-(x2,y2) mais próximo --
     * 0 se o ponto está exatamente sobre o segmento, distância
     * perpendicular se está do lado, ou distância até a ponta mais
     * próxima se está além de uma das pontas (não trata o segmento como
     * reta infinita). Usado por MesaVirtualBoard::alternarPorta() pra
     * decidir se um token está perto o bastante de uma porta pra abrir/
     * fechar -- mesma fórmula clássica já usada em JS pro hit-test da
     * régua tipo "linha", só que em PHP agora.
     */
    public static function distanciaPontoSegmento(float $px, float $py, float $x1, float $y1, float $x2, float $y2): float
    {
        $dx = $x2 - $x1;
        $dy = $y2 - $y1;
        $comprimentoAoQuadrado = $dx ** 2 + $dy ** 2;

        if ($comprimentoAoQuadrado === 0.0) {
            return hypot($px - $x1, $py - $y1);
        }

        $t = (($px - $x1) * $dx + ($py - $y1) * $dy) / $comprimentoAoQuadrado;
        $t = max(0.0, min(1.0, $t));

        return hypot($px - ($x1 + $t * $dx), $py - ($y1 + $t * $dy));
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
     * Teste de interseção de 2 segmentos via orientação de 3 pontos
     * (produto vetorial) -- true se (x1,y1)-(x2,y2) cruza (x3,y3)-(x4,y4)
     * em algum ponto, incluindo os casos degenerados de UM PONTO tocar
     * exatamente em cima do outro segmento (ver noSegmento() abaixo).
     *
     * Esses casos degenerados IMPORTAM de verdade aqui, diferente de um
     * cruzamento geométrico qualquer: parede sempre encaixa num canto de
     * coordenada INTEIRA da grade (ver pontoParedeGenerico() no Alpine),
     * e origem/célula candidata quase sempre ficam em coordenada
     * MEIO-INTEIRA (centro de célula, ex: 3.5/1.5). Um raio DIAGONAL
     * (deslocamento igual em x e y) entre dois pontos meio-inteiros
     * cruza uma linha de grade inteira EXATAMENTE na quina -- ou seja,
     * bem na ponta de uma parede/porta, não no meio dela. Bug real
     * encontrado assim: uma sala fechada nos 4 lados com 1 porta
     * FECHADA ainda deixava um token ver várias células do outro lado,
     * todas alcançáveis só por um raio diagonal roçando exatamente a
     * quina da porta ou de uma parede vizinha -- tratado antes como
     * "só tocou a ponta, não conta como bloqueio", já que o teste
     * clássico (usado por diagramas de retas genéricas) considera
     * cruzamento PRÓPRIO apenas. Pra visão de tabuleiro isso é errado:
     * uma quina sólida bloqueia, não deixa passar um fiozinho de visão.
     */
    protected static function segmentosSeCruzam(
        float $x1, float $y1, float $x2, float $y2,
        float $x3, float $y3, float $x4, float $y4
    ): bool {
        $d1 = self::orientacao($x3, $y3, $x4, $y4, $x1, $y1);
        $d2 = self::orientacao($x3, $y3, $x4, $y4, $x2, $y2);
        $d3 = self::orientacao($x1, $y1, $x2, $y2, $x3, $y3);
        $d4 = self::orientacao($x1, $y1, $x2, $y2, $x4, $y4);

        if ((($d1 > 0 && $d2 < 0) || ($d1 < 0 && $d2 > 0))
            && (($d3 > 0 && $d4 < 0) || ($d3 < 0 && $d4 > 0))) {
            return true;
        }

        return (abs($d1) < 1e-9 && self::noSegmento($x3, $y3, $x4, $y4, $x1, $y1))
            || (abs($d2) < 1e-9 && self::noSegmento($x3, $y3, $x4, $y4, $x2, $y2))
            || (abs($d3) < 1e-9 && self::noSegmento($x1, $y1, $x2, $y2, $x3, $y3))
            || (abs($d4) < 1e-9 && self::noSegmento($x1, $y1, $x2, $y2, $x4, $y4));
    }

    protected static function orientacao(float $ax, float $ay, float $bx, float $by, float $px, float $py): float
    {
        return ($bx - $ax) * ($py - $ay) - ($by - $ay) * ($px - $ax);
    }

    /**
     * true se P (já sabido COLINEAR com A-B, orientação 0) cai dentro da
     * caixa delimitadora de A-B -- ou seja, está de fato sobre o
     * segmento, não só sobre a reta infinita que passa por ele.
     */
    protected static function noSegmento(float $ax, float $ay, float $bx, float $by, float $px, float $py): bool
    {
        return min($ax, $bx) <= $px && $px <= max($ax, $bx)
            && min($ay, $by) <= $py && $py <= max($ay, $by);
    }
}
