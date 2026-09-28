<?php

use App\Models\Campo;
use App\Models\Criador;
use App\Models\ModuloConteudo;
use App\Models\Sistema;
use App\Models\User;
use Database\Seeders\KrigersItensSeeder;
use Database\Seeders\KrigersSistemaSeeder;

function criarCriadorESistemaKrigersParaItens(): array
{
    $criadorUser = User::factory()->create();
    $sistema = Sistema::create(['criador_id' => $criadorUser->criador->id, 'nome' => 'Krigers', 'publico' => true]);

    return [$criadorUser->criador, $sistema];
}

function seedKrigersItens(Sistema $sistema, Criador $criador): array
{
    $modulos = (new KrigersSistemaSeeder())->seed($sistema, $criador);
    (new KrigersItensSeeder())->seed($sistema, $criador, $modulos['itens']);

    return $modulos;
}

test('estrutura de itens ganha os campos Preço/Mecânica/Detalhes, e Tipo passa a incluir Munição', function () {
    [$criador, $sistema] = criarCriadorESistemaKrigersParaItens();

    $modulos = (new KrigersSistemaSeeder())->seed($sistema, $criador);

    $campoTipo = Campo::where('modulo_id', $modulos['itens']->id)->where('nome', 'Tipo')->first();
    expect($campoTipo->opcoes_json)->toContain('Munição');

    foreach (['Preço', 'Mecânica', 'Detalhes'] as $nomeCampo) {
        $campo = Campo::where('modulo_id', $modulos['itens']->id)->where('nome', $nomeCampo)->first();
        expect($campo)->not->toBeNull();
        expect($campo->tipo)->toBe(Campo::TIPO_TEXTO);
    }
});

test('cadastra as 54 armas, armaduras, munições e poções da tabela de equipamento', function () {
    [$criador, $sistema] = criarCriadorESistemaKrigersParaItens();

    $modulos = seedKrigersItens($sistema, $criador);

    $nomes = ModuloConteudo::where('modulo_id', $modulos['itens']->id)->pluck('nome')->all();
    expect($nomes)->toHaveCount(54)->toContain(
        'Adaga', 'Espada Longa', 'Machado Grande', 'Arco Longo', 'Besta', 'Pistola de Mão', 'Rifle',
        'Armadura de Couro', 'Cota de Malha', 'Armadura Completa de Placas', 'Escudo', 'Escudo Reforçado',
        'Flecha', 'Balas de Pólvora', 'Poção de Cura', 'Poção de Mana',
    );
});

test('arma grava dano/características estruturados em Mecânica/Detalhes, sem tentar forçar Valor (PO) numérico', function () {
    [$criador, $sistema] = criarCriadorESistemaKrigersParaItens();
    $modulos = seedKrigersItens($sistema, $criador);

    $campos = $modulos['itens']->campos->keyBy('nome');
    $espadaLonga = ModuloConteudo::where('modulo_id', $modulos['itens']->id)->where('nome', 'Espada Longa')->first();

    expect($espadaLonga->data_json[$campos['Tipo']->id])->toBe('Arma');
    expect($espadaLonga->data_json[$campos['Preço']->id])->toBe('5 PO');
    expect($espadaLonga->data_json[$campos['Mecânica']->id])->toBe('1d8 cortante');
    expect($espadaLonga->data_json[$campos['Detalhes']->id])->toBe('Versátil (1d10). Peso: 3 T.');
    expect($espadaLonga->data_json)->not->toHaveKey($campos['Valor (PO)']->id);
});

test('armadura grava a fórmula de CA em Mecânica, mesmo não sendo um número puro', function () {
    [$criador, $sistema] = criarCriadorESistemaKrigersParaItens();
    $modulos = seedKrigersItens($sistema, $criador);

    $campos = $modulos['itens']->campos->keyBy('nome');
    $peitoral = ModuloConteudo::where('modulo_id', $modulos['itens']->id)->where('nome', 'Peitoral')->first();

    expect($peitoral->data_json[$campos['Tipo']->id])->toBe('Armadura');
    expect($peitoral->data_json[$campos['Mecânica']->id])->toBe('CA 14 + Agilidade (máx. +2)');
    expect($peitoral->data_json[$campos['Detalhes']->id])->toBe('Força 1');
});

test('munição grava pra qual arma serve em Detalhes', function () {
    [$criador, $sistema] = criarCriadorESistemaKrigersParaItens();
    $modulos = seedKrigersItens($sistema, $criador);

    $campos = $modulos['itens']->campos->keyBy('nome');
    $flecha = ModuloConteudo::where('modulo_id', $modulos['itens']->id)->where('nome', 'Flecha')->first();

    expect($flecha->data_json[$campos['Tipo']->id])->toBe('Munição');
    expect($flecha->data_json[$campos['Detalhes']->id])->toBe('Para: Arcos');
});

test('poção grava o efeito em Mecânica', function () {
    [$criador, $sistema] = criarCriadorESistemaKrigersParaItens();
    $modulos = seedKrigersItens($sistema, $criador);

    $campos = $modulos['itens']->campos->keyBy('nome');
    $pocao = ModuloConteudo::where('modulo_id', $modulos['itens']->id)->where('nome', 'Poção de Cura')->first();

    expect($pocao->data_json[$campos['Tipo']->id])->toBe('Poção');
    expect($pocao->data_json[$campos['Mecânica']->id])->toBe('Recupera 2d4+2 Pontos de Vida');
});

test('rodar o seeder duas vezes não duplica nenhum item', function () {
    [$criador, $sistema] = criarCriadorESistemaKrigersParaItens();
    $modulos = seedKrigersItens($sistema, $criador);

    (new KrigersItensSeeder())->seed($sistema, $criador, $modulos['itens']->fresh());

    expect(ModuloConteudo::where('modulo_id', $modulos['itens']->id)->count())->toBe(54);
});
