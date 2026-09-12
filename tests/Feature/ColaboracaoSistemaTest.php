<?php

use App\Livewire\Criador\SistemasIndex;
use App\Models\Modulo;
use App\Models\Sistema;
use App\Models\User;
use Livewire\Livewire;

function criarDonoESistema(string $nome = 'Sistema Teste'): array
{
    $donoUser = User::factory()->create();
    $sistema = Sistema::create(['criador_id' => $donoUser->criador->id, 'nome' => $nome, 'publico' => false]);

    return [$donoUser, $sistema];
}

test('sistema gera código de colaboração sozinho ao ser criado', function () {
    [, $sistema] = criarDonoESistema();

    expect($sistema->codigo_colaboracao)->not->toBeEmpty();
    expect(strlen($sistema->codigo_colaboracao))->toBe(8);
});

test('outro criador entra como colaborador usando o código', function () {
    [$donoUser, $sistema] = criarDonoESistema();
    $colaboradorUser = User::factory()->create();

    $this->actingAs($colaboradorUser);
    Livewire::test(SistemasIndex::class)
        ->set('codigoColaboracao', $sistema->codigo_colaboracao)
        ->call('colaborar');

    expect($sistema->colaboradores()->where('criadores.id', $colaboradorUser->criador->id)->exists())->toBeTrue();
    expect($sistema->ehColaborador($colaboradorUser->criador->id))->toBeTrue();
    expect($sistema->podeEditarConteudo($colaboradorUser->criador->id))->toBeTrue();
});

test('código de colaboração inválido não entra ninguém e mostra erro', function () {
    criarDonoESistema();
    $colaboradorUser = User::factory()->create();

    $this->actingAs($colaboradorUser);
    $component = Livewire::test(SistemasIndex::class)
        ->set('codigoColaboracao', 'NAOEXISTE')
        ->call('colaborar');

    expect($component->get('erroColaborar'))->not->toBeNull();
});

test('dono não pode "colaborar" no próprio sistema', function () {
    [$donoUser, $sistema] = criarDonoESistema();

    $this->actingAs($donoUser);
    $component = Livewire::test(SistemasIndex::class)
        ->set('codigoColaboracao', $sistema->codigo_colaboracao)
        ->call('colaborar');

    expect($component->get('erroColaborar'))->not->toBeNull();
    expect($sistema->colaboradores()->count())->toBe(0);
});

test('colaborador consegue criar módulo e conteúdo no sistema de outra pessoa', function () {
    [$donoUser, $sistema] = criarDonoESistema();
    $colaboradorUser = User::factory()->create();
    $sistema->colaboradores()->attach($colaboradorUser->criador->id, ['created_at' => now()]);

    $this->actingAs($colaboradorUser);

    $response = $this->post(route('criador.sistemas.modulos.store', $sistema), [
        'nome' => 'Classes',
        'papel' => Modulo::PAPEL_CATALOGO,
    ]);

    $modulo = Modulo::where('sistema_id', $sistema->id)->where('nome', 'Classes')->first();
    expect($modulo)->not->toBeNull();
    $response->assertRedirect(route('criador.sistemas.modulos.edit', [$sistema, $modulo]));

    $conteudoResponse = $this->post(route('criador.sistemas.modulos.conteudos.store', [$sistema, $modulo]), [
        'nome' => 'Guerreiro',
        'visibilidade' => 'publico',
    ]);

    $conteudo = $modulo->conteudos()->where('nome', 'Guerreiro')->first();
    expect($conteudo)->not->toBeNull();
    // quem criou o item foi o colaborador, não o dono do sistema.
    expect($conteudo->criador_id)->toBe($colaboradorUser->criador->id);
});

test('quem não é dono nem colaborador continua sem acesso ao sistema (403)', function () {
    [, $sistema] = criarDonoESistema();
    $estranhoUser = User::factory()->create();

    $this->actingAs($estranhoUser);

    $this->get(route('criador.sistemas.modulos.create', $sistema))->assertForbidden();
});

test('só o dono vê e gerencia a tela de colaboradores, colaborador não acessa', function () {
    [$donoUser, $sistema] = criarDonoESistema();
    $colaboradorUser = User::factory()->create();
    $sistema->colaboradores()->attach($colaboradorUser->criador->id, ['created_at' => now()]);

    $this->actingAs($donoUser);
    $this->get(route('criador.sistemas.colaboradores', $sistema))
        ->assertOk()
        ->assertSee($colaboradorUser->name);

    $this->actingAs($colaboradorUser);
    $this->get(route('criador.sistemas.colaboradores', $sistema))->assertForbidden();
});

test('dono remove um colaborador e ele perde acesso pra editar conteúdo', function () {
    [$donoUser, $sistema] = criarDonoESistema();
    $colaboradorUser = User::factory()->create();
    $sistema->colaboradores()->attach($colaboradorUser->criador->id, ['created_at' => now()]);

    $this->actingAs($donoUser);
    $this->delete(route('criador.sistemas.colaboradores.remover', [$sistema, $colaboradorUser->criador]))
        ->assertRedirect();

    expect($sistema->colaboradores()->count())->toBe(0);

    $this->actingAs($colaboradorUser);
    $this->get(route('criador.sistemas.modulos.create', $sistema))->assertForbidden();
});

test('colaborador não pode excluir nem renomear o sistema em si, só o dono pode', function () {
    [, $sistema] = criarDonoESistema();
    $colaboradorUser = User::factory()->create();
    $sistema->colaboradores()->attach($colaboradorUser->criador->id, ['created_at' => now()]);

    $this->actingAs($colaboradorUser);

    $this->put(route('criador.sistemas.update', $sistema), ['nome' => 'Hackeado', 'publico' => false])
        ->assertForbidden();

    $this->delete(route('criador.sistemas.destroy', $sistema))->assertForbidden();

    expect($sistema->fresh()->nome)->not->toBe('Hackeado');
});

test('sistemas em que colabora aparecem na listagem de "Meus Sistemas"', function () {
    [, $sistema] = criarDonoESistema('Sistema Colaborado');
    $colaboradorUser = User::factory()->create();
    $sistema->colaboradores()->attach($colaboradorUser->criador->id, ['created_at' => now()]);

    $this->actingAs($colaboradorUser);
    Livewire::test(SistemasIndex::class)
        ->assertSee('Sistema Colaborado');
});
