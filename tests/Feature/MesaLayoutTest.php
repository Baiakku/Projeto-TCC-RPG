<?php

use App\Livewire\Mestre\LayoutEditor;
use App\Models\MesaLayout;
use App\Models\MesaLayoutGrupo;
use App\Models\User;
use Livewire\Livewire;

test('mestre vê a listagem dos próprios layouts', function () {
    $mestreUser = User::factory()->create();
    $mestreUser->mestre->mesaLayouts()->create(['nome' => 'Taverna', 'grid_tipo' => 'quadrado']);

    $this->actingAs($mestreUser)
        ->get(route('mestre.layouts.index'))
        ->assertOk()
        ->assertSee('Taverna');
});

test('mestre cria um layout e é levado direto pro editor', function () {
    $mestreUser = User::factory()->create();

    $response = $this->actingAs($mestreUser)->post(route('mestre.layouts.store'), [
        'nome' => 'Masmorra Nível 1',
        'descricao' => 'Primeiro andar da masmorra',
        'publico' => false,
    ]);

    $layout = MesaLayout::where('nome', 'Masmorra Nível 1')->first();
    expect($layout)->not->toBeNull();
    expect($layout->mestre_id)->toBe($mestreUser->mestre->id);
    expect($layout->publico)->toBeFalse();

    $response->assertRedirect(route('mestre.layouts.edit', $layout));
});

test('checkbox de visibilidade marcado (valor "on" do navegador) cria layout público', function () {
    $mestreUser = User::factory()->create();

    // navegador manda "on" pra checkbox marcado, não "1"/"true" -- exatamente
    // o que quebrava com a regra de validação "boolean" do Laravel.
    $this->actingAs($mestreUser)->post(route('mestre.layouts.store'), [
        'nome' => 'Layout Público via Checkbox',
        'publico' => 'on',
    ])->assertSessionHasNoErrors();

    expect(MesaLayout::where('nome', 'Layout Público via Checkbox')->first()->publico)->toBeTrue();
});

test('nome curto demais não cria layout', function () {
    $mestreUser = User::factory()->create();

    $this->actingAs($mestreUser)
        ->post(route('mestre.layouts.store'), ['nome' => 'Ab'])
        ->assertSessionHasErrors('nome');

    expect(MesaLayout::count())->toBe(0);
});

test('mestre não acessa nem exclui layout de outro mestre', function () {
    $dono = User::factory()->create();
    $outro = User::factory()->create();

    $layout = $dono->mestre->mesaLayouts()->create(['nome' => 'Segredo', 'grid_tipo' => 'quadrado']);

    $this->actingAs($outro)->get(route('mestre.layouts.edit', $layout))->assertForbidden();
    $this->actingAs($outro)->delete(route('mestre.layouts.destroy', $layout))->assertForbidden();

    expect(MesaLayout::find($layout->id))->not->toBeNull();
});

test('mestre exclui o próprio layout', function () {
    $mestreUser = User::factory()->create();
    $layout = $mestreUser->mestre->mesaLayouts()->create(['nome' => 'Descartável', 'grid_tipo' => 'quadrado']);

    $this->actingAs($mestreUser)
        ->delete(route('mestre.layouts.destroy', $layout))
        ->assertRedirect(route('mestre.layouts.index'));

    expect(MesaLayout::find($layout->id))->toBeNull();
});

test('layout público aparece em explorar pra outro mestre, privado não', function () {
    $dono = User::factory()->create();
    $outro = User::factory()->create();

    $dono->mestre->mesaLayouts()->create(['nome' => 'Público Aqui', 'grid_tipo' => 'quadrado', 'publico' => true]);
    $dono->mestre->mesaLayouts()->create(['nome' => 'Privado Aqui', 'grid_tipo' => 'quadrado', 'publico' => false]);

    $this->actingAs($outro)
        ->get(route('mestre.layouts.explorar'))
        ->assertOk()
        ->assertSee('Público Aqui')
        ->assertDontSee('Privado Aqui');
});

test('layout público do próprio mestre não aparece na sua própria lista de explorar', function () {
    $mestreUser = User::factory()->create();
    $mestreUser->mestre->mesaLayouts()->create(['nome' => 'Meu Público', 'grid_tipo' => 'quadrado', 'publico' => true]);

    $this->actingAs($mestreUser)
        ->get(route('mestre.layouts.explorar'))
        ->assertOk()
        ->assertDontSee('Meu Público');
});

test('mestre desenha parede e marca sala no editor de layout', function () {
    $mestreUser = User::factory()->create();
    $layout = $mestreUser->mestre->mesaLayouts()->create(['nome' => 'Cabana', 'grid_tipo' => 'quadrado']);

    $this->actingAs($mestreUser);
    $editor = Livewire::test(LayoutEditor::class, ['layout' => $layout]);

    $editor->call('criarParede', 0, 0, 4, 0);
    expect($layout->paredes()->count())->toBe(1);

    $editor->call('criarGrupo', 'Sala Principal', [[0, 0], [1, 0], [0, 1]]);
    $grupo = MesaLayoutGrupo::where('mesa_layout_id', $layout->id)->first();
    expect($grupo)->not->toBeNull();
    expect($grupo->celulas()->count())->toBe(3);

    $editor->call('salvarDetalhes'); // usa $nome/$descricao/$publico já carregados no mount
    expect($layout->fresh()->nome)->toBe('Cabana');
});

test('outro mestre não pode editar layout que não é seu (LayoutEditor)', function () {
    $dono = User::factory()->create();
    $outro = User::factory()->create();
    $layout = $dono->mestre->mesaLayouts()->create(['nome' => 'Não é seu', 'grid_tipo' => 'quadrado']);

    $this->actingAs($outro);

    // abort acontece dentro do mount() (antes de qualquer ->call()) --
    // mesmo padrão do teste "jogador não pode chamar ações de mestre" em
    // SessoesCampanhaTest: o corpo da resposta 403 é o que dá pra inspecionar.
    Livewire::test(LayoutEditor::class, ['layout' => $layout])->assertSee('Forbidden');
});

test('excluir grupo do layout não mexe nas paredes nem nos outros grupos', function () {
    $mestreUser = User::factory()->create();
    $layout = $mestreUser->mestre->mesaLayouts()->create(['nome' => 'Torre', 'grid_tipo' => 'quadrado']);

    $this->actingAs($mestreUser);
    $editor = Livewire::test(LayoutEditor::class, ['layout' => $layout]);
    $editor->call('criarGrupo', 'Térreo', [[0, 0]]);
    $editor->call('criarGrupo', 'Topo', [[5, 5]]);
    $editor->call('criarParede', 0, 0, 1, 0);

    $grupoTerreo = MesaLayoutGrupo::where('mesa_layout_id', $layout->id)->where('nome', 'Térreo')->first();
    $editor->call('excluirGrupo', $grupoTerreo->id);

    expect(MesaLayoutGrupo::where('mesa_layout_id', $layout->id)->count())->toBe(1);
    expect($layout->paredes()->count())->toBe(1);
});

test('limpar paredes do layout remove todas de uma vez', function () {
    $mestreUser = User::factory()->create();
    $layout = $mestreUser->mestre->mesaLayouts()->create(['nome' => 'Ruínas', 'grid_tipo' => 'quadrado']);

    $this->actingAs($mestreUser);
    $editor = Livewire::test(LayoutEditor::class, ['layout' => $layout]);
    $editor->call('criarParede', 0, 0, 1, 0);
    $editor->call('criarParede', 1, 0, 1, 1);
    expect($layout->paredes()->count())->toBe(2);

    $editor->call('limparParedes');
    expect($layout->paredes()->count())->toBe(0);
});
