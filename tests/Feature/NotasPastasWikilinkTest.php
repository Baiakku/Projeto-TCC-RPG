<?php

use App\Livewire\NotasIndex;
use App\Models\Nota;
use App\Models\NotaPasta;
use App\Models\User;
use Livewire\Livewire;

test('cria pasta e filtra notas por ela', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $n1 = Nota::create(['autor_id' => $user->id, 'titulo' => 'Dentro', 'conteudo' => 'a', 'contexto' => 'mestre', 'tipo' => 'geral']);
    $n2 = Nota::create(['autor_id' => $user->id, 'titulo' => 'Fora', 'conteudo' => 'b', 'contexto' => 'mestre', 'tipo' => 'geral']);

    $component = Livewire::test(NotasIndex::class, ['contextoPagina' => 'mestre']);

    $component->set('novaPastaNome', 'NPCs')->call('criarPasta');

    $pasta = NotaPasta::where('autor_id', $user->id)->where('nome', 'NPCs')->first();
    expect($pasta)->not->toBeNull();

    // move a nota "Dentro" para a pasta
    $component->call('selecionar', $n1->id)->set('pastaId', $pasta->id);
    expect($n1->fresh()->pasta_id)->toBe($pasta->id);

    // filtra pela pasta -- só "Dentro" deve aparecer
    $component->call('filtrarPorPasta', (string) $pasta->id);
    $component->assertSee('Dentro')->assertDontSee('Fora');

    // exclui a pasta -- a nota não é apagada, só fica sem pasta
    $component->call('excluirPasta', $pasta->id);
    expect($n1->fresh()->pasta_id)->toBeNull();
    expect(Nota::find($n1->id))->not->toBeNull();
});

test('wikilink [[nome]] cria e abre nota referenciada', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $origem = Nota::create([
        'autor_id' => $user->id, 'titulo' => 'Origem',
        'conteudo' => 'Veja [[Vila do Rio]] para detalhes.',
        'contexto' => 'mestre', 'tipo' => 'geral',
    ]);

    $component = Livewire::test(NotasIndex::class, ['contextoPagina' => 'mestre'])
        ->call('selecionar', $origem->id)
        ->set('modoVisualizacao', true);

    // link "quebrado" (nota ainda não existe) deve aparecer no preview
    $component->assertSee('Vila do Rio');

    // clicar no link cria a nota e a seleciona
    $component->call('selecionarPorTitulo', 'Vila do Rio');

    $criada = Nota::where('autor_id', $user->id)->where('titulo', 'Vila do Rio')->first();
    expect($criada)->not->toBeNull();
    expect($component->get('notaSelecionadaId'))->toBe($criada->id);

    // clicar de novo com o mesmo título não deve duplicar a nota
    $component->call('selecionarPorTitulo', 'vila do rio');
    expect(Nota::where('autor_id', $user->id)->where('titulo', 'Vila do Rio')->count())->toBe(1);
});
