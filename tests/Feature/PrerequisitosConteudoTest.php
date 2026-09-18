<?php

use App\Models\Modulo;
use App\Models\ModuloConteudo;
use App\Models\Sistema;
use App\Models\User;

function criarModuloComCriador(): array
{
    $criadorUser = User::factory()->create();
    $sistema = Sistema::create(['criador_id' => $criadorUser->criador->id, 'nome' => 'D&D Teste', 'publico' => true]);
    $modulo = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'classes']);

    return [$criadorUser, $sistema, $modulo];
}

test('cria um item com pré-requisitos dos três tipos ao mesmo tempo (paladino)', function () {
    [$criadorUser, $sistema, $modulo] = criarModuloComCriador();
    $this->actingAs($criadorUser);

    $juramento = ModuloConteudo::create([
        'modulo_id' => $modulo->id,
        'criador_id' => $criadorUser->criador->id,
        'nome' => 'Fazer um Juramento',
        'visibilidade' => 'publico',
    ]);

    $response = $this->post(route('criador.sistemas.modulos.conteudos.store', [$sistema, $modulo]), [
        'nome' => 'Paladino',
        'visibilidade' => 'publico',
        'prerequisitos' => [
            ['tipo' => 'atributo', 'atributo' => 'Força', 'valor_minimo' => 13],
            ['tipo' => 'atributo', 'atributo' => 'Destreza', 'valor_minimo' => 13],
            ['tipo' => 'texto', 'texto' => 'Alinhamento não-caótico'],
            ['tipo' => 'item', 'prerequisito_conteudo_id' => $juramento->id],
        ],
    ]);

    $paladino = ModuloConteudo::where('nome', 'Paladino')->first();
    $response->assertRedirect(route('criador.sistemas.modulos.conteudos.show', [$sistema, $modulo, $paladino]));

    expect($paladino->prerequisitos)->toHaveCount(4);

    $porTipo = $paladino->prerequisitos->groupBy('tipo');
    expect($porTipo['atributo'])->toHaveCount(2);
    expect($porTipo['atributo']->map(fn ($p) => $p->descricaoFormatada())->all())
        ->toContain('Força 13')->toContain('Destreza 13');
    expect($porTipo['texto']->first()->texto)->toBe('Alinhamento não-caótico');
    expect($porTipo['item']->first()->prerequisito_conteudo_id)->toBe($juramento->id);
});

test('não permite item ser pré-requisito dele mesmo', function () {
    [$criadorUser, $sistema, $modulo] = criarModuloComCriador();
    $this->actingAs($criadorUser);

    $conteudo = ModuloConteudo::create([
        'modulo_id' => $modulo->id,
        'criador_id' => $criadorUser->criador->id,
        'nome' => 'Item X',
        'visibilidade' => 'publico',
    ]);

    $response = $this->put(route('criador.sistemas.modulos.conteudos.update', [$sistema, $modulo, $conteudo]), [
        'nome' => 'Item X',
        'visibilidade' => 'publico',
        'prerequisitos' => [
            ['tipo' => 'item', 'prerequisito_conteudo_id' => $conteudo->id],
        ],
    ]);

    $response->assertSessionHasErrors('prerequisitos.0.prerequisito_conteudo_id');
    expect($conteudo->fresh()->prerequisitos)->toHaveCount(0);
});

test('editar substitui a lista de pré-requisitos pela nova', function () {
    [$criadorUser, $sistema, $modulo] = criarModuloComCriador();
    $this->actingAs($criadorUser);

    $conteudo = ModuloConteudo::create([
        'modulo_id' => $modulo->id,
        'criador_id' => $criadorUser->criador->id,
        'nome' => 'Bárbaro',
        'visibilidade' => 'publico',
    ]);
    $conteudo->prerequisitos()->create(['tipo' => 'atributo', 'atributo' => 'Força', 'valor_minimo' => 13, 'ordem' => 0]);

    $this->put(route('criador.sistemas.modulos.conteudos.update', [$sistema, $modulo, $conteudo]), [
        'nome' => 'Bárbaro',
        'visibilidade' => 'publico',
        'prerequisitos' => [
            ['tipo' => 'texto', 'texto' => 'Nenhum, qualquer um pode ser bárbaro'],
        ],
    ]);

    $conteudo->refresh();
    expect($conteudo->prerequisitos)->toHaveCount(1);
    expect($conteudo->prerequisitos->first()->tipo)->toBe('texto');
});

test('não exclui item usado como pré-requisito de outro', function () {
    [$criadorUser, $sistema, $modulo] = criarModuloComCriador();
    $this->actingAs($criadorUser);

    $juramento = ModuloConteudo::create([
        'modulo_id' => $modulo->id,
        'criador_id' => $criadorUser->criador->id,
        'nome' => 'Juramento',
        'visibilidade' => 'publico',
    ]);
    $paladino = ModuloConteudo::create([
        'modulo_id' => $modulo->id,
        'criador_id' => $criadorUser->criador->id,
        'nome' => 'Paladino',
        'visibilidade' => 'publico',
    ]);
    $paladino->prerequisitos()->create(['tipo' => 'item', 'prerequisito_conteudo_id' => $juramento->id, 'ordem' => 0]);

    $response = $this->delete(route('criador.sistemas.modulos.conteudos.destroy', [$sistema, $modulo, $juramento]));

    $response->assertRedirect();
    expect(ModuloConteudo::find($juramento->id))->not->toBeNull();
});

test('pré-requisito tipo item pode vir de outro módulo do mesmo sistema (ex: habilidade exige ramificação)', function () {
    [$criadorUser, $sistema, $modulo] = criarModuloComCriador(); // módulo "classes"
    $this->actingAs($criadorUser);

    $ramificacoes = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'ramificacoes']);
    $domadorDeFeras = ModuloConteudo::create([
        'modulo_id' => $ramificacoes->id,
        'criador_id' => $criadorUser->criador->id,
        'nome' => 'Domador de Feras',
        'visibilidade' => 'publico',
    ]);

    $habilidades = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'habilidades']);

    $response = $this->post(route('criador.sistemas.modulos.conteudos.store', [$sistema, $habilidades]), [
        'nome' => 'Companheiro Animal',
        'visibilidade' => 'publico',
        'prerequisitos' => [
            ['tipo' => 'item', 'prerequisito_conteudo_id' => $domadorDeFeras->id],
        ],
    ]);

    $companheiro = ModuloConteudo::where('nome', 'Companheiro Animal')->first();
    $response->assertRedirect(route('criador.sistemas.modulos.conteudos.show', [$sistema, $habilidades, $companheiro]));
    expect($companheiro->prerequisitos->first()->prerequisito_conteudo_id)->toBe($domadorDeFeras->id);
});

test('pré-requisito tipo item não aceita conteúdo de outro sistema', function () {
    [$criadorUser, $sistema, $modulo] = criarModuloComCriador();
    $this->actingAs($criadorUser);

    $outroSistema = Sistema::create(['criador_id' => $criadorUser->criador->id, 'nome' => 'Outro Sistema', 'publico' => true]);
    $outroModulo = Modulo::create(['sistema_id' => $outroSistema->id, 'nome' => 'itens']);
    $itemAlheio = ModuloConteudo::create([
        'modulo_id' => $outroModulo->id,
        'criador_id' => $criadorUser->criador->id,
        'nome' => 'Item de Outro Sistema',
        'visibilidade' => 'publico',
    ]);

    $response = $this->post(route('criador.sistemas.modulos.conteudos.store', [$sistema, $modulo]), [
        'nome' => 'Teste',
        'visibilidade' => 'publico',
        'prerequisitos' => [
            ['tipo' => 'item', 'prerequisito_conteudo_id' => $itemAlheio->id],
        ],
    ]);

    $response->assertSessionHasErrors('prerequisitos.0.prerequisito_conteudo_id');
    expect(ModuloConteudo::where('nome', 'Teste')->first())->toBeNull();
});

test('remover o pré-requisito que causava o bloqueio permite excluir depois', function () {
    [$criadorUser, $sistema, $modulo] = criarModuloComCriador();
    $this->actingAs($criadorUser);

    $juramento = ModuloConteudo::create([
        'modulo_id' => $modulo->id,
        'criador_id' => $criadorUser->criador->id,
        'nome' => 'Juramento',
        'visibilidade' => 'publico',
    ]);
    $paladino = ModuloConteudo::create([
        'modulo_id' => $modulo->id,
        'criador_id' => $criadorUser->criador->id,
        'nome' => 'Paladino',
        'visibilidade' => 'publico',
    ]);
    $paladino->prerequisitos()->create(['tipo' => 'item', 'prerequisito_conteudo_id' => $juramento->id, 'ordem' => 0]);

    // edita o Paladino removendo o pré-requisito de item
    $this->put(route('criador.sistemas.modulos.conteudos.update', [$sistema, $modulo, $paladino]), [
        'nome' => 'Paladino',
        'visibilidade' => 'publico',
        'prerequisitos' => [],
    ]);

    $response = $this->delete(route('criador.sistemas.modulos.conteudos.destroy', [$sistema, $modulo, $juramento]));

    $response->assertRedirect(route('criador.sistemas.modulos.conteudos.index', [$sistema, $modulo]));
    expect(ModuloConteudo::find($juramento->id))->toBeNull();
});
