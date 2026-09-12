<?php

use App\Support\FormulaCampo;

test('avalia aritmética básica respeitando precedência e parênteses', function () {
    expect(FormulaCampo::avaliarComMapa('2 + 3 * 4', []))->toBe(14.0);
    expect(FormulaCampo::avaliarComMapa('(2 + 3) * 4', []))->toBe(20.0);
    expect(FormulaCampo::avaliarComMapa('10 / 2 - 1', []))->toBe(4.0);
    expect(FormulaCampo::avaliarComMapa('-5 + 3', []))->toBe(-2.0);
});

test('resolve referência a nome já normalizado', function () {
    $valor = FormulaCampo::avaliarComMapa('destreza + 2', ['destreza' => 16.0]);

    expect($valor)->toBe(18.0);
});

test('funções piso, teto, min e max', function () {
    expect(FormulaCampo::avaliarComMapa('piso(7 / 2)', []))->toBe(3.0);
    expect(FormulaCampo::avaliarComMapa('teto(7 / 2)', []))->toBe(4.0);
    expect(FormulaCampo::avaliarComMapa('min(3, 1, 2)', []))->toBe(1.0);
    expect(FormulaCampo::avaliarComMapa('max(3, 1, 2)', []))->toBe(3.0);
});

test('modificador de atributo clássico d20: piso((valor - 10) / 2)', function () {
    expect(FormulaCampo::avaliarComMapa('piso((destreza - 10) / 2)', ['destreza' => 16.0]))->toBe(3.0);
    expect(FormulaCampo::avaliarComMapa('piso((destreza - 10) / 2)', ['destreza' => 7.0]))->toBe(-2.0);
});

test('nome desconhecido lança erro claro', function () {
    FormulaCampo::avaliarComMapa('forca + 1', ['destreza' => 10.0]);
})->throws(InvalidArgumentException::class, "campo desconhecido: 'forca'");

test('divisão por zero lança erro claro', function () {
    FormulaCampo::avaliarComMapa('10 / 0', []);
})->throws(InvalidArgumentException::class, 'Divisão por zero');

test('sintaxe inválida lança erro em vez de resultado errado', function () {
    FormulaCampo::avaliarComMapa('2 + + 3', []);
})->throws(InvalidArgumentException::class);

test('fórmula vazia lança erro', function () {
    FormulaCampo::avaliarComMapa('', []);
})->throws(InvalidArgumentException::class, 'vazia');

test('fórmula longa demais lança erro', function () {
    FormulaCampo::avaliarComMapa(str_repeat('1+', 300), []);
})->throws(InvalidArgumentException::class, 'longa demais');

test('função desconhecida lança erro', function () {
    FormulaCampo::avaliarComMapa('raiz(4)', []);
})->throws(InvalidArgumentException::class, 'desconhecida');

test('normalizarNome remove acento, espaço e maiúscula', function () {
    expect(FormulaCampo::normalizarNome('Bônus de Proficiência'))->toBe('bonus_de_proficiencia');
    expect(FormulaCampo::normalizarNome('  Destreza  '))->toBe('destreza');
    expect(FormulaCampo::normalizarNome('CA Final!'))->toBe('ca_final');
});

test('fórmula referencia nome com acento e maiúscula como o Criador escreveu', function () {
    // o texto da fórmula passa pela mesma normalização de normalizarNome()
    // antes de comparar, então o Criador não precisa escrever o slug exato.
    $valor = FormulaCampo::avaliarComMapa('Destreza + 1', ['destreza' => 10.0]);

    expect($valor)->toBe(11.0);
});
