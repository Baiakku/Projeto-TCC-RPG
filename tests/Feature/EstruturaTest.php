<?php

use App\Livewire\Mestre\EstruturaEditor;
use App\Models\Estrutura;
use App\Models\User;
use Livewire\Livewire;

test('mestre vê a listagem das próprias estruturas', function () {
    $mestreUser = User::factory()->create();
    $mestreUser->mestre->estruturas()->create(['nome' => 'Casinha', 'grid_tipo' => 'quadrado']);

    $this->actingAs($mestreUser)
        ->get(route('mestre.estruturas.index'))
        ->assertOk()
        ->assertSee('Casinha');
});

test('mestre cria uma estrutura e é levado direto pro editor', function () {
    $mestreUser = User::factory()->create();

    $response = $this->actingAs($mestreUser)->post(route('mestre.estruturas.store'), [
        'nome' => 'Corredor com Portas',
        'descricao' => 'Um corredor de masmorra',
        'publico' => false,
    ]);

    $estrutura = Estrutura::where('nome', 'Corredor com Portas')->first();
    expect($estrutura)->not->toBeNull();
    expect($estrutura->mestre_id)->toBe($mestreUser->mestre->id);
    expect($estrutura->publico)->toBeFalse();

    $response->assertRedirect(route('mestre.estruturas.edit', $estrutura));
});

test('nome curto demais não cria estrutura', function () {
    $mestreUser = User::factory()->create();

    $this->actingAs($mestreUser)
        ->post(route('mestre.estruturas.store'), ['nome' => 'Ab'])
        ->assertSessionHasErrors('nome');

    expect(Estrutura::count())->toBe(0);
});

test('mestre não acessa nem exclui estrutura de outro mestre', function () {
    $dono = User::factory()->create();
    $outro = User::factory()->create();

    $estrutura = $dono->mestre->estruturas()->create(['nome' => 'Segredo', 'grid_tipo' => 'quadrado']);

    $this->actingAs($outro)->get(route('mestre.estruturas.edit', $estrutura))->assertForbidden();
    $this->actingAs($outro)->delete(route('mestre.estruturas.destroy', $estrutura))->assertForbidden();

    expect(Estrutura::find($estrutura->id))->not->toBeNull();
});

test('mestre exclui a própria estrutura', function () {
    $mestreUser = User::factory()->create();
    $estrutura = $mestreUser->mestre->estruturas()->create(['nome' => 'Descartável', 'grid_tipo' => 'quadrado']);

    $this->actingAs($mestreUser)
        ->delete(route('mestre.estruturas.destroy', $estrutura))
        ->assertRedirect(route('mestre.estruturas.index'));

    expect(Estrutura::find($estrutura->id))->toBeNull();
});

test('estrutura pública aparece em explorar pra outro mestre, privada não', function () {
    $dono = User::factory()->create();
    $outro = User::factory()->create();

    $dono->mestre->estruturas()->create(['nome' => 'Pública Aqui', 'grid_tipo' => 'quadrado', 'publico' => true]);
    $dono->mestre->estruturas()->create(['nome' => 'Privada Aqui', 'grid_tipo' => 'quadrado', 'publico' => false]);

    $this->actingAs($outro)
        ->get(route('mestre.estruturas.explorar'))
        ->assertOk()
        ->assertSee('Pública Aqui')
        ->assertDontSee('Privada Aqui');
});

test('mestre desenha parede, porta e janela no editor de estrutura', function () {
    $mestreUser = User::factory()->create();
    $estrutura = $mestreUser->mestre->estruturas()->create(['nome' => 'Cabana', 'grid_tipo' => 'quadrado']);

    $this->actingAs($mestreUser);
    $editor = Livewire::test(EstruturaEditor::class, ['estrutura' => $estrutura]);

    $editor->call('criarParede', 0, 0, 4, 0);
    $parede = $estrutura->paredes()->first();
    expect($parede->eh_porta)->toBeFalse();
    expect($parede->eh_janela)->toBeFalse();

    $editor->call('selecionarTipoDeParede', 'porta')
        ->assertSet('desenhandoComoPorta', true)
        ->call('criarParede', 4, 0, 4, 4);
    $porta = $estrutura->paredes()->where('x1', 4)->where('y1', 0)->first();
    expect($porta->eh_porta)->toBeTrue();
    expect($porta->eh_janela)->toBeFalse();

    $editor->call('selecionarTipoDeParede', 'janela')
        ->assertSet('desenhandoComoJanela', true)
        ->assertSet('desenhandoComoPorta', false)
        ->call('criarParede', 0, 0, 0, 4);
    $janela = $estrutura->paredes()->where('x2', 0)->where('y2', 4)->first();
    expect($janela->eh_janela)->toBeTrue();
    expect($janela->eh_porta)->toBeFalse();

    expect($estrutura->paredes()->count())->toBe(3);

    $editor->call('salvarDetalhes');
    expect($estrutura->fresh()->nome)->toBe('Cabana');
});

test('outro mestre não pode editar estrutura que não é sua (EstruturaEditor)', function () {
    $dono = User::factory()->create();
    $outro = User::factory()->create();
    $estrutura = $dono->mestre->estruturas()->create(['nome' => 'Não é sua', 'grid_tipo' => 'quadrado']);

    $this->actingAs($outro);

    Livewire::test(EstruturaEditor::class, ['estrutura' => $estrutura])->assertSee('Forbidden');
});

test('limpar paredes da estrutura remove todas de uma vez', function () {
    $mestreUser = User::factory()->create();
    $estrutura = $mestreUser->mestre->estruturas()->create(['nome' => 'Ruínas', 'grid_tipo' => 'quadrado']);

    $this->actingAs($mestreUser);
    $editor = Livewire::test(EstruturaEditor::class, ['estrutura' => $estrutura]);
    $editor->call('criarParede', 0, 0, 1, 0);
    $editor->call('criarParede', 1, 0, 1, 1);
    expect($estrutura->paredes()->count())->toBe(2);

    $editor->call('limparParedes');
    expect($estrutura->paredes()->count())->toBe(0);
});
