<?php

use App\Models\Campo;
use App\Models\Modulo;
use App\Models\ModuloConteudo;
use App\Models\Sistema;
use App\Models\User;
use Database\Seeders\DndSistemaSeeder;

function criarCriadorESistemaDnd(): array
{
    $criadorUser = User::factory()->create();
    $sistema = Sistema::create(['criador_id' => $criadorUser->criador->id, 'nome' => 'D&D 5e', 'publico' => true]);

    return [$criadorUser->criador, $sistema];
}

test('monta os módulos papel=ficha (atributos e combate) corretamente', function () {
    [$criador, $sistema] = criarCriadorESistemaDnd();

    $modulos = (new DndSistemaSeeder())->seed($sistema, $criador);

    expect($modulos['atributos']->papel)->toBe(Modulo::PAPEL_FICHA);
    expect($modulos['atributos']->campos)->toHaveCount(6);
    expect($modulos['atributos']->campos->pluck('nome')->all())
        ->toBe(['Força', 'Destreza', 'Constituição', 'Inteligência', 'Sabedoria', 'Carisma']);
    expect($modulos['atributos']->campos->pluck('tipo')->unique()->all())->toBe(['numero']);

    expect($modulos['combate']->papel)->toBe(Modulo::PAPEL_FICHA);
    expect($modulos['combate']->campos)->toHaveCount(7);
    expect($modulos['combate']->campos->firstWhere('nome', 'Inspiração')->tipo)->toBe('booleano');
});

test('classe mago referencia de verdade as magias iniciais dela', function () {
    [$criador, $sistema] = criarCriadorESistemaDnd();

    $modulos = (new DndSistemaSeeder())->seed($sistema, $criador);

    $campoMagiasIniciais = Campo::where('modulo_id', $modulos['classes']->id)->where('nome', 'Magias Iniciais')->first();
    expect($campoMagiasIniciais->tipo)->toBe('referencia');
    expect($campoMagiasIniciais->referencia_modulo_id)->toBe($modulos['magias']->id);
    expect($campoMagiasIniciais->multiplo)->toBeTrue();

    $mago = ModuloConteudo::where('modulo_id', $modulos['classes']->id)->where('nome', 'Mago')->first();
    $idsReferenciados = $mago->data_json[$campoMagiasIniciais->id];

    expect($idsReferenciados)->not->toBeEmpty();

    $nomesReais = ModuloConteudo::whereIn('id', $idsReferenciados)->pluck('nome')->sort()->values()->all();
    expect($nomesReais)->toContain('Bola de Fogo')->toContain('Mísseis Mágicos');

    // guerreiro não conjura -- lista de magias iniciais vazia, mas o campo existe
    $guerreiro = ModuloConteudo::where('modulo_id', $modulos['classes']->id)->where('nome', 'Guerreiro')->first();
    expect($guerreiro->data_json[$campoMagiasIniciais->id])->toBe([]);
});

test('módulos de catálogo têm campos de verdade preenchidos, não só nome', function () {
    [$criador, $sistema] = criarCriadorESistemaDnd();

    $modulos = (new DndSistemaSeeder())->seed($sistema, $criador);

    $campoNivel = Campo::where('modulo_id', $modulos['magias']->id)->where('nome', 'Nível')->first();
    $campoEscola = Campo::where('modulo_id', $modulos['magias']->id)->where('nome', 'Escola')->first();
    $bolaDeFogo = ModuloConteudo::where('modulo_id', $modulos['magias']->id)->where('nome', 'Bola de Fogo')->first();

    expect($bolaDeFogo->data_json[$campoNivel->id])->toBe(3);
    expect($bolaDeFogo->data_json[$campoEscola->id])->toBe('Evocação');

    $campoCa = Campo::where('modulo_id', $modulos['criaturas']->id)->where('nome', 'Classe de Armadura')->first();
    $dragao = ModuloConteudo::where('modulo_id', $modulos['criaturas']->id)->where('nome', 'Dragão Jovem Vermelho')->first();
    expect($dragao->data_json[$campoCa->id])->toBe(18);
});

test('rodar o seeder duas vezes não duplica nada (idempotente)', function () {
    [$criador, $sistema] = criarCriadorESistemaDnd();

    (new DndSistemaSeeder())->seed($sistema, $criador);
    (new DndSistemaSeeder())->seed($sistema, $criador);

    expect(Modulo::where('sistema_id', $sistema->id)->count())->toBe(9); // atributos, combate, magias, antecedentes, classes, racas, itens, condicoes, criaturas
    expect(ModuloConteudo::whereHas('modulo', fn ($q) => $q->where('sistema_id', $sistema->id)->where('nome', 'magias'))->count())->toBe(7);
    expect(Campo::whereHas('modulo', fn ($q) => $q->where('sistema_id', $sistema->id)->where('nome', 'classes'))->count())->toBe(3);
});

test('condicoes usam a descricao nativa do conteudo, sem precisar de campo extra', function () {
    [$criador, $sistema] = criarCriadorESistemaDnd();

    $modulos = (new DndSistemaSeeder())->seed($sistema, $criador);

    $paralisado = ModuloConteudo::where('modulo_id', $modulos['condicoes']->id)->where('nome', 'Paralisado')->first();
    expect($paralisado->descricao)->not->toBeEmpty();
});

test('DatabaseSeeder completo roda sem erro e preenche atributos/combate dos personagens de exemplo', function () {
    $this->seed();

    $dyd = \App\Models\Sistema::where('nome', 'D&D 5e')->first();
    expect($dyd)->not->toBeNull();

    $aldric = \App\Models\Ficha::where('nome', 'Aldric')->first();
    expect($aldric)->not->toBeNull();

    $forca = \App\Models\Campo::whereHas('modulo', fn ($q) => $q->where('sistema_id', $dyd->id)->where('nome', 'Atributos'))
        ->where('nome', 'Força')->first();
    $valorForca = \App\Models\FichaCampo::where('ficha_id', $aldric->id)->where('campo_id', $forca->id)->first();
    expect($valorForca->valor)->toBe('18');

    $sylaveth = \App\Models\Ficha::where('nome', 'Sylaveth')->first();
    expect($sylaveth->conteudos()->whereHas('modulo', fn ($q) => $q->where('nome', 'magias'))->count())->toBe(2);
    expect($sylaveth->conteudos()->whereHas('modulo', fn ($q) => $q->where('nome', 'antecedentes'))->count())->toBe(1);
});
