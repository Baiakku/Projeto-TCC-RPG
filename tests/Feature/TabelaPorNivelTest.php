<?php

use App\Support\TabelaPorNivel;

test('parse le pares nivel:valor separados por virgula', function () {
    expect(TabelaPorNivel::parse('1:2, 3:3, 5:4'))->toBe([1 => 2.0, 3 => 3.0, 5 => 4.0]);
});

test('parse aceita string vazia como tabela vazia', function () {
    expect(TabelaPorNivel::parse(''))->toBe([]);
    expect(TabelaPorNivel::parse('   '))->toBe([]);
});

test('parse ignora segmentos vazios entre virgulas', function () {
    expect(TabelaPorNivel::parse('1:2, , 3:3'))->toBe([1 => 2.0, 3 => 3.0]);
});

test('parse lanca erro em segmento sem dois pontos', function () {
    TabelaPorNivel::parse('1:2, abc, 3:3');
})->throws(InvalidArgumentException::class, "Entrada inválida: 'abc'");

test('parse lanca erro em nivel nao inteiro', function () {
    TabelaPorNivel::parse('um:2');
})->throws(InvalidArgumentException::class, 'Nível inválido');

test('parse lanca erro em nivel menor que 1', function () {
    TabelaPorNivel::parse('0:2');
})->throws(InvalidArgumentException::class, 'Nível inválido');

test('parse lanca erro em valor nao numerico', function () {
    TabelaPorNivel::parse('1:abc');
})->throws(InvalidArgumentException::class, 'Valor inválido');

test('parse com nivel duplicado -- o ultimo da string vence', function () {
    expect(TabelaPorNivel::parse('1:2, 1:5'))->toBe([1 => 5.0]);
});

test('formatar ordena por nivel ascendente independente da ordem de entrada', function () {
    expect(TabelaPorNivel::formatar([5 => 4.0, 1 => 2.0, 3 => 3.0]))->toBe('1:2, 3:3, 5:4');
});

test('formatar tabela vazia da string vazia', function () {
    expect(TabelaPorNivel::formatar([]))->toBe('');
});

test('formatar e parse fazem round-trip', function () {
    $original = [1 => 2.0, 3 => 3.0, 5 => 4.5];

    expect(TabelaPorNivel::parse(TabelaPorNivel::formatar($original)))->toBe($original);
});

test('valorNoNivel tabela vazia da 0.0', function () {
    expect(TabelaPorNivel::valorNoNivel([], 5))->toBe(0.0);
});

test('valorNoNivel abaixo da primeira chave da 0.0', function () {
    expect(TabelaPorNivel::valorNoNivel([3 => 4.0, 5 => 6.0], 1))->toBe(0.0);
});

test('valorNoNivel bate exatamente numa chave definida', function () {
    expect(TabelaPorNivel::valorNoNivel([1 => 2.0, 3 => 3.0, 5 => 4.0], 3))->toBe(3.0);
});

test('valorNoNivel segura o valor da ultima chave depois dela', function () {
    expect(TabelaPorNivel::valorNoNivel([1 => 2.0, 3 => 3.0, 5 => 4.0], 4))->toBe(3.0);
    expect(TabelaPorNivel::valorNoNivel([1 => 2.0, 3 => 3.0, 5 => 4.0], 20))->toBe(4.0);
});

test('valorNoNivel funciona com chaves fora de ordem no array de entrada', function () {
    expect(TabelaPorNivel::valorNoNivel([5 => 4.0, 1 => 2.0, 3 => 3.0], 4))->toBe(3.0);
});

test('valorNoNivel funciona com chaves string (como vem de json_decode)', function () {
    expect(TabelaPorNivel::valorNoNivel(['1' => 2.0, '3' => 3.0], 3))->toBe(3.0);
});
