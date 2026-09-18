<?php

use App\Support\LinhaDeVisao;

function celulasContem(array $celulas, int $x, int $y): bool
{
    return collect($celulas)->contains(fn ($c) => $c['x'] === $x && $c['y'] === $y);
}

test('sem paredes, celula dentro do raio aparece e fora do raio nao', function () {
    $celulas = LinhaDeVisao::celulasVisiveis(0.5, 0.5, 3.0, [], 'quadrado');

    expect(celulasContem($celulas, 3, 0))->toBeTrue(); // distancia exata 3.0 -- limite inclusivo
    expect(celulasContem($celulas, 4, 0))->toBeFalse(); // distancia 4.0 -- fora do raio
});

test('parede reta entre a origem e uma celula candidata bloqueia', function () {
    // parede vertical longa em x=3, cruzando o caminho horizontal da
    // origem (0.5, 0.5) ate a celula (5, 0) (centro em 5.5, 0.5).
    $paredes = [['x1' => 3.0, 'y1' => -10.0, 'x2' => 3.0, 'y2' => 10.0]];

    $celulas = LinhaDeVisao::celulasVisiveis(0.5, 0.5, 5.0, $paredes, 'quadrado');

    expect(celulasContem($celulas, 5, 0))->toBeFalse();
});

test('parede fora do caminho nao bloqueia', function () {
    $paredes = [['x1' => 100.0, 'y1' => 100.0, 'x2' => 101.0, 'y2' => 101.0]];

    $celulas = LinhaDeVisao::celulasVisiveis(0.5, 0.5, 3.0, $paredes, 'quadrado');

    expect(celulasContem($celulas, 2, 0))->toBeTrue();
});

test('parede diagonal cruzando uma linha de visao diagonal bloqueia', function () {
    // raio da origem (0.5,0.5) ate o centro de (3,3) (3.5,3.5) passa pela
    // reta y=x; a parede de (2,3) a (3,2) e a reta x+y=5, que cruza y=x
    // em (2.5, 2.5) -- ponto que fica DENTRO do segmento do raio.
    $paredes = [['x1' => 2.0, 'y1' => 3.0, 'x2' => 3.0, 'y2' => 2.0]];

    $celulas = LinhaDeVisao::celulasVisiveis(0.5, 0.5, 5.0, $paredes, 'quadrado');

    expect(celulasContem($celulas, 3, 3))->toBeFalse();
});

test('sala fechada nos 4 lados com porta fechada nao deixa vazar nenhuma celula de fora, nem por raio diagonal na quina', function () {
    // Bug real (reportado pelo usuário testando a feature de porta):
    // origem no centro de uma célula (coordenada .5, como um token de
    // verdade após snap) e paredes com canto em coordenada INTEIRA (como
    // toda parede desenhada de verdade fica, via pontoParedeGenerico() no
    // Alpine) -- um raio DIAGONAL daquele ponto até uma célula candidata
    // cruza uma parede/porta EXATAMENTE na quina (ponta) dela nesse caso,
    // não no meio. O teste de cruzamento clássico (usado antes desta
    // correção) considerava isso "só tocou a ponta, não bloqueou" --
    // vazando visão através de uma sala inteiramente fechada.
    $paredes = [
        ['x1' => 0, 'y1' => 0, 'x2' => 0, 'y2' => 4], // esquerda
        ['x1' => 0, 'y1' => 0, 'x2' => 4, 'y2' => 0], // topo
        ['x1' => 4, 'y1' => 0, 'x2' => 4, 'y2' => 1], // direita, parte 1
        ['x1' => 4, 'y1' => 1, 'x2' => 4, 'y2' => 2], // porta FECHADA
        ['x1' => 4, 'y1' => 2, 'x2' => 4, 'y2' => 4], // direita, parte 2
        ['x1' => 0, 'y1' => 4, 'x2' => 4, 'y2' => 4], // baixo
    ];

    // token no centro da célula (3,1), perto da porta -- dentro da sala.
    $celulas = LinhaDeVisao::celulasVisiveis(3.5, 1.5, 8.0, $paredes, 'quadrado');

    $foraDaSala = collect($celulas)->filter(fn ($c) => $c['x'] >= 4);
    expect($foraDaSala)->toBeEmpty();
});

test('a mesma sala com a porta ABERTA volta a revelar o que tem do outro lado', function () {
    $paredes = [
        ['x1' => 0, 'y1' => 0, 'x2' => 0, 'y2' => 4],
        ['x1' => 0, 'y1' => 0, 'x2' => 4, 'y2' => 0],
        ['x1' => 4, 'y1' => 0, 'x2' => 4, 'y2' => 1],
        // porta removida da lista de bloqueios -- é assim que
        // MesaVirtualBoard::revelarVisaoDoToken() já trata porta aberta.
        ['x1' => 4, 'y1' => 2, 'x2' => 4, 'y2' => 4],
        ['x1' => 0, 'y1' => 4, 'x2' => 4, 'y2' => 4],
    ];

    $celulas = LinhaDeVisao::celulasVisiveis(3.5, 1.5, 8.0, $paredes, 'quadrado');

    $foraDaSala = collect($celulas)->filter(fn ($c) => $c['x'] >= 4);
    expect($foraDaSala)->not->toBeEmpty();
});

test('raio diagonal que roça a quina de uma parede solta (nao numa sala) tambem bloqueia', function () {
    // versão mínima do bug acima, sem toda a sala em volta -- só a
    // parede cuja PONTA fica exatamente no caminho diagonal.
    $paredes = [['x1' => 4, 'y1' => 1, 'x2' => 4, 'y2' => 2]];

    // raio de (3.5,1.5) até (4.5,0.5): cruza x=4 em y=1.0 -- exatamente a
    // ponta de cima do segmento, não o meio dele.
    $celulas = LinhaDeVisao::celulasVisiveis(3.5, 1.5, 8.0, $paredes, 'quadrado');

    expect(celulasContem($celulas, 4, 0))->toBeFalse();
});

test('a propria celula da origem sempre aparece mesmo com paredes por perto', function () {
    $paredes = [['x1' => 3.0, 'y1' => -10.0, 'x2' => 3.0, 'y2' => 10.0]];

    $celulas = LinhaDeVisao::celulasVisiveis(0.5, 0.5, 5.0, $paredes, 'quadrado');

    expect(celulasContem($celulas, 0, 0))->toBeTrue();
});

test('raio zero so revela a propria celula', function () {
    $celulas = LinhaDeVisao::celulasVisiveis(0.5, 0.5, 0.0, [], 'quadrado');

    expect($celulas)->toBe([['x' => 0, 'y' => 0]]);
});

// ── grid hexagonal -- índice (col, row) "odd-r", NÃO quadrado de 1 unidade ──
// (bug real corrigido nesta rodada: usar a conta de quadrado pra decidir
// quais células hexagonais revelar gerava um círculo esticado/torto,
// reportado pelo usuário como "não está círculo muito regular").

test('hexagonal: sem paredes, celula dentro do raio aparece e fora do raio nao', function () {
    // origem no centro da célula hex (0,0): (0.5, 0.5773502691896258).
    $celulas = LinhaDeVisao::celulasVisiveis(0.5, 0.5773502691896258, 3.0, [], 'hexagonal');

    expect(celulasContem($celulas, 3, 0))->toBeTrue(); // centro (3.5, 0.577...) -- distancia 3.0
    expect(celulasContem($celulas, 8, 0))->toBeFalse(); // bem longe, fora do raio
});

test('hexagonal: célula só fica visível usando o centro hexagonal de verdade, não o de quadrado', function () {
    // origem no centro da célula hex (0,0): (0.5, 0.5773502691896258).
    // Célula hex (0,3): linha ímpar (offset 0.5), centro em
    // (1.0, 3*0.8660254037844386 + 1.1547005383792517/2) = (1.0, 3.175426).
    // Distância real (hexagonal) até a origem: sqrt(7) ≈ 2.6458 -- DENTRO
    // de um raio de 2.8. Se o código (com bug) tratasse (0,3) como
    // quadrado (centro 0.5,3.5), a distância seria 2.9226 -- FORA do
    // mesmo raio de 2.8. Este teste só passa com a conta hexagonal certa.
    $celulas = LinhaDeVisao::celulasVisiveis(0.5, 0.5773502691896258, 2.8, [], 'hexagonal');

    expect(celulasContem($celulas, 0, 3))->toBeTrue();
});

test('hexagonal: parede bloqueia usando a posição hexagonal real da célula', function () {
    // mesma origem de sempre; parede horizontal longa em y=2.0, entre a
    // origem e a célula hex (0,3) (centro y=3.175426, ver teste acima) --
    // só bloqueia direito se a posição da célula for calculada certo.
    $paredes = [['x1' => -10.0, 'y1' => 2.0, 'x2' => 10.0, 'y2' => 2.0]];

    $celulas = LinhaDeVisao::celulasVisiveis(0.5, 0.5773502691896258, 2.8, $paredes, 'hexagonal');

    expect(celulasContem($celulas, 0, 3))->toBeFalse();
});

test('hexagonal: a própria célula da origem sempre aparece', function () {
    $celulas = LinhaDeVisao::celulasVisiveis(0.5, 0.5773502691896258, 3.0, [], 'hexagonal');

    expect(celulasContem($celulas, 0, 0))->toBeTrue();
});

// ── distanciaPontoSegmento() -- usado por MesaVirtualBoard::alternarPorta() ──

test('distanciaPontoSegmento: ponto exatamente sobre o segmento é zero', function () {
    $distancia = LinhaDeVisao::distanciaPontoSegmento(2.0, 0.0, 0.0, 0.0, 4.0, 0.0);

    expect($distancia)->toBe(0.0);
});

test('distanciaPontoSegmento: ponto ao lado do segmento é a distância perpendicular', function () {
    // segmento horizontal de (0,0) a (4,0); ponto (2,3) fica bem no meio,
    // 3 unidades acima -- a perpendicular cai dentro do segmento.
    $distancia = LinhaDeVisao::distanciaPontoSegmento(2.0, 3.0, 0.0, 0.0, 4.0, 0.0);

    expect($distancia)->toBe(3.0);
});

test('distanciaPontoSegmento: ponto além de uma ponta usa a distância até essa ponta, não uma reta infinita', function () {
    // ponto (10, 0) fica bem depois da ponta (4,0) do mesmo segmento --
    // a distância é até (4,0) (=6), não zero (que seria o caso se
    // tratasse o segmento como reta infinita).
    $distancia = LinhaDeVisao::distanciaPontoSegmento(10.0, 0.0, 0.0, 0.0, 4.0, 0.0);

    expect($distancia)->toBe(6.0);
});
