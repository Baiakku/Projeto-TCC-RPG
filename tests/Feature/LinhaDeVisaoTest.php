<?php

use App\Support\LinhaDeVisao;

function celulasContem(array $celulas, int $x, int $y): bool
{
    return collect($celulas)->contains(fn ($c) => $c['x'] === $x && $c['y'] === $y);
}

test('sem paredes, celula dentro do raio aparece e fora do raio nao', function () {
    $celulas = LinhaDeVisao::celulasVisiveis(0.5, 0.5, 3.0, []);

    expect(celulasContem($celulas, 3, 0))->toBeTrue(); // distancia exata 3.0 -- limite inclusivo
    expect(celulasContem($celulas, 4, 0))->toBeFalse(); // distancia 4.0 -- fora do raio
});

test('parede reta entre a origem e uma celula candidata bloqueia', function () {
    // parede vertical longa em x=3, cruzando o caminho horizontal da
    // origem (0.5, 0.5) ate a celula (5, 0) (centro em 5.5, 0.5).
    $paredes = [['x1' => 3.0, 'y1' => -10.0, 'x2' => 3.0, 'y2' => 10.0]];

    $celulas = LinhaDeVisao::celulasVisiveis(0.5, 0.5, 5.0, $paredes);

    expect(celulasContem($celulas, 5, 0))->toBeFalse();
});

test('parede fora do caminho nao bloqueia', function () {
    $paredes = [['x1' => 100.0, 'y1' => 100.0, 'x2' => 101.0, 'y2' => 101.0]];

    $celulas = LinhaDeVisao::celulasVisiveis(0.5, 0.5, 3.0, $paredes);

    expect(celulasContem($celulas, 2, 0))->toBeTrue();
});

test('parede diagonal cruzando uma linha de visao diagonal bloqueia', function () {
    // raio da origem (0.5,0.5) ate o centro de (3,3) (3.5,3.5) passa pela
    // reta y=x; a parede de (2,3) a (3,2) e a reta x+y=5, que cruza y=x
    // em (2.5, 2.5) -- ponto que fica DENTRO do segmento do raio.
    $paredes = [['x1' => 2.0, 'y1' => 3.0, 'x2' => 3.0, 'y2' => 2.0]];

    $celulas = LinhaDeVisao::celulasVisiveis(0.5, 0.5, 5.0, $paredes);

    expect(celulasContem($celulas, 3, 3))->toBeFalse();
});

test('a propria celula da origem sempre aparece mesmo com paredes por perto', function () {
    $paredes = [['x1' => 3.0, 'y1' => -10.0, 'x2' => 3.0, 'y2' => 10.0]];

    $celulas = LinhaDeVisao::celulasVisiveis(0.5, 0.5, 5.0, $paredes);

    expect(celulasContem($celulas, 0, 0))->toBeTrue();
});

test('raio zero so revela a propria celula', function () {
    $celulas = LinhaDeVisao::celulasVisiveis(0.5, 0.5, 0.0, []);

    expect($celulas)->toBe([['x' => 0, 'y' => 0]]);
});
