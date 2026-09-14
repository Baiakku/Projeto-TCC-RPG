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

    // filtra pela pasta -- só "Dentro" deve aparecer na lista de notas
    // (checa pelo wire:key do item, não pelo texto puro, já que o título
    // de toda nota também aparece embutido no JS do autocomplete [[)
    $component->call('filtrarPorPasta', (string) $pasta->id);
    $component->assertSeeHtml('wire:key="nota-'.$n1->id.'"')
        ->assertDontSeeHtml('wire:key="nota-'.$n2->id.'"');

    // exclui a pasta -- a nota não é apagada, só fica sem pasta
    $component->call('excluirPasta', $pasta->id);
    expect($n1->fresh()->pasta_id)->toBeNull();
    expect(Nota::find($n1->id))->not->toBeNull();
});

test('cria subpasta, filtra incluindo descendentes e promove subpasta ao excluir a pasta-mãe', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $naRegiao = Nota::create(['autor_id' => $user->id, 'titulo' => 'Direto na Região', 'conteudo' => 'a', 'contexto' => 'mestre', 'tipo' => 'geral']);
    $naVila = Nota::create(['autor_id' => $user->id, 'titulo' => 'Dentro da Vila', 'conteudo' => 'b', 'contexto' => 'mestre', 'tipo' => 'geral']);
    $fora = Nota::create(['autor_id' => $user->id, 'titulo' => 'Fora de Tudo', 'conteudo' => 'c', 'contexto' => 'mestre', 'tipo' => 'geral']);

    $component = Livewire::test(NotasIndex::class, ['contextoPagina' => 'mestre']);

    // cria a pasta-mãe "Região"
    $component->set('novaPastaNome', 'Região')->call('criarPasta');
    $regiao = NotaPasta::where('autor_id', $user->id)->where('nome', 'Região')->first();
    expect($regiao->parent_id)->toBeNull();

    // cria "Vila" como subpasta de "Região"
    $component->call('iniciarCriacaoPasta', $regiao->id)
        ->set('novaPastaNome', 'Vila')
        ->call('criarPasta');
    $vila = NotaPasta::where('autor_id', $user->id)->where('nome', 'Vila')->first();
    expect($vila->parent_id)->toBe($regiao->id);

    // distribui as notas
    $component->call('selecionar', $naRegiao->id)->set('pastaId', $regiao->id);
    $component->call('selecionar', $naVila->id)->set('pastaId', $vila->id);

    // filtrar por "Região" deve trazer as notas de "Região" E de "Vila" (subpasta)
    $component->call('filtrarPorPasta', (string) $regiao->id);
    $component->assertSeeHtml('wire:key="nota-'.$naRegiao->id.'"')
        ->assertSeeHtml('wire:key="nota-'.$naVila->id.'"')
        ->assertDontSeeHtml('wire:key="nota-'.$fora->id.'"');

    // filtrar só por "Vila" traz apenas a nota dela
    $component->call('filtrarPorPasta', (string) $vila->id);
    $component->assertSeeHtml('wire:key="nota-'.$naVila->id.'"')
        ->assertDontSeeHtml('wire:key="nota-'.$naRegiao->id.'"');

    // excluir "Região" não apaga "Vila", só a promove a pasta de topo
    $component->call('excluirPasta', $regiao->id);
    expect($vila->fresh()->parent_id)->toBeNull();
    expect($naVila->fresh()->pasta_id)->toBe($vila->id);
});

test('move nota entre pastas via drag and drop (moverNotaParaPasta)', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $pastaA = NotaPasta::create(['autor_id' => $user->id, 'nome' => 'A']);
    $pastaB = NotaPasta::create(['autor_id' => $user->id, 'nome' => 'B']);
    $nota = Nota::create(['autor_id' => $user->id, 'titulo' => 'Movivel', 'conteudo' => 'x', 'contexto' => 'mestre', 'tipo' => 'geral', 'pasta_id' => $pastaA->id]);

    $component = Livewire::test(NotasIndex::class, ['contextoPagina' => 'mestre']);

    // arrasta pra pasta B (id vem como string, igual ao dataTransfer do navegador)
    $component->call('moverNotaParaPasta', (string) $nota->id, $pastaB->id);
    expect($nota->fresh()->pasta_id)->toBe($pastaB->id);

    // arrasta pra "sem pasta"
    $component->call('moverNotaParaPasta', (string) $nota->id, null);
    expect($nota->fresh()->pasta_id)->toBeNull();

    // ignora pasta de outro usuário (id inválido pro autor atual)
    $outroUser = User::factory()->create();
    $pastaAlheia = NotaPasta::create(['autor_id' => $outroUser->id, 'nome' => 'Alheia']);
    $component->call('moverNotaParaPasta', (string) $nota->id, $pastaAlheia->id);
    expect($nota->fresh()->pasta_id)->toBeNull();

    // ignora nota de outro usuário
    $notaAlheia = Nota::create(['autor_id' => $outroUser->id, 'titulo' => 'Não é sua', 'conteudo' => 'y', 'contexto' => 'mestre', 'tipo' => 'geral']);
    $component->call('moverNotaParaPasta', (string) $notaAlheia->id, $pastaA->id);
    expect($notaAlheia->fresh()->pasta_id)->toBeNull();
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

test('wikilink pra nota ja existente aparece resolvido (nao quebrado), sem sensibilidade a maiusculas', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    Nota::create(['autor_id' => $user->id, 'titulo' => 'Vila do Rio', 'conteudo' => 'x', 'contexto' => 'mestre', 'tipo' => 'geral']);
    $origem = Nota::create([
        'autor_id' => $user->id, 'titulo' => 'Origem',
        'conteudo' => 'Veja [[vila DO rio]] para detalhes.',
        'contexto' => 'mestre', 'tipo' => 'geral',
    ]);

    $component = Livewire::test(NotasIndex::class, ['contextoPagina' => 'mestre'])
        ->call('selecionar', $origem->id)
        ->set('modoVisualizacao', true);

    $component->assertSee('Abrir nota', escape: false);
    $component->assertDontSee('Nota ainda não existe', escape: false);
});
