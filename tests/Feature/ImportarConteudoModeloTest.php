<?php

use App\Livewire\Criador\ImportarConteudoModelo;
use App\Models\Campo;
use App\Models\Modulo;
use App\Models\ModuloConteudo;
use App\Models\Sistema;
use App\Models\User;
use Livewire\Livewire;

function criarDonoESistemaParaImportar(): array
{
    $donoUser = User::factory()->create();
    $sistema = Sistema::create(['criador_id' => $donoUser->criador->id, 'nome' => 'Sistema Teste', 'publico' => true]);

    return [$donoUser, $sistema];
}

test('picker aparece na edicao de um sistema sem modulos e some depois de importar', function () {
    [$donoUser, $sistema] = criarDonoESistemaParaImportar();
    $this->actingAs($donoUser);

    $this->get(route('criador.sistemas.edit', $sistema))
        ->assertSee('Comece com um Modelo Pronto');

    Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'racas', 'papel' => Modulo::PAPEL_CATALOGO]);

    $this->get(route('criador.sistemas.edit', $sistema))
        ->assertDontSee('Comece com um Modelo Pronto');
});

test('selecionados comeca vazio', function () {
    [$donoUser, $sistema] = criarDonoESistemaParaImportar();
    $this->actingAs($donoUser);

    $componente = Livewire::test(ImportarConteudoModelo::class, ['sistema' => $sistema]);

    expect($componente->get('selecionados'))->toBe([]);
});

test('selecionar categorias e importar cria so a estrutura e redireciona', function () {
    [$donoUser, $sistema] = criarDonoESistemaParaImportar();
    $this->actingAs($donoUser);

    Livewire::test(ImportarConteudoModelo::class, ['sistema' => $sistema])
        ->set('selecionados', ['racas', 'pericias'])
        ->call('importar')
        ->assertRedirect(route('criador.sistemas.modulos.index', $sistema));

    $racas = Modulo::where('sistema_id', $sistema->id)->where('nome', 'racas')->first();
    expect($racas)->not->toBeNull();
    expect(Campo::where('modulo_id', $racas->id)->count())->toBe(3);
    expect(ModuloConteudo::where('modulo_id', $racas->id)->count())->toBe(0);

    $pericias = Modulo::where('sistema_id', $sistema->id)->where('nome', 'pericias')->first();
    expect($pericias)->not->toBeNull();
    expect(ModuloConteudo::where('modulo_id', $pericias->id)->count())->toBe(0);
});

test('selecao vazia nao cria nada e nao redireciona', function () {
    [$donoUser, $sistema] = criarDonoESistemaParaImportar();
    $this->actingAs($donoUser);

    Livewire::test(ImportarConteudoModelo::class, ['sistema' => $sistema])
        ->call('importar')
        ->assertNoRedirect();

    expect(Modulo::where('sistema_id', $sistema->id)->count())->toBe(0);
});

test('categoria desconhecida adulterada direto no componente e ignorada', function () {
    [$donoUser, $sistema] = criarDonoESistemaParaImportar();
    $this->actingAs($donoUser);

    Livewire::test(ImportarConteudoModelo::class, ['sistema' => $sistema])
        ->set('selecionados', ['racas', 'categoria_inventada_via_devtools'])
        ->call('importar');

    expect(Modulo::where('sistema_id', $sistema->id)->count())->toBe(1);
    expect(Modulo::where('sistema_id', $sistema->id)->first()->nome)->toBe('racas');
});
