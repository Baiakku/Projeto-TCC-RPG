<?php

use App\Models\Campo;
use App\Support\ResolvedorFormulaCampos;

// Instâncias em memória, sem tocar o banco -- ResolvedorFormulaCampos só
// precisa de nome/tipo/modo/formula/formula_travada, então um Campo::make()
// com id atribuído na mão é suficiente e mais rápido que criar
// Sistema/Modulo de verdade só pra isso. "modo" é sempre derivado de
// $formula (não recebido à parte) de propósito -- passar formula: '...'
// sem lembrar de também passar modo: 'formula' é exatamente o tipo de erro
// silencioso (o campo vira "livre" com valor bruto ausente = 0.0) que essa
// escolha evita.
function campoEmMemoria(int $id, string $nome, string $tipo = Campo::TIPO_NUMERO, ?string $formula = null, bool $formulaTravada = true): Campo
{
    $campo = new Campo([
        'nome' => $nome,
        'tipo' => $tipo,
        'modo' => $formula !== null ? Campo::MODO_FORMULA : Campo::MODO_LIVRE,
        'formula' => $formula,
        'formula_travada' => $formulaTravada,
    ]);
    $campo->id = $id;

    return $campo;
}

// resolver() só expõe sugestão/erro de campo modo=formula -- um campo
// livre nunca aparece diretamente no resultado (não tem nada calculado pra
// mostrar), só entra na conta como valor bruto quando alguma fórmula o
// referencia. Por isso os testes abaixo sempre passam por uma fórmula pra
// exercitar a leitura do campo livre.

test('fórmula usa o valor bruto do campo livre que referencia', function () {
    $destreza = campoEmMemoria(1, 'Destreza');
    $dobro = campoEmMemoria(2, 'Dobro de Destreza', formula: 'destreza * 2');

    $resultado = ResolvedorFormulaCampos::resolver([$destreza, $dobro], ['Destreza' => '16']);

    expect($resultado['sugestoes'][2])->toBe(32.0)
        ->and($resultado['erros'])->toBe([]);
});

test('campo livre sem valor bruto (nunca preenchido) conta como zero pra fórmula', function () {
    $destreza = campoEmMemoria(1, 'Destreza');
    $dobro = campoEmMemoria(2, 'Dobro de Destreza', formula: 'destreza * 2');

    $resultado = ResolvedorFormulaCampos::resolver([$destreza, $dobro], []);

    expect($resultado['sugestoes'][2])->toBe(0.0);
});

test('campo fórmula travada é calculado a partir de outro campo', function () {
    $destreza = campoEmMemoria(1, 'Destreza');
    $modificador = campoEmMemoria(2, 'Modificador de Destreza', formula: 'piso((destreza - 10) / 2)');

    $resultado = ResolvedorFormulaCampos::resolver([$destreza, $modificador], ['Destreza' => '16']);

    expect($resultado['sugestoes'][2])->toBe(3.0);
});

test('campo fórmula destravada mostra a sugestão calculada, mas outra fórmula que o referencia usa o valor digitado', function () {
    // "Modificador de Destreza" é fórmula DESTRAVADA -- o jogador digitou
    // 99 por cima do que a fórmula calcularia (3). Duas coisas precisam
    // ser verdade ao mesmo tempo:
    //  1. a SUGESTÃO exibida pra esse campo é o resultado da fórmula (3),
    //     não o que foi digitado -- é isso que aparece na tela ao lado do
    //     input, pra o jogador comparar.
    //  2. outra fórmula que referencia "modificador_de_destreza" pelo nome
    //     enxerga o valor EFETIVO -- o que foi digitado (99), não a
    //     sugestão -- porque destravado significa "o jogador decide o
    //     valor de verdade desse campo", a fórmula é só uma dica.
    $destreza = campoEmMemoria(1, 'Destreza');
    $modificador = campoEmMemoria(2, 'Modificador de Destreza', formula: 'piso((destreza - 10) / 2)', formulaTravada: false);
    $dobroModificador = campoEmMemoria(3, 'Dobro do Modificador', formula: 'modificador_de_destreza * 2');

    $resultado = ResolvedorFormulaCampos::resolver(
        [$destreza, $modificador, $dobroModificador],
        ['Destreza' => '16', 'Modificador de Destreza' => '99']
    );

    expect($resultado['sugestoes'][2])->toBe(3.0)
        ->and($resultado['sugestoes'][3])->toBe(198.0)
        ->and($resultado['erros'])->toBe([]);
});

test('fórmula pode referenciar outra fórmula (recursão)', function () {
    $nivel = campoEmMemoria(1, 'Nível');
    $bonusProficiencia = campoEmMemoria(2, 'Bônus de Proficiência', formula: 'teto(nivel / 4) + 1');
    $ca = campoEmMemoria(3, 'CA', formula: 'bonus_de_proficiencia + 10');

    $resultado = ResolvedorFormulaCampos::resolver([$nivel, $bonusProficiencia, $ca], ['Nível' => '5']);

    expect($resultado['sugestoes'][2])->toBe(3.0)
        ->and($resultado['sugestoes'][3])->toBe(13.0)
        ->and($resultado['erros'])->toBe([]);
});

test('referência circular vira erro só nos campos do ciclo, sem exceção', function () {
    $a = campoEmMemoria(1, 'A', formula: 'b + 1');
    $b = campoEmMemoria(2, 'B', formula: 'a + 1');

    $resultado = ResolvedorFormulaCampos::resolver([$a, $b], []);

    expect($resultado['sugestoes'])->toBe([])
        ->and($resultado['erros'][1])->toContain('circular')
        ->and($resultado['erros'][2])->toContain('circular');
});

test('nome ambíguo (dois campos livres com o mesmo nome) vira erro só em quem referencia', function () {
    $bonus1 = campoEmMemoria(1, 'Bônus');
    $bonus2 = campoEmMemoria(2, 'Bônus');
    $total = campoEmMemoria(3, 'Total', formula: 'bonus + 1');

    $resultado = ResolvedorFormulaCampos::resolver([$bonus1, $bonus2, $total], []);

    expect($resultado['erros'][3])->toContain('ambíguo')
        // os campos "Bônus" em si são livres -- não entram em "sugestoes"
        // (só campo modo=formula entra), e a ambiguidade nem chega a ser
        // avaliada de verdade pra eles (o erro acontece só quando "Total"
        // tenta referenciar o nome).
        ->and($resultado['sugestoes'])->not->toHaveKey(1)
        ->and($resultado['sugestoes'])->not->toHaveKey(2);
});

test('fórmula quebrada num campo não impede outro campo que não depende dele', function () {
    $quebrado = campoEmMemoria(1, 'Quebrado', formula: 'campo_que_nao_existe + 1');
    $ok = campoEmMemoria(2, 'OK', formula: '2 + 2');

    $resultado = ResolvedorFormulaCampos::resolver([$quebrado, $ok], []);

    expect($resultado['erros'][1])->toContain('desconhecido')
        ->and($resultado['sugestoes'][2])->toBe(4.0)
        ->and($resultado['erros'])->not->toHaveKey(2);
});

test('fórmula destravada com erro de sintaxe própria não impede o valor efetivo (digitado) de resolver pra quem a referencia', function () {
    $quebrado = campoEmMemoria(1, 'Quebrado Destravado', formula: 'campo_que_nao_existe + 1', formulaTravada: false);
    $usaQuebrado = campoEmMemoria(2, 'Usa Quebrado', formula: 'quebrado_destravado + 1');

    $resultado = ResolvedorFormulaCampos::resolver(
        [$quebrado, $usaQuebrado],
        ['Quebrado Destravado' => '10']
    );

    // a sugestão do próprio campo destravado falha (a fórmula dele é
    // inválida) ...
    expect($resultado['erros'][1])->toContain('desconhecido')
        // ... mas quem o referencia enxerga o valor EFETIVO (digitado =
        // 10), sem erro nenhum -- destravado nunca depende da fórmula
        // funcionar.
        ->and($resultado['sugestoes'][2])->toBe(11.0)
        ->and($resultado['erros'])->not->toHaveKey(2);
});

test('campo booleano entra na conta como 1.0/0.0 -- estilo "bônus condicional a treino"', function () {
    $treinado = campoEmMemoria(1, 'Treinado em Furtividade', tipo: Campo::TIPO_BOOLEANO);
    $bonus = campoEmMemoria(2, 'Bônus de Furtividade', formula: 'se(treinado_em_furtividade, 5, 0)');

    $comTreino = ResolvedorFormulaCampos::resolver([$treinado, $bonus], ['Treinado em Furtividade' => true]);
    $semTreino = ResolvedorFormulaCampos::resolver([$treinado, $bonus], ['Treinado em Furtividade' => false]);

    expect($comTreino['sugestoes'][2])->toBe(5.0)
        ->and($semTreino['sugestoes'][2])->toBe(0.0);
});

test('variaveisEspeciais resolve um nome que não é Campo nenhum', function () {
    $bonusProficiencia = campoEmMemoria(1, 'Bônus de Proficiência', formula: 'teto(nivel / 4) + 1');

    $resultado = ResolvedorFormulaCampos::resolver([$bonusProficiencia], [], ['nivel' => 5.0]);

    expect($resultado['sugestoes'][1])->toBe(3.0)
        ->and($resultado['erros'])->toBe([]);
});

test('precedência: Campo de verdade chamado "Nível" vence a variável especial embutida', function () {
    $nivel = campoEmMemoria(1, 'Nível'); // Campo real, valor bruto = 99
    $bonusProficiencia = campoEmMemoria(2, 'Bônus de Proficiência', formula: 'teto(nivel / 4) + 1');

    $resultado = ResolvedorFormulaCampos::resolver(
        [$nivel, $bonusProficiencia],
        ['Nível' => '99'],
        ['nivel' => 5.0] // se isso vencesse, daria 3.0 em vez de 26.0
    );

    expect($resultado['sugestoes'][2])->toBe(26.0);
});

test('precedência + ambiguidade: dois Campos "Nível" continuam erro de ambíguo mesmo com variável especial disponível', function () {
    $nivel1 = campoEmMemoria(1, 'Nível');
    $nivel2 = campoEmMemoria(2, 'Nível');
    $bonusProficiencia = campoEmMemoria(3, 'Bônus de Proficiência', formula: 'teto(nivel / 4) + 1');

    $resultado = ResolvedorFormulaCampos::resolver(
        [$nivel1, $nivel2, $bonusProficiencia],
        [],
        ['nivel' => 5.0] // nunca deve ser usado como saída de emergência do ambíguo
    );

    expect($resultado['erros'][3])->toContain('ambíguo');
});

test('fórmula quebrada só dentro do ramo não escolhido de um se() ainda estoura (eager eval também no nível do resolvedor)', function () {
    $usaSe = campoEmMemoria(1, 'Usa Se', formula: 'se(1, 5, campo_que_nao_existe)');

    $resultado = ResolvedorFormulaCampos::resolver([$usaSe], []);

    expect($resultado['erros'][1])->toContain('desconhecido')
        ->and($resultado['sugestoes'])->not->toHaveKey(1);
});

test('campo modo=tabela nao entra no mapa de resolucao por nome -- referenciar da erro, nao 0.0 silencioso', function () {
    // modo=tabela guarda um mapa nível=>valor (array), não um escalar --
    // se ficasse resolvível por nome, isNumeric($array) seria false e
    // valorBruto() resolveria pra 0.0 silenciosamente. Precisa dar erro
    // de "campo desconhecido" igual a qualquer nome que não existe.
    $tabela = new Campo(['nome' => 'Espaços de Magia Nível 1', 'tipo' => Campo::TIPO_NUMERO, 'modo' => Campo::MODO_TABELA]);
    $tabela->id = 1;
    $usaTabela = campoEmMemoria(2, 'Usa Tabela', formula: 'espacos_de_magia_nivel_1 + 1');

    $resultado = ResolvedorFormulaCampos::resolver([$tabela, $usaTabela], []);

    expect($resultado['erros'][2])->toContain('desconhecido')
        ->and($resultado['sugestoes'])->not->toHaveKey(2);
});
