<?php

use App\Livewire\Criador\CamposManager;
use App\Livewire\Criador\ModulosIndex;
use App\Livewire\Jogador\FichaEditor;
use App\Models\Campanha;
use App\Models\CampanhaJogador;
use App\Models\Campo;
use App\Models\Ficha;
use App\Models\FichaCampo;
use App\Models\Modulo;
use App\Models\ModuloConteudo;
use App\Models\ModuloConteudoPrerequisito;
use App\Models\Sistema;
use App\Models\User;
use Livewire\Livewire;

function criarSistemaComCriador(bool $publico = true, string $nome = 'Sistema Teste'): array
{
    $criadorUser = User::factory()->create();
    $sistema = Sistema::create(['criador_id' => $criadorUser->criador->id, 'nome' => $nome, 'publico' => $publico]);

    return [$criadorUser, $sistema];
}

// ── Modulo::papel ────────────────────────────────────────────────────────────

test('modulo criado sem papel explicito assume catalogo por padrao', function () {
    [, $sistema] = criarSistemaComCriador();

    $modulo = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Classes']);

    expect($modulo->papel)->toBe(Modulo::PAPEL_CATALOGO);
    expect($modulo->ehCatalogo())->toBeTrue();
    expect($modulo->ehFicha())->toBeFalse();
});

test('criador cria um modulo do tipo ficha (atributos)', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $this->actingAs($criadorUser);

    $this->post(route('criador.sistemas.modulos.store', $sistema), [
        'nome' => 'Atributos',
        'papel' => 'ficha',
    ])->assertSessionHasNoErrors();

    $modulo = Modulo::where('sistema_id', $sistema->id)->where('nome', 'Atributos')->first();
    expect($modulo->papel)->toBe(Modulo::PAPEL_FICHA);
});

// ── Modulo::papel_catalogo (Gap 4 -- identificação de classe/raça sem depender do nome) ──

test('criador marca modulo catalogo como classe com nome qualquer', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $this->actingAs($criadorUser);

    $this->post(route('criador.sistemas.modulos.store', $sistema), [
        'nome' => 'Arquétipos', // nome QUALQUER, não "classes"
        'papel' => 'catalogo',
        'papel_catalogo' => 'classe',
    ])->assertSessionHasNoErrors();

    $modulo = Modulo::where('sistema_id', $sistema->id)->where('nome', 'Arquétipos')->first();
    expect($modulo->papel_catalogo)->toBe('classe');
    expect($modulo->ehClasse())->toBeTrue();
});

test('papel_catalogo nao pode ser preenchido num modulo papel=ficha', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $this->actingAs($criadorUser);

    $this->post(route('criador.sistemas.modulos.store', $sistema), [
        'nome' => 'Atributos',
        'papel' => 'ficha',
        'papel_catalogo' => 'classe',
    ])->assertSessionHasErrors('papel_catalogo');

    expect(Modulo::where('sistema_id', $sistema->id)->where('nome', 'Atributos')->exists())->toBeFalse();
});

test('modulo sem papel_catalogo explicito ainda e identificado pelo nome (convencao antiga)', function () {
    [, $sistema] = criarSistemaComCriador();

    $classes = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'classes']);
    $outroCatalogo = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Itens']);

    expect($classes->papel_catalogo)->toBeNull()
        ->and($classes->ehClasse())->toBeTrue()
        ->and($outroCatalogo->ehClasse())->toBeFalse();
});

test('papel_catalogo explicito vence mesmo se o nome nao bater com a convencao antiga', function () {
    [, $sistema] = criarSistemaComCriador();

    $modulo = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Linhagens', 'papel_catalogo' => 'raca']);

    expect($modulo->ehRaca())->toBeTrue()
        ->and($modulo->ehClasse())->toBeFalse();
});

// ── Modulo::usaNivelDoItemEscolhido() ────────────────────────────────────────

test('modulo classe usa nivel do item escolhido, mesmo sem nenhum campo tabela', function () {
    [, $sistema] = criarSistemaComCriador();
    $classes = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'classes'])->load('campos');

    expect($classes->usaNivelDoItemEscolhido())->toBeTrue();
});

test('modulo catalogo comum com campo modo=tabela usa nivel do item escolhido', function () {
    [, $sistema] = criarSistemaComCriador();
    $antecedentes = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Antecedentes']);
    Campo::create(['modulo_id' => $antecedentes->id, 'nome' => 'Bônus', 'tipo' => 'numero', 'modo' => 'tabela', 'ordem' => 1]);

    expect($antecedentes->load('campos')->usaNivelDoItemEscolhido())->toBeTrue();
});

test('modulo catalogo comum sem campo tabela e sem ser classe nao usa nivel do item escolhido', function () {
    [, $sistema] = criarSistemaComCriador();
    $habilidades = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Habilidades']);
    Campo::create(['modulo_id' => $habilidades->id, 'nome' => 'Nivel', 'tipo' => 'numero', 'ordem' => 1]);
    Campo::create(['modulo_id' => $habilidades->id, 'nome' => 'Gasto', 'tipo' => 'texto', 'ordem' => 2]);

    expect($habilidades->load('campos')->usaNivelDoItemEscolhido())->toBeFalse();
});

test('ficha do jogador esconde o input de nivel pra item de modulo que nao usa esse nivel', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $habilidades = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Habilidades']);
    $gasto = Campo::create(['modulo_id' => $habilidades->id, 'nome' => 'Gasto', 'tipo' => 'texto', 'ordem' => 1]);
    $golpe = ModuloConteudo::create([
        'modulo_id' => $habilidades->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Golpe Certeiro', 'visibilidade' => 'publico',
        'data_json' => [$gasto->id => '1PM'],
    ]);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $ficha->conteudos()->attach($golpe->id);
    $this->actingAs($jogadorUser);

    Livewire::test(FichaEditor::class, ['ficha' => $ficha])
        ->assertSee('Golpe Certeiro')
        ->assertDontSee('placeholder="nível"', false)
        ->assertDontSee('placeholder="nível (opcional)"', false);
});

test('ficha do jogador continua mostrando o input de nivel pra item de modulo classe', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $classes = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'classes']);
    $guerreiro = ModuloConteudo::create([
        'modulo_id' => $classes->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Guerreiro', 'visibilidade' => 'publico',
    ]);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $ficha->conteudos()->attach($guerreiro->id, ['level' => 3]);
    $this->actingAs($jogadorUser);

    Livewire::test(FichaEditor::class, ['ficha' => $ficha])
        ->assertSee('placeholder="nível"', false);
});

// ── Modulo::ordenarConteudos() ───────────────────────────────────────────────

test('sem campo de ordenacao configurado, ordena por nome (padrao de sempre)', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $habilidades = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Habilidades'])->load('ordenarConteudoPorCampo');
    $z = ModuloConteudo::create(['modulo_id' => $habilidades->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Zarpada', 'visibilidade' => 'publico']);
    $a = ModuloConteudo::create(['modulo_id' => $habilidades->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Ataque', 'visibilidade' => 'publico']);

    $ordenado = $habilidades->ordenarConteudos(collect([$z, $a]));

    expect($ordenado->pluck('nome')->all())->toBe(['Ataque', 'Zarpada']);
});

test('com campo numero configurado, ordena numericamente e manda item sem valor pro fim', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $habilidades = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Habilidades']);
    $nivel = Campo::create(['modulo_id' => $habilidades->id, 'nome' => 'Nivel', 'tipo' => 'numero', 'ordem' => 1]);
    $habilidades->update(['ordenar_conteudo_por_campo_id' => $nivel->id]);
    $habilidades->load('ordenarConteudoPorCampo');

    $nivel3 = ModuloConteudo::create(['modulo_id' => $habilidades->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Golpe Final', 'visibilidade' => 'publico', 'data_json' => [$nivel->id => 3]]);
    $nivel1 = ModuloConteudo::create(['modulo_id' => $habilidades->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Investida', 'visibilidade' => 'publico', 'data_json' => [$nivel->id => 1]]);
    $semNivel = ModuloConteudo::create(['modulo_id' => $habilidades->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Aparência', 'visibilidade' => 'publico']);

    $ordenado = $habilidades->ordenarConteudos(collect([$nivel3, $nivel1, $semNivel]));

    expect($ordenado->pluck('nome')->all())->toBe(['Investida', 'Golpe Final', 'Aparência']);
});

test('criador escolhe campo de ordenacao pela CamposManager e o valor persiste', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $this->actingAs($criadorUser);
    $habilidades = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Habilidades']);
    $nivel = Campo::create(['modulo_id' => $habilidades->id, 'nome' => 'Nivel', 'tipo' => 'numero', 'ordem' => 1]);

    Livewire::test(CamposManager::class, ['modulo' => $habilidades])
        ->set('ordenarConteudoPorCampoId', $nivel->id);

    expect($habilidades->fresh()->ordenar_conteudo_por_campo_id)->toBe($nivel->id);
});

test('ficha do jogador lista habilidades disponiveis e ja escolhidas por nivel quando configurado', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $habilidades = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Habilidades']);
    $nivel = Campo::create(['modulo_id' => $habilidades->id, 'nome' => 'Nivel', 'tipo' => 'numero', 'ordem' => 1]);
    $habilidades->update(['ordenar_conteudo_por_campo_id' => $nivel->id]);

    $golpeNivel3 = ModuloConteudo::create(['modulo_id' => $habilidades->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Golpe Final', 'visibilidade' => 'publico', 'data_json' => [$nivel->id => 3]]);
    $golpeNivel1 = ModuloConteudo::create(['modulo_id' => $habilidades->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Investida', 'visibilidade' => 'publico', 'data_json' => [$nivel->id => 1]]);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $ficha->conteudos()->attach($golpeNivel3->id);
    $this->actingAs($jogadorUser);

    $componente = Livewire::test(FichaEditor::class, ['ficha' => $ficha]);

    // já escolhida (Golpe Final, nível 3) e disponível (Investida, nível 1)
    // continuam aparecendo -- a asserção real de ordem é feita direto no
    // Modulo::ordenarConteudos() acima; aqui só confirma que a página
    // renderiza sem erro com um campo de ordenação configurado.
    $componente->assertSee('Golpe Final')->assertSee('Investida');
});

// ── Modulo::agruparConteudosEmSecoes() ───────────────────────────────────────

test('sem campo de ordenacao, agrupa tudo numa secao so (chave null)', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $habilidades = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Habilidades'])->load('ordenarConteudoPorCampo');
    $a = ModuloConteudo::create(['modulo_id' => $habilidades->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Investida', 'visibilidade' => 'publico']);

    $secoes = $habilidades->agruparConteudosEmSecoes(collect([$a]));

    expect($secoes->keys()->all())->toBe([''])
        ->and($secoes['']->pluck('nome')->all())->toBe(['Investida']);
});

test('com campo numero configurado, agrupa uma secao por nivel distinto, item sem valor numa secao propria no fim', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $habilidades = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Habilidades']);
    $nivel = Campo::create(['modulo_id' => $habilidades->id, 'nome' => 'Nivel', 'tipo' => 'numero', 'ordem' => 1]);
    $habilidades->update(['ordenar_conteudo_por_campo_id' => $nivel->id]);
    $habilidades->load('ordenarConteudoPorCampo');

    $zarpada2 = ModuloConteudo::create(['modulo_id' => $habilidades->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Zarpada', 'visibilidade' => 'publico', 'data_json' => [$nivel->id => 2]]);
    $ataque1 = ModuloConteudo::create(['modulo_id' => $habilidades->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Ataque', 'visibilidade' => 'publico', 'data_json' => [$nivel->id => 1]]);
    $bloqueio1 = ModuloConteudo::create(['modulo_id' => $habilidades->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Bloqueio', 'visibilidade' => 'publico', 'data_json' => [$nivel->id => 1]]);
    $semNivel = ModuloConteudo::create(['modulo_id' => $habilidades->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Rever Isso', 'visibilidade' => 'publico']);

    $secoes = $habilidades->agruparConteudosEmSecoes(collect([$zarpada2, $ataque1, $bloqueio1, $semNivel]));

    expect($secoes->keys()->all())->toBe(['Nivel: 1', 'Nivel: 2', 'Sem Nivel'])
        // dentro da secao "Nivel: 1", os itens ficam em ordem alfabetica
        ->and($secoes['Nivel: 1']->pluck('nome')->all())->toBe(['Ataque', 'Bloqueio'])
        ->and($secoes['Nivel: 2']->pluck('nome')->all())->toBe(['Zarpada'])
        ->and($secoes['Sem Nivel']->pluck('nome')->all())->toBe(['Rever Isso']);
});

test('ficha do jogador mostra optgroup por nivel no seletor de habilidades disponiveis', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $habilidades = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Habilidades']);
    $nivel = Campo::create(['modulo_id' => $habilidades->id, 'nome' => 'Nivel', 'tipo' => 'numero', 'ordem' => 1]);
    $habilidades->update(['ordenar_conteudo_por_campo_id' => $nivel->id]);

    ModuloConteudo::create(['modulo_id' => $habilidades->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Investida', 'visibilidade' => 'publico', 'data_json' => [$nivel->id => 1]]);
    ModuloConteudo::create(['modulo_id' => $habilidades->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Zarpada', 'visibilidade' => 'publico', 'data_json' => [$nivel->id => 2]]);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $this->actingAs($jogadorUser);

    Livewire::test(FichaEditor::class, ['ficha' => $ficha])
        ->assertSee('<optgroup label="Nivel: 1"', false)
        ->assertSee('<optgroup label="Nivel: 2"', false)
        ->assertSee('Investida')
        ->assertSee('Zarpada');
});

// ── Campo::TIPO_REFERENCIA ───────────────────────────────────────────────────

test('criador cria campo do tipo referencia apontando pra outro modulo', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $classes = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Classes']);
    $magias = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Magias']);
    $this->actingAs($criadorUser);

    Livewire::test(CamposManager::class, ['modulo' => $classes])
        ->set('novoNome', 'Magias Iniciais')
        ->set('novoTipo', 'referencia')
        ->set('novoReferenciaModuloId', $magias->id)
        ->set('novoMultiplo', true)
        ->call('adicionar');

    $campo = Campo::where('modulo_id', $classes->id)->first();
    expect($campo->tipo)->toBe('referencia');
    expect($campo->referencia_modulo_id)->toBe($magias->id);
    expect($campo->multiplo)->toBeTrue();
});

test('campo referencia sem escolher o modulo alvo nao valida', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $classes = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Classes']);
    $this->actingAs($criadorUser);

    Livewire::test(CamposManager::class, ['modulo' => $classes])
        ->set('novoNome', 'Campo Quebrado')
        ->set('novoTipo', 'referencia')
        ->call('adicionar')
        ->assertHasErrors('novoReferenciaModuloId');

    expect(Campo::where('modulo_id', $classes->id)->count())->toBe(0);
});

test('conteudo com campo referencia multiplo guarda lista de ids e resolve nomes na exibicao', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $classes = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Classes']);
    $magias = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Magias']);
    $this->actingAs($criadorUser);

    $bola = ModuloConteudo::create(['modulo_id' => $magias->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Bola de Fogo', 'visibilidade' => 'publico']);
    $mago = ModuloConteudo::create(['modulo_id' => $magias->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Mísseis Mágicos', 'visibilidade' => 'publico']);

    $campo = Campo::create([
        'modulo_id' => $classes->id, 'nome' => 'Magias Iniciais', 'tipo' => 'referencia',
        'referencia_modulo_id' => $magias->id, 'multiplo' => true, 'ordem' => 1,
    ]);

    $response = $this->post(route('criador.sistemas.modulos.conteudos.store', [$sistema, $classes]), [
        'nome' => 'Mago', 'visibilidade' => 'publico',
        'campos' => [$campo->id => [$bola->id, $mago->id]],
    ]);

    $conteudo = ModuloConteudo::where('nome', 'Mago')->first();
    $response->assertRedirect(route('criador.sistemas.modulos.conteudos.show', [$sistema, $classes, $conteudo]));

    expect($conteudo->data_json[$campo->id])->toBe([$bola->id, $mago->id]);

    $this->get(route('criador.sistemas.modulos.conteudos.show', [$sistema, $classes, $conteudo]))
        ->assertOk()
        ->assertSee('Bola de Fogo')
        ->assertSee('Mísseis Mágicos');
});

test('conteudo com campo referencia unica guarda 1 id so', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $classes = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Classes']);
    $magias = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Magias']);
    $this->actingAs($criadorUser);

    $bola = ModuloConteudo::create(['modulo_id' => $magias->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Bola de Fogo', 'visibilidade' => 'publico']);

    $campo = Campo::create([
        'modulo_id' => $classes->id, 'nome' => 'Magia Assinatura', 'tipo' => 'referencia',
        'referencia_modulo_id' => $magias->id, 'multiplo' => false, 'ordem' => 1,
    ]);

    $this->post(route('criador.sistemas.modulos.conteudos.store', [$sistema, $classes]), [
        'nome' => 'Mago', 'visibilidade' => 'publico',
        'campos' => [$campo->id => $bola->id],
    ]);

    $conteudo = ModuloConteudo::where('nome', 'Mago')->first();
    expect($conteudo->data_json[$campo->id])->toBe($bola->id);
});

// ── guarda de exclusão de módulo referenciado ────────────────────────────────

test('nao deixa excluir modulo referenciado por um campo de outro modulo', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $classes = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Classes']);
    $magias = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Magias']);
    Campo::create(['modulo_id' => $classes->id, 'nome' => 'Magias', 'tipo' => 'referencia', 'referencia_modulo_id' => $magias->id, 'ordem' => 1]);
    $this->actingAs($criadorUser);

    $this->delete(route('criador.sistemas.modulos.destroy', [$sistema, $magias]))
        ->assertRedirect();

    expect(Modulo::find($magias->id))->not->toBeNull();

    Livewire::test(ModulosIndex::class, ['sistema' => $sistema])
        ->call('confirmarExclusao', $magias->id, $magias->nome)
        ->call('excluir');

    expect(Modulo::find($magias->id))->not->toBeNull();
});

// ── Modulo::ordem ────────────────────────────────────────────────────────────

test('modulo criado via formulario recebe a proxima ordem sequencial', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $this->actingAs($criadorUser);

    $this->post(route('criador.sistemas.modulos.store', $sistema), ['nome' => 'Primeiro', 'papel' => 'catalogo']);
    $this->post(route('criador.sistemas.modulos.store', $sistema), ['nome' => 'Segundo', 'papel' => 'catalogo']);

    $modulos = $sistema->modulos()->get();
    expect($modulos->firstWhere('nome', 'Primeiro')->ordem)->toBe(1);
    expect($modulos->firstWhere('nome', 'Segundo')->ordem)->toBe(2);
});

test('mover sobe um modulo, trocando de lugar com o anterior', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $a = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'A', 'ordem' => 1]);
    $b = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'B', 'ordem' => 2]);
    $c = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'C', 'ordem' => 3]);
    $this->actingAs($criadorUser);

    Livewire::test(ModulosIndex::class, ['sistema' => $sistema])
        ->call('mover', $b->id, 'up');

    expect($a->fresh()->ordem)->toBe(2);
    expect($b->fresh()->ordem)->toBe(1);
    expect($c->fresh()->ordem)->toBe(3);

    $ordenados = $sistema->modulos()->pluck('nome');
    expect($ordenados->all())->toBe(['B', 'A', 'C']);
});

test('mover nao faz nada quando ja esta no limite (primeiro pra cima, ultimo pra baixo)', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $a = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'A', 'ordem' => 1]);
    $b = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'B', 'ordem' => 2]);
    $this->actingAs($criadorUser);

    $component = Livewire::test(ModulosIndex::class, ['sistema' => $sistema]);
    $component->call('mover', $a->id, 'up');
    $component->call('mover', $b->id, 'down');

    expect($a->fresh()->ordem)->toBe(1);
    expect($b->fresh()->ordem)->toBe(2);
});

test('ficha do jogador exibe os modulos papel=ficha na ordem configurada, nao alfabetica', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    // nomes de propósito fora de ordem alfabética em relação à ordem numérica
    Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Zelo', 'papel' => 'ficha', 'ordem' => 1]);
    Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Astucia', 'papel' => 'ficha', 'ordem' => 2]);
    $jogadorUser = User::factory()->create();
    $ficha = Ficha::create(['jogador_id' => $jogadorUser->jogador->id, 'nome' => 'Herói', 'sistema_id' => $sistema->id]);

    $ordem = $ficha->modulosFicha()->pluck('nome');

    expect($ordem->all())->toBe(['Zelo', 'Astucia']);
});

// ── Modulo::visivel_para_jogador (módulo "só pra mestre") ───────────────────

test('modulo catalogo marcado como so mestre nao aparece na ficha do jogador', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Criaturas', 'papel' => 'catalogo', 'visivel_para_jogador' => false]);
    Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Itens', 'papel' => 'catalogo']);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $this->actingAs($jogadorUser);

    Livewire::test(FichaEditor::class, ['ficha' => $ficha])
        ->assertDontSee('Criaturas')
        ->assertSee('Itens');
});

test('novo modulo nasce visivel ao jogador por padrao', function () {
    [, $sistema] = criarSistemaComCriador();

    $modulo = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Magias', 'papel' => 'catalogo']);

    expect($modulo->visivel_para_jogador)->toBeTrue();
});

test('marcar modulo como papel=ficha via update sempre volta visivel_para_jogador pra true', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $this->actingAs($criadorUser);
    $modulo = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Criaturas', 'papel' => 'catalogo', 'visivel_para_jogador' => false]);

    $this->put(route('criador.sistemas.modulos.update', [$sistema, $modulo]), [
        'nome' => 'Criaturas', 'papel' => 'ficha',
    ]);

    expect($modulo->fresh()->visivel_para_jogador)->toBeTrue();
});

test('alternarVisivelParaJogador nao faz nada em modulo papel=ficha', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $modulo = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $this->actingAs($criadorUser);

    Livewire::test(ModulosIndex::class, ['sistema' => $sistema])
        ->call('alternarVisivelParaJogador', $modulo->id);

    expect($modulo->fresh()->visivel_para_jogador)->toBeTrue();
});

// ── Ficha: CRUD e autorização ────────────────────────────────────────────────

test('jogador so consegue criar personagem pra sistema publico', function () {
    [, $sistemaPublico] = criarSistemaComCriador(publico: true, nome: 'Sistema Público');
    [, $sistemaPrivado] = criarSistemaComCriador(publico: false, nome: 'Sistema Privado');
    $jogadorUser = User::factory()->create();
    $this->actingAs($jogadorUser);

    $this->get(route('jogador.personagens.create'))
        ->assertOk()
        ->assertSee($sistemaPublico->nome)
        ->assertDontSee($sistemaPrivado->nome);

    $this->post(route('jogador.personagens.store'), ['nome' => 'Herói', 'sistema_id' => $sistemaPrivado->id])
        ->assertNotFound();

    expect(Ficha::where('nome', 'Herói')->count())->toBe(0);

    $this->post(route('jogador.personagens.store'), ['nome' => 'Herói', 'sistema_id' => $sistemaPublico->id])
        ->assertRedirect();

    expect(Ficha::where('nome', 'Herói')->first()?->sistema_id)->toBe($sistemaPublico->id);
});

test('dono de um sistema privado consegue criar personagem de teste pra ele mesmo, como jogador', function () {
    // Mesma conta pode ser Criador E Jogador ao mesmo tempo (papéis
    // diferentes, ver VisaoController) -- o dono de um sistema homebrew
    // ainda não publicado precisa poder testar criando um personagem
    // pra ele, sem publicar antes da hora nem precisar de uma campanha
    // só pra isso.
    [$donoUser, $sistemaPrivado] = criarSistemaComCriador(publico: false, nome: 'Sistema Homebrew Privado');
    $this->actingAs($donoUser);

    $this->get(route('jogador.personagens.create'))
        ->assertOk()
        ->assertSee('Sistema Homebrew Privado');

    $this->post(route('jogador.personagens.store'), ['nome' => 'Herói de Teste', 'sistema_id' => $sistemaPrivado->id])
        ->assertRedirect();

    expect(Ficha::where('nome', 'Herói de Teste')->first()?->sistema_id)->toBe($sistemaPrivado->id);
});

test('colaborador de um sistema privado tambem consegue criar personagem pra ele', function () {
    [$donoUser, $sistemaPrivado] = criarSistemaComCriador(publico: false, nome: 'Sistema Colaborativo');
    $colaboradorUser = User::factory()->create();
    $sistemaPrivado->colaboradores()->attach($colaboradorUser->criador->id);
    $this->actingAs($colaboradorUser);

    $this->get(route('jogador.personagens.create'))
        ->assertOk()
        ->assertSee('Sistema Colaborativo');

    $this->post(route('jogador.personagens.store'), ['nome' => 'Herói Colaborador', 'sistema_id' => $sistemaPrivado->id])
        ->assertRedirect();

    expect(Ficha::where('nome', 'Herói Colaborador')->first()?->sistema_id)->toBe($sistemaPrivado->id);
});

test('outro criador (sem relacao nenhuma) continua sem conseguir usar sistema privado alheio', function () {
    [, $sistemaPrivado] = criarSistemaComCriador(publico: false, nome: 'Sistema Privado de Outro');
    [$outroCriadorUser] = criarSistemaComCriador(publico: true, nome: 'Sistema do Outro Criador');
    $this->actingAs($outroCriadorUser);

    $this->get(route('jogador.personagens.create'))
        ->assertOk()
        ->assertDontSee('Sistema Privado de Outro');

    $this->post(route('jogador.personagens.store'), ['nome' => 'Intruso', 'sistema_id' => $sistemaPrivado->id])
        ->assertNotFound();

    expect(Ficha::where('nome', 'Intruso')->count())->toBe(0);
});

test('jogador nao acessa nem exclui ficha de outro jogador', function () {
    [, $sistema] = criarSistemaComCriador();
    $dono = User::factory()->create();
    $outro = User::factory()->create();
    $ficha = $dono->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Segredo']);

    $this->actingAs($outro);

    $this->get(route('jogador.personagens.edit', $ficha))->assertForbidden();
    $this->delete(route('jogador.personagens.destroy', $ficha))->assertForbidden();

    expect(Ficha::find($ficha->id))->not->toBeNull();
});

test('jogador exclui a propria ficha', function () {
    [, $sistema] = criarSistemaComCriador();
    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Descartável']);
    $this->actingAs($jogadorUser);

    $this->delete(route('jogador.personagens.destroy', $ficha))->assertRedirect(route('jogador.personagens.index'));

    expect(Ficha::find($ficha->id))->toBeNull();
});

// ── Ficha criada a partir do botão "Criar Personagem" de uma campanha ───────

function criarCampanhaParaFicha(Sistema $sistema, User $jogadorUser): Campanha
{
    $mestreUser = User::factory()->create();
    $campanha = Campanha::create(['mestre_id' => $mestreUser->mestre->id, 'sistema_id' => $sistema->id, 'nome' => 'Campanha Teste']);
    CampanhaJogador::create(['campanha_id' => $campanha->id, 'jogador_id' => $jogadorUser->jogador->id]);

    return $campanha;
}

test('tela de criar personagem via campanha_id trava o sistema no da campanha', function () {
    [, $sistema] = criarSistemaComCriador(nome: 'Sistema da Campanha');
    [, $outroSistema] = criarSistemaComCriador(nome: 'Outro Sistema');
    $jogadorUser = User::factory()->create();
    $campanha = criarCampanhaParaFicha($sistema, $jogadorUser);
    $this->actingAs($jogadorUser);

    $this->get(route('jogador.personagens.create', ['campanha_id' => $campanha->id]))
        ->assertOk()
        ->assertSee($campanha->nome)
        ->assertSee('Sistema da Campanha')
        ->assertDontSee('Outro Sistema');
});

test('tela de criar personagem via campanha_id renderiza o formulario mesmo sem NENHUM sistema publico', function () {
    // Bug real: a tela usava "$sistemas (lista pública) vazia" como
    // condição pra mostrar "nenhum sistema disponível" -- só que vindo de
    // uma campanha, o sistema já está determinado por ela (pode ser
    // privado), então a lista pública ficar vazia é irrelevante nesse
    // fluxo. Sem essa correção, um jogador de uma campanha com sistema
    // homebrew privado via o formulário inteiro escondido atrás de uma
    // mensagem de erro sem sentido, mesmo o sistema certo já estando
    // determinado.
    [, $sistemaPrivado] = criarSistemaComCriador(publico: false, nome: 'Sistema Homebrew Privado');
    $jogadorUser = User::factory()->create();
    $campanha = criarCampanhaParaFicha($sistemaPrivado, $jogadorUser);
    $this->actingAs($jogadorUser);

    $this->get(route('jogador.personagens.create', ['campanha_id' => $campanha->id]))
        ->assertOk()
        ->assertSee('Sistema Homebrew Privado')
        ->assertDontSee('Nenhum sistema público disponível');
});

test('criar personagem com campanha_id vincula automaticamente como o personagem do jogador nessa campanha', function () {
    [, $sistema] = criarSistemaComCriador();
    $jogadorUser = User::factory()->create();
    $campanha = criarCampanhaParaFicha($sistema, $jogadorUser);
    $this->actingAs($jogadorUser);

    $this->post(route('jogador.personagens.store'), [
        'nome' => 'Herói da Campanha',
        'sistema_id' => $sistema->id,
        'campanha_id' => $campanha->id,
    ])->assertRedirect();

    $ficha = Ficha::where('nome', 'Herói da Campanha')->first();
    expect($ficha)->not->toBeNull();

    $vinculo = CampanhaJogador::where('campanha_id', $campanha->id)->where('jogador_id', $jogadorUser->jogador->id)->first();
    expect($vinculo->ficha_id)->toBe($ficha->id);
});

test('campanha_id de campanha que o jogador nao participa e ignorado, ficha criada mas sem vinculo', function () {
    [, $sistema] = criarSistemaComCriador();
    $jogadorUser = User::factory()->create();
    $outroJogadorUser = User::factory()->create();
    $campanha = criarCampanhaParaFicha($sistema, $outroJogadorUser); // jogadorUser NÃO participa
    $this->actingAs($jogadorUser);

    $this->post(route('jogador.personagens.store'), [
        'nome' => 'Intruso',
        'sistema_id' => $sistema->id,
        'campanha_id' => $campanha->id,
    ])->assertRedirect();

    expect(Ficha::where('nome', 'Intruso')->exists())->toBeTrue();
    $vinculoAlheio = CampanhaJogador::where('campanha_id', $campanha->id)->where('jogador_id', $outroJogadorUser->jogador->id)->first();
    expect($vinculoAlheio->ficha_id)->toBeNull();
});

test('criar personagem com campanha_id nunca sobrescreve um vinculo que ja existia', function () {
    [, $sistema] = criarSistemaComCriador();
    $jogadorUser = User::factory()->create();
    $campanha = criarCampanhaParaFicha($sistema, $jogadorUser);
    $fichaAntiga = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Antigo']);
    CampanhaJogador::where('campanha_id', $campanha->id)->where('jogador_id', $jogadorUser->jogador->id)->update(['ficha_id' => $fichaAntiga->id]);
    $this->actingAs($jogadorUser);

    $this->post(route('jogador.personagens.store'), [
        'nome' => 'Novo',
        'sistema_id' => $sistema->id,
        'campanha_id' => $campanha->id,
    ])->assertRedirect();

    $vinculo = CampanhaJogador::where('campanha_id', $campanha->id)->where('jogador_id', $jogadorUser->jogador->id)->first();
    expect($vinculo->ficha_id)->toBe($fichaAntiga->id);
});

test('jogador consegue criar personagem via campanha_id mesmo quando o sistema da campanha e PRIVADO', function () {
    // Bug real: a tela "Criar Personagem" (?campanha_id=X) trava o
    // <select> no sistema da campanha mesmo que ele seja privado (o
    // jogador já participa da campanha, então já devia poder ver/usar
    // esse sistema) -- mas o store() só aceitava `Sistema::publicos()`,
    // ignorando esse caso. Um mestre pode perfeitamente criar uma
    // campanha com um sistema homebrew PRIVADO (CampanhaController::
    // create() já permite: público OU sistema do próprio mestre) -- todo
    // jogador dessa campanha ficava incapaz de criar personagem pelo
    // fluxo normal, caindo num 404 sem explicação nenhuma.
    [, $sistemaPrivado] = criarSistemaComCriador(publico: false, nome: 'Sistema Homebrew Privado');
    criarSistemaComCriador(publico: true, nome: 'Outro Sistema Público Qualquer'); // garante que $sistemas (lista pública) não fica vazia
    $jogadorUser = User::factory()->create();
    $campanha = criarCampanhaParaFicha($sistemaPrivado, $jogadorUser);
    $this->actingAs($jogadorUser);

    $this->get(route('jogador.personagens.create', ['campanha_id' => $campanha->id]))
        ->assertOk()
        ->assertSee('Sistema Homebrew Privado');

    $this->post(route('jogador.personagens.store'), [
        'nome' => 'Herói Homebrew',
        'sistema_id' => $sistemaPrivado->id,
        'campanha_id' => $campanha->id,
    ])->assertRedirect();

    $ficha = Ficha::where('nome', 'Herói Homebrew')->first();
    expect($ficha)->not->toBeNull();
    expect($ficha->sistema_id)->toBe($sistemaPrivado->id);

    $vinculo = CampanhaJogador::where('campanha_id', $campanha->id)->where('jogador_id', $jogadorUser->jogador->id)->first();
    expect($vinculo->ficha_id)->toBe($ficha->id);
});

test('tela "minha campanha" mostra botao criar personagem so quando o jogador ainda nao tem um nesta campanha', function () {
    [, $sistema] = criarSistemaComCriador();
    $jogadorUser = User::factory()->create();
    $campanha = criarCampanhaParaFicha($sistema, $jogadorUser);
    $this->actingAs($jogadorUser);

    $this->get(route('jogador.campanhas.show', $campanha))
        ->assertOk()
        ->assertSee('Criar Personagem');

    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Já Tenho']);
    CampanhaJogador::where('campanha_id', $campanha->id)->where('jogador_id', $jogadorUser->jogador->id)->update(['ficha_id' => $ficha->id]);

    $this->get(route('jogador.campanhas.show', $campanha))
        ->assertOk()
        ->assertDontSee('Criar Personagem');
});

// ── FichaEditor: atributos e conteúdos ───────────────────────────────────────

test('jogador preenche atributos de ficha (modulo papel=ficha) de tipos diferentes', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $campoForca = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Força', 'tipo' => 'numero', 'ordem' => 1]);
    $campoInspirado = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Inspirado', 'tipo' => 'booleano', 'ordem' => 2]);
    $campoAlcunha = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Alcunha', 'tipo' => 'texto', 'ordem' => 3]);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $this->actingAs($jogadorUser);

    Livewire::test(FichaEditor::class, ['ficha' => $ficha])
        ->set("valoresCampos.{$campoForca->id}", 16)
        ->set("valoresCampos.{$campoInspirado->id}", true)
        ->set("valoresCampos.{$campoAlcunha->id}", 'O Destemido')
        ->call('salvarAtributos');

    expect(FichaCampo::where('ficha_id', $ficha->id)->where('campo_id', $campoForca->id)->first()->valor)->toBe('16');
    expect(FichaCampo::where('ficha_id', $ficha->id)->where('campo_id', $campoInspirado->id)->first()->valor)->toBe('1');
    expect(FichaCampo::where('ficha_id', $ficha->id)->where('campo_id', $campoAlcunha->id)->first()->valor)->toBe('O Destemido');
});

test('deixar um atributo vazio remove o valor salvo em vez de gravar string vazia', function () {
    [, $sistema] = criarSistemaComCriador();
    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $campo = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Alcunha', 'tipo' => 'texto', 'ordem' => 1]);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $this->actingAs($jogadorUser);

    $editor = Livewire::test(FichaEditor::class, ['ficha' => $ficha]);
    $editor->set("valoresCampos.{$campo->id}", 'Algo')->call('salvarAtributos');
    expect(FichaCampo::where('ficha_id', $ficha->id)->where('campo_id', $campo->id)->exists())->toBeTrue();

    $editor->set("valoresCampos.{$campo->id}", '')->call('salvarAtributos');
    expect(FichaCampo::where('ficha_id', $ficha->id)->where('campo_id', $campo->id)->exists())->toBeFalse();
});

test('jogador adiciona e remove um conteudo de catalogo com nivel', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $classes = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Classes']);
    $guerreiro = ModuloConteudo::create(['modulo_id' => $classes->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Guerreiro', 'visibilidade' => 'publico']);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $this->actingAs($jogadorUser);

    $editor = Livewire::test(FichaEditor::class, ['ficha' => $ficha]);
    $editor->set("novoConteudoId.{$classes->id}", $guerreiro->id)
        ->set("novoNivel.{$classes->id}", 3)
        ->call('adicionarConteudo', $classes->id);

    $pivot = $ficha->conteudos()->where('modulo_conteudo_id', $guerreiro->id)->first();
    expect($pivot)->not->toBeNull();
    expect($pivot->pivot->level)->toBe(3);

    $editor->call('atualizarNivel', $guerreiro->id, 5);
    expect($ficha->conteudos()->where('modulo_conteudo_id', $guerreiro->id)->first()->pivot->level)->toBe(5);

    $editor->call('removerConteudo', $guerreiro->id);
    expect($ficha->conteudos()->where('modulo_conteudo_id', $guerreiro->id)->exists())->toBeFalse();
});

test('jogador nao consegue adicionar conteudo privado de outro criador na ficha', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $classes = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Classes']);
    $secreto = ModuloConteudo::create(['modulo_id' => $classes->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Homebrew Secreto', 'visibilidade' => 'privado']);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $this->actingAs($jogadorUser);

    $editor = Livewire::test(FichaEditor::class, ['ficha' => $ficha]);
    $editor->set("novoConteudoId.{$classes->id}", $secreto->id);

    // findOrFail() dentro de uma action do Livewire propaga a exceção de
    // verdade pro teste, não vira uma resposta 404 assertável (diferente
    // de abort_if(), que o Livewire::test converte em resposta) -- mesmo
    // comportamento já visto em carregarLayoutSalvo (MesaVirtualBoard).
    expect(fn () => $editor->call('adicionarConteudo', $classes->id))
        ->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);

    expect($ficha->conteudos()->where('modulo_conteudo_id', $secreto->id)->exists())->toBeFalse();
});

// ── Conteúdo visibilidade=campanha na ficha vinculada (Gap 2) ───────────────

/**
 * Vincula $ficha a uma nova Campanha (criando o mestre e a campanha) via
 * CampanhaJogador.ficha_id -- o único jeito que uma ficha "sabe" de qual
 * campanha ela é hoje (não existe FK direta em fichas). Ver Ficha::
 * campanhas() e FichaEditor::visibilidadesPermitidas().
 */
function vincularFichaAUmaCampanha(Ficha $ficha): Campanha
{
    $mestreUser = User::factory()->create();
    $campanha = Campanha::create([
        'mestre_id' => $mestreUser->mestre->id,
        'sistema_id' => $ficha->sistema_id,
        'nome' => 'Campanha Teste',
        'status' => Campanha::STATUS_ATIVA,
    ]);

    CampanhaJogador::create([
        'campanha_id' => $campanha->id,
        'jogador_id' => $ficha->jogador_id,
        'ficha_id' => $ficha->id,
    ]);

    return $campanha;
}

test('ficha sem campanha vinculada nao ve conteudo visibilidade=campanha', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $classes = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Classes']);
    $daCampanha = ModuloConteudo::create(['modulo_id' => $classes->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Herdeiro do Reino', 'visibilidade' => 'campanha']);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $this->actingAs($jogadorUser);

    $editor = Livewire::test(FichaEditor::class, ['ficha' => $ficha])
        ->assertDontSee('Herdeiro do Reino');

    $editor->set("novoConteudoId.{$classes->id}", $daCampanha->id);
    expect(fn () => $editor->call('adicionarConteudo', $classes->id))
        ->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
});

test('ficha vinculada a uma campanha consegue adicionar conteudo visibilidade=campanha', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $classes = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Classes']);
    $daCampanha = ModuloConteudo::create(['modulo_id' => $classes->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Herdeiro do Reino', 'visibilidade' => 'campanha']);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    vincularFichaAUmaCampanha($ficha);
    $this->actingAs($jogadorUser);

    Livewire::test(FichaEditor::class, ['ficha' => $ficha])
        ->assertSee('Herdeiro do Reino')
        ->set("novoConteudoId.{$classes->id}", $daCampanha->id)
        ->call('adicionarConteudo', $classes->id);

    expect($ficha->conteudos()->where('modulo_conteudo_id', $daCampanha->id)->exists())->toBeTrue();
});

test('conteudo privado continua bloqueado mesmo com ficha vinculada a uma campanha', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $classes = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Classes']);
    $secreto = ModuloConteudo::create(['modulo_id' => $classes->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Homebrew Secreto', 'visibilidade' => 'privado']);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    vincularFichaAUmaCampanha($ficha);
    $this->actingAs($jogadorUser);

    $editor = Livewire::test(FichaEditor::class, ['ficha' => $ficha])
        ->assertDontSee('Homebrew Secreto');

    $editor->set("novoConteudoId.{$classes->id}", $secreto->id);
    expect(fn () => $editor->call('adicionarConteudo', $classes->id))
        ->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);

    expect($ficha->conteudos()->where('modulo_conteudo_id', $secreto->id)->exists())->toBeFalse();
});

test('campo tipo referencia na propria ficha tambem enxerga opcoes visibilidade=campanha quando vinculada', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $divindades = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Divindades']);
    $campo = Campo::create([
        'modulo_id' => $atributos->id, 'nome' => 'Divindade', 'tipo' => 'referencia',
        'referencia_modulo_id' => $divindades->id, 'multiplo' => false, 'ordem' => 1,
    ]);
    $daCampanha = ModuloConteudo::create(['modulo_id' => $divindades->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Deus Esquecido', 'visibilidade' => 'campanha']);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    vincularFichaAUmaCampanha($ficha);
    $this->actingAs($jogadorUser);

    $editor = Livewire::test(FichaEditor::class, ['ficha' => $ficha]);

    expect($editor->viewData('opcoesReferenciaPorCampo')[$campo->id]->pluck('id'))->toContain($daCampanha->id);
});

test('outro jogador nao acessa o editor de ficha de quem nao e dono', function () {
    [, $sistema] = criarSistemaComCriador();
    $dono = User::factory()->create();
    $outro = User::factory()->create();
    $ficha = $dono->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Segredo']);

    $this->actingAs($outro);

    Livewire::test(FichaEditor::class, ['ficha' => $ficha])->assertSee('Forbidden');
});

// ── Campo::MODO_FORMULA ──────────────────────────────────────────────────────

test('criador cria campo modo formula so em cima de tipo numero', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $this->actingAs($criadorUser);

    Livewire::test(CamposManager::class, ['modulo' => $atributos])
        ->set('novoNome', 'Modificador')
        ->set('novoTipo', 'texto')
        ->set('novoModo', 'formula')
        ->set('novoFormula', '2 + 2')
        ->call('adicionar')
        ->assertHasErrors('novoModo');

    expect(Campo::where('modulo_id', $atributos->id)->count())->toBe(0);
});

test('criador cria campo modo formula com formula invalida nao valida', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $this->actingAs($criadorUser);

    Livewire::test(CamposManager::class, ['modulo' => $atributos])
        ->set('novoNome', 'Modificador')
        ->set('novoTipo', 'numero')
        ->set('novoModo', 'formula')
        ->set('novoFormula', '2 + + 2')
        ->call('adicionar')
        ->assertHasErrors('novoFormula');

    expect(Campo::where('modulo_id', $atributos->id)->count())->toBe(0);
});

// ── Campo::MODO_ORCAMENTO ────────────────────────────────────────────────────

test('criador cria campo modo orcamento com referencia multiplo num modulo de ficha', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Perícias', 'papel' => 'ficha']);
    $habilidades = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Habilidades e Magias']);
    $custo = Campo::create(['modulo_id' => $habilidades->id, 'nome' => 'Custo', 'tipo' => 'numero', 'ordem' => 1]);
    $this->actingAs($criadorUser);

    Livewire::test(CamposManager::class, ['modulo' => $atributos])
        ->set('novoNome', 'Habilidades Escolhidas')
        ->set('novoTipo', 'referencia')
        ->set('novoReferenciaModuloId', $habilidades->id)
        ->set('novoMultiplo', true)
        ->set('novoModo', 'orcamento')
        ->set('novoOrcamentoMaximo', '7')
        ->set('novoOrcamentoCampoCustoId', $custo->id)
        ->call('adicionar')
        ->assertHasNoErrors();

    $campo = Campo::where('modulo_id', $atributos->id)->first();
    expect($campo->modo)->toBe('orcamento');
    expect($campo->orcamento_maximo)->toBe(7);
    expect($campo->orcamento_campo_custo_id)->toBe($custo->id);
});

test('modo orcamento exige tipo referencia com multiplo marcado', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Perícias', 'papel' => 'ficha']);
    $habilidades = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Habilidades e Magias']);
    $custo = Campo::create(['modulo_id' => $habilidades->id, 'nome' => 'Custo', 'tipo' => 'numero', 'ordem' => 1]);
    $this->actingAs($criadorUser);

    // referencia, mas SEM multiplo marcado -- não faz sentido gastar pontos
    // escolhendo um item só.
    Livewire::test(CamposManager::class, ['modulo' => $atributos])
        ->set('novoNome', 'Habilidade Escolhida')
        ->set('novoTipo', 'referencia')
        ->set('novoReferenciaModuloId', $habilidades->id)
        ->set('novoMultiplo', false)
        ->set('novoModo', 'orcamento')
        ->set('novoOrcamentoMaximo', '7')
        ->set('novoOrcamentoCampoCustoId', $custo->id)
        ->call('adicionar')
        ->assertHasErrors('novoModo');

    expect(Campo::where('modulo_id', $atributos->id)->count())->toBe(0);
});

test('modo orcamento nao vale num modulo papel=catalogo', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $classes = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Classes']); // papel=catalogo (padrão)
    $habilidades = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Habilidades e Magias']);
    $custo = Campo::create(['modulo_id' => $habilidades->id, 'nome' => 'Custo', 'tipo' => 'numero', 'ordem' => 1]);
    $this->actingAs($criadorUser);

    Livewire::test(CamposManager::class, ['modulo' => $classes])
        ->set('novoNome', 'Habilidades da Classe')
        ->set('novoTipo', 'referencia')
        ->set('novoReferenciaModuloId', $habilidades->id)
        ->set('novoMultiplo', true)
        ->set('novoModo', 'orcamento')
        ->set('novoOrcamentoMaximo', '7')
        ->set('novoOrcamentoCampoCustoId', $custo->id)
        ->call('adicionar')
        ->assertHasErrors('novoModo');

    expect(Campo::where('modulo_id', $classes->id)->count())->toBe(0);
});

test('modo orcamento exige que o campo de custo seja numero do modulo referenciado', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Perícias', 'papel' => 'ficha']);
    $habilidades = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Habilidades e Magias']);
    $outroModulo = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Outro']);
    // campo de custo pertence a um módulo DIFERENTE do referenciado.
    $custoErrado = Campo::create(['modulo_id' => $outroModulo->id, 'nome' => 'Custo', 'tipo' => 'numero', 'ordem' => 1]);
    $this->actingAs($criadorUser);

    Livewire::test(CamposManager::class, ['modulo' => $atributos])
        ->set('novoNome', 'Habilidades Escolhidas')
        ->set('novoTipo', 'referencia')
        ->set('novoReferenciaModuloId', $habilidades->id)
        ->set('novoMultiplo', true)
        ->set('novoModo', 'orcamento')
        ->set('novoOrcamentoMaximo', '7')
        ->set('novoOrcamentoCampoCustoId', $custoErrado->id)
        ->call('adicionar')
        ->assertHasErrors('novoOrcamentoCampoCustoId');

    expect(Campo::where('modulo_id', $atributos->id)->count())->toBe(0);
});

test('nao deixa excluir campo usado como custo de orcamento de outro campo', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Perícias', 'papel' => 'ficha']);
    $habilidades = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Habilidades e Magias']);
    $custo = Campo::create(['modulo_id' => $habilidades->id, 'nome' => 'Custo', 'tipo' => 'numero', 'ordem' => 1]);
    $escolhidas = Campo::create([
        'modulo_id' => $atributos->id, 'nome' => 'Habilidades Escolhidas', 'tipo' => 'referencia',
        'referencia_modulo_id' => $habilidades->id, 'multiplo' => true, 'ordem' => 1,
        'modo' => 'orcamento', 'orcamento_maximo' => 7, 'orcamento_campo_custo_id' => $custo->id,
    ]);
    $this->actingAs($criadorUser);

    Livewire::test(CamposManager::class, ['modulo' => $habilidades])
        ->call('excluir', $custo->id);

    expect(Campo::find($custo->id))->not->toBeNull();
});

test('jogador escolhe itens dentro do orcamento e salva normalmente', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $pericias = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Perícias', 'papel' => 'ficha']);
    $habilidades = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Habilidades e Magias']);
    $custo = Campo::create(['modulo_id' => $habilidades->id, 'nome' => 'Custo', 'tipo' => 'numero', 'ordem' => 1]);
    $escolhidas = Campo::create([
        'modulo_id' => $pericias->id, 'nome' => 'Habilidades Escolhidas', 'tipo' => 'referencia',
        'referencia_modulo_id' => $habilidades->id, 'multiplo' => true, 'ordem' => 1,
        'modo' => 'orcamento', 'orcamento_maximo' => 7, 'orcamento_campo_custo_id' => $custo->id,
    ]);

    $ativa = ModuloConteudo::create([
        'modulo_id' => $habilidades->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Bola de Fogo',
        'visibilidade' => 'publico', 'data_json' => [$custo->id => 1],
    ]);
    $passiva = ModuloConteudo::create([
        'modulo_id' => $habilidades->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Resistência a Fogo',
        'visibilidade' => 'publico', 'data_json' => [$custo->id => 2],
    ]);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $this->actingAs($jogadorUser);

    $editor = Livewire::test(FichaEditor::class, ['ficha' => $ficha]);

    // custo total = 1 + 2 = 3, dentro do máximo de 7.
    expect($editor->viewData('orcamentoInfoPorCampo')[$escolhidas->id]['gasto'])->toBe(0.0);

    $editor->set("valoresCampos.{$escolhidas->id}", [$ativa->id, $passiva->id])
        ->call('salvarAtributos')
        ->assertHasNoErrors();

    expect(json_decode(FichaCampo::where('ficha_id', $ficha->id)->where('campo_id', $escolhidas->id)->first()->valor, true))
        ->toEqualCanonicalizing([$ativa->id, $passiva->id]);

    $editor->set("valoresCampos.{$escolhidas->id}", [$ativa->id, $passiva->id]);
    expect($editor->viewData('orcamentoInfoPorCampo')[$escolhidas->id]['gasto'])->toBe(3.0);
});

test('jogador nao consegue salvar selecao que estoura o orcamento', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $pericias = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Perícias', 'papel' => 'ficha']);
    $habilidades = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Habilidades e Magias']);
    $custo = Campo::create(['modulo_id' => $habilidades->id, 'nome' => 'Custo', 'tipo' => 'numero', 'ordem' => 1]);
    $escolhidas = Campo::create([
        'modulo_id' => $pericias->id, 'nome' => 'Habilidades Escolhidas', 'tipo' => 'referencia',
        'referencia_modulo_id' => $habilidades->id, 'multiplo' => true, 'ordem' => 1,
        'modo' => 'orcamento', 'orcamento_maximo' => 3, 'orcamento_campo_custo_id' => $custo->id,
    ]);

    $caro1 = ModuloConteudo::create([
        'modulo_id' => $habilidades->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Meteoro',
        'visibilidade' => 'publico', 'data_json' => [$custo->id => 2],
    ]);
    $caro2 = ModuloConteudo::create([
        'modulo_id' => $habilidades->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Tempestade',
        'visibilidade' => 'publico', 'data_json' => [$custo->id => 2],
    ]);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $this->actingAs($jogadorUser);

    // 2 + 2 = 4, passa do máximo de 3.
    Livewire::test(FichaEditor::class, ['ficha' => $ficha])
        ->set("valoresCampos.{$escolhidas->id}", [$caro1->id, $caro2->id])
        ->call('salvarAtributos')
        ->assertHasErrors("valoresCampos.{$escolhidas->id}");

    expect(FichaCampo::where('ficha_id', $ficha->id)->where('campo_id', $escolhidas->id)->exists())->toBeFalse();
});

test('estourar orcamento num campo nao impede salvar outros atributos sem relacao nenhuma', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $pericias = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Perícias', 'papel' => 'ficha']);
    $habilidades = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Habilidades e Magias']);
    $custo = Campo::create(['modulo_id' => $habilidades->id, 'nome' => 'Custo', 'tipo' => 'numero', 'ordem' => 1]);
    $escolhidas = Campo::create([
        'modulo_id' => $pericias->id, 'nome' => 'Habilidades Escolhidas', 'tipo' => 'referencia',
        'referencia_modulo_id' => $habilidades->id, 'multiplo' => true, 'ordem' => 1,
        'modo' => 'orcamento', 'orcamento_maximo' => 1, 'orcamento_campo_custo_id' => $custo->id,
    ]);
    $forca = Campo::create(['modulo_id' => $pericias->id, 'nome' => 'Força', 'tipo' => 'numero', 'ordem' => 2]);

    $caro = ModuloConteudo::create([
        'modulo_id' => $habilidades->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Meteoro',
        'visibilidade' => 'publico', 'data_json' => [$custo->id => 5],
    ]);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $this->actingAs($jogadorUser);

    Livewire::test(FichaEditor::class, ['ficha' => $ficha])
        ->set("valoresCampos.{$forca->id}", 18)
        ->set("valoresCampos.{$escolhidas->id}", [$caro->id])
        ->call('salvarAtributos')
        ->assertHasErrors("valoresCampos.{$escolhidas->id}");

    // nada foi salvo -- nem o campo com problema, nem "Força", que não tem
    // nada a ver com orçamento (validarOrcamentos() roda ANTES de
    // qualquer gravação em salvarAtributos()).
    expect(FichaCampo::where('ficha_id', $ficha->id)->where('campo_id', $forca->id)->exists())->toBeFalse();
});

test('campo formula travada calcula ao vivo e nunca grava FichaCampo', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $destreza = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Destreza', 'tipo' => 'numero', 'ordem' => 1]);
    $modificador = Campo::create([
        'modulo_id' => $atributos->id, 'nome' => 'Modificador de Destreza', 'tipo' => 'numero', 'ordem' => 2,
        'modo' => 'formula', 'formula' => 'piso((destreza - 10) / 2)', 'formula_travada' => true,
    ]);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $this->actingAs($jogadorUser);

    $editor = Livewire::test(FichaEditor::class, ['ficha' => $ficha])
        ->set("valoresCampos.{$destreza->id}", 16)
        ->call('salvarAtributos');

    expect($editor->viewData('valoresFormulaCalculados')[$modificador->id])->toBe(3.0);
    expect(FichaCampo::where('ficha_id', $ficha->id)->where('campo_id', $modificador->id)->exists())->toBeFalse();
    expect(FichaCampo::where('ficha_id', $ficha->id)->where('campo_id', $destreza->id)->first()->valor)->toBe('16');
});

test('campo formula destravada aceita digitacao manual e mostra sugestao calculada', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $destreza = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Destreza', 'tipo' => 'numero', 'ordem' => 1]);
    $modificador = Campo::create([
        'modulo_id' => $atributos->id, 'nome' => 'Modificador de Destreza', 'tipo' => 'numero', 'ordem' => 2,
        'modo' => 'formula', 'formula' => 'piso((destreza - 10) / 2)', 'formula_travada' => false,
    ]);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $this->actingAs($jogadorUser);

    $editor = Livewire::test(FichaEditor::class, ['ficha' => $ficha])
        ->set("valoresCampos.{$destreza->id}", 16)
        ->set("valoresCampos.{$modificador->id}", 99)
        ->call('salvarAtributos');

    // destravado: o que o jogador digitou É o valor salvo, não o calculado.
    expect(FichaCampo::where('ficha_id', $ficha->id)->where('campo_id', $modificador->id)->first()->valor)->toBe('99');
    // a sugestão calculada continua disponível pra exibir ao lado.
    expect($editor->viewData('valoresFormulaCalculados')[$modificador->id])->toBe(3.0);
});

test('formula quebrada de um criador mostra erro isolado sem derrubar a ficha', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $ok = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Força', 'tipo' => 'numero', 'ordem' => 1]);
    $quebrado = Campo::create([
        'modulo_id' => $atributos->id, 'nome' => 'Quebrado', 'tipo' => 'numero', 'ordem' => 2,
        'modo' => 'formula', 'formula' => 'campo_que_nao_existe + 1', 'formula_travada' => true,
    ]);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $this->actingAs($jogadorUser);

    $editor = Livewire::test(FichaEditor::class, ['ficha' => $ficha])
        ->set("valoresCampos.{$ok->id}", 10)
        ->assertOk();

    expect($editor->viewData('errosFormula')[$quebrado->id])->toContain('desconhecido');
});

test('formula pode referenciar campo de outro modulo papel=ficha da mesma sistema', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $progressao = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Progressão', 'papel' => 'ficha']);
    $nivel = Campo::create(['modulo_id' => $progressao->id, 'nome' => 'Nível', 'tipo' => 'numero', 'ordem' => 1]);
    $bonus = Campo::create([
        'modulo_id' => $atributos->id, 'nome' => 'Bônus de Proficiência', 'tipo' => 'numero', 'ordem' => 1,
        'modo' => 'formula', 'formula' => 'teto(nivel / 4) + 1', 'formula_travada' => true,
    ]);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $this->actingAs($jogadorUser);

    $editor = Livewire::test(FichaEditor::class, ['ficha' => $ficha])
        ->set("valoresCampos.{$nivel->id}", 5)
        ->call('salvarAtributos');

    expect($editor->viewData('valoresFormulaCalculados')[$bonus->id])->toBe(3.0);
});

test('item de catalogo com campo formula calcula uma vez e grava em data_json', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $criaturas = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Criaturas']);
    $vidaBase = Campo::create(['modulo_id' => $criaturas->id, 'nome' => 'Vida Base', 'tipo' => 'numero', 'ordem' => 1]);
    $vidaTotal = Campo::create([
        'modulo_id' => $criaturas->id, 'nome' => 'Vida Total', 'tipo' => 'numero', 'ordem' => 2,
        'modo' => 'formula', 'formula' => 'vida_base * 2',
    ]);
    $this->actingAs($criadorUser);

    $this->post(route('criador.sistemas.modulos.conteudos.store', [$sistema, $criaturas]), [
        'nome' => 'Goblin', 'visibilidade' => 'publico',
        'campos' => [$vidaBase->id => 10, $vidaTotal->id => 999], // 999 é ignorado -- calculado, não digitado
    ])->assertSessionHasNoErrors();

    $conteudo = ModuloConteudo::where('nome', 'Goblin')->first();
    // toEqual (não toBe) -- json_encode/decode não distingue 10.0 de 10,
    // volta como int quando não tem parte fracionária; mesmo comportamento
    // que já existia pra qualquer campo tipo=numero salvo em data_json,
    // não é específico de fórmula.
    expect($conteudo->data_json[$vidaBase->id])->toEqual(10.0);
    expect($conteudo->data_json[$vidaTotal->id])->toEqual(20.0);

    $this->get(route('criador.sistemas.modulos.conteudos.show', [$sistema, $criaturas, $conteudo]))
        ->assertOk()
        ->assertSee('20');
});

test('salvar item de catalogo com formula invalida falha com mensagem clara em vez de gravar valor errado', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $criaturas = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Criaturas']);
    $vidaTotal = Campo::create([
        'modulo_id' => $criaturas->id, 'nome' => 'Vida Total', 'tipo' => 'numero', 'ordem' => 1,
        'modo' => 'formula', 'formula' => 'campo_que_nao_existe * 2',
    ]);
    $this->actingAs($criadorUser);

    $this->post(route('criador.sistemas.modulos.conteudos.store', [$sistema, $criaturas]), [
        'nome' => 'Goblin', 'visibilidade' => 'publico',
    ])->assertSessionHasErrors('campos');

    expect(ModuloConteudo::where('nome', 'Goblin')->exists())->toBeFalse();
});

// ── Ficha::nivel() + variável especial "nivel" na fórmula ───────────────────

test('Ficha::nivel() soma o level de todas as classes escolhidas (multiclasse)', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    // nome EXATO 'classes' (minúsculo) -- mesma convenção já usada por
    // classeAtual()/racaAtual(), não é o mesmo "Classes" capitalizado que
    // outros testes deste arquivo usam pra um módulo qualquer de catálogo.
    $classes = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'classes']);
    $guerreiro = ModuloConteudo::create(['modulo_id' => $classes->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Guerreiro', 'visibilidade' => 'publico']);
    $mago = ModuloConteudo::create(['modulo_id' => $classes->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Mago', 'visibilidade' => 'publico']);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $ficha->conteudos()->attach([$guerreiro->id => ['level' => 3], $mago->id => ['level' => 2]]);
    $ficha->load('conteudos.modulo');

    expect($ficha->nivel())->toBe(5);
});

test('Ficha::nivel() sem nenhuma classe escolhida continua 1', function () {
    [, $sistema] = criarSistemaComCriador();
    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $ficha->load('conteudos.modulo');

    expect($ficha->nivel())->toBe(1);
});

test('formula usa a variavel embutida "nivel" (sem nenhum Campo chamado Nível no sistema)', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $classes = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'classes']);
    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $bonus = Campo::create([
        'modulo_id' => $atributos->id, 'nome' => 'Bônus de Proficiência', 'tipo' => 'numero', 'ordem' => 1,
        'modo' => 'formula', 'formula' => 'teto(nivel / 4) + 1', 'formula_travada' => true,
    ]);
    $guerreiro = ModuloConteudo::create(['modulo_id' => $classes->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Guerreiro', 'visibilidade' => 'publico']);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $ficha->conteudos()->attach($guerreiro->id, ['level' => 5]);
    $this->actingAs($jogadorUser);

    $editor = Livewire::test(FichaEditor::class, ['ficha' => $ficha]);

    expect($editor->viewData('valoresFormulaCalculados')[$bonus->id])->toBe(3.0);
});

test('formula combina campo booleano + nivel embutido + se() -- bonus de pericia condicional a treino', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $classes = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'classes']);
    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $treinado = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Treinado em Furtividade', 'tipo' => 'booleano', 'ordem' => 1]);
    $furtividade = Campo::create([
        'modulo_id' => $atributos->id, 'nome' => 'Furtividade', 'tipo' => 'numero', 'ordem' => 2,
        'modo' => 'formula', 'formula' => 'se(treinado_em_furtividade, teto(nivel / 4) + 1, 0)', 'formula_travada' => true,
    ]);
    $guerreiro = ModuloConteudo::create(['modulo_id' => $classes->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Guerreiro', 'visibilidade' => 'publico']);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $ficha->conteudos()->attach($guerreiro->id, ['level' => 5]);
    $this->actingAs($jogadorUser);

    $editor = Livewire::test(FichaEditor::class, ['ficha' => $ficha])
        ->set("valoresCampos.{$treinado->id}", true);
    expect($editor->viewData('valoresFormulaCalculados')[$furtividade->id])->toBe(3.0);

    $editor->set("valoresCampos.{$treinado->id}", false);
    expect($editor->viewData('valoresFormulaCalculados')[$furtividade->id])->toBe(0.0);
});

// ── Campo::rastreia_atual (Gap 5 -- valor atual vs. máximo) ─────────────────

test('criador marca campo numero de modulo ficha como rastreia_atual', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $this->actingAs($criadorUser);

    Livewire::test(CamposManager::class, ['modulo' => $atributos])
        ->set('novoNome', 'Vida')
        ->set('novoTipo', 'numero')
        ->set('novoRastreiaAtual', true)
        ->call('adicionar')
        ->assertHasNoErrors();

    expect(Campo::where('modulo_id', $atributos->id)->first()->rastreia_atual)->toBeTrue();
});

test('rastreia_atual so vale em tipo numero', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $this->actingAs($criadorUser);

    Livewire::test(CamposManager::class, ['modulo' => $atributos])
        ->set('novoNome', 'Alcunha')
        ->set('novoTipo', 'texto')
        ->set('novoRastreiaAtual', true)
        ->call('adicionar')
        ->assertHasErrors('novoRastreiaAtual');

    expect(Campo::where('modulo_id', $atributos->id)->count())->toBe(0);
});

test('rastreia_atual so vale em modulo papel=ficha', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $criaturas = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Criaturas']); // papel=catalogo
    $this->actingAs($criadorUser);

    Livewire::test(CamposManager::class, ['modulo' => $criaturas])
        ->set('novoNome', 'Vida')
        ->set('novoTipo', 'numero')
        ->set('novoRastreiaAtual', true)
        ->call('adicionar')
        ->assertHasErrors('novoRastreiaAtual');

    expect(Campo::where('modulo_id', $criaturas->id)->count())->toBe(0);
});

test('jogador ajusta o valor atual sem mexer no maximo', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $vida = Campo::create([
        'modulo_id' => $atributos->id, 'nome' => 'Vida', 'tipo' => 'numero', 'ordem' => 1, 'rastreia_atual' => true,
    ]);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $this->actingAs($jogadorUser);

    $editor = Livewire::test(FichaEditor::class, ['ficha' => $ficha])
        ->set("valoresCampos.{$vida->id}", 20)
        ->call('salvarAtributos');

    $editor->call('ajustarAtual', $vida->id, -5.0);

    $linha = FichaCampo::where('ficha_id', $ficha->id)->where('campo_id', $vida->id)->first();
    expect($linha->valor)->toBe('20')
        ->and($linha->valor_atual)->toBe('15');
});

test('restaurarAtualParaMaximo devolve o atual pro valor do maximo', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $vida = Campo::create([
        'modulo_id' => $atributos->id, 'nome' => 'Vida', 'tipo' => 'numero', 'ordem' => 1, 'rastreia_atual' => true,
    ]);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $this->actingAs($jogadorUser);

    $editor = Livewire::test(FichaEditor::class, ['ficha' => $ficha])
        ->set("valoresCampos.{$vida->id}", 20)
        ->call('salvarAtributos');

    $editor->call('ajustarAtual', $vida->id, -12.0);
    expect(FichaCampo::where('campo_id', $vida->id)->first()->valor_atual)->toBe('8');

    $editor->call('restaurarAtualParaMaximo', $vida->id);
    expect(FichaCampo::where('campo_id', $vida->id)->first()->valor_atual)->toBe('20');
});

test('atual de campo formula travada + rastreia_atual salva mesmo sem FichaCampo previa', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $destreza = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Destreza', 'tipo' => 'numero', 'ordem' => 1]);
    $vidaTotal = Campo::create([
        'modulo_id' => $atributos->id, 'nome' => 'Vida Total', 'tipo' => 'numero', 'ordem' => 2,
        'modo' => 'formula', 'formula' => 'destreza * 2', 'formula_travada' => true, 'rastreia_atual' => true,
    ]);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $this->actingAs($jogadorUser);

    // nenhuma linha FichaCampo existe ainda pra "Vida Total" -- formula
    // travada nunca grava uma, e o jogador nunca ajustou o atual antes.
    expect(FichaCampo::where('campo_id', $vidaTotal->id)->exists())->toBeFalse();

    $editor = Livewire::test(FichaEditor::class, ['ficha' => $ficha])
        ->set("valoresCampos.{$destreza->id}", 10)
        ->call('salvarAtributos');

    $editor->call('ajustarAtual', $vidaTotal->id, -3.0);

    $linha = FichaCampo::where('ficha_id', $ficha->id)->where('campo_id', $vidaTotal->id)->first();
    expect($linha)->not->toBeNull()
        ->and($linha->valor)->toBe('') // placeholder inerte, nunca lido
        ->and($linha->valor_atual)->toBe('17'); // maximo (20) - 3

    // a fórmula continua calculando o máximo normalmente.
    expect($editor->viewData('valoresFormulaCalculados')[$vidaTotal->id])->toBe(20.0);
});

test('salvar o formulario com o maximo vazio nao apaga o valor_atual ja rastreado', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $vida = Campo::create([
        'modulo_id' => $atributos->id, 'nome' => 'Vida', 'tipo' => 'numero', 'ordem' => 1, 'rastreia_atual' => true,
    ]);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $this->actingAs($jogadorUser);

    $editor = Livewire::test(FichaEditor::class, ['ficha' => $ficha])
        ->set("valoresCampos.{$vida->id}", 20)
        ->call('salvarAtributos');

    $editor->call('ajustarAtual', $vida->id, -5.0);
    expect(FichaCampo::where('campo_id', $vida->id)->first()->valor_atual)->toBe('15');

    // limpa o campo "máximo" e salva de novo -- não pode apagar o atual.
    $editor->set("valoresCampos.{$vida->id}", '')->call('salvarAtributos');

    $linha = FichaCampo::where('ficha_id', $ficha->id)->where('campo_id', $vida->id)->first();
    expect($linha)->not->toBeNull()
        ->and($linha->valor)->toBe('')
        ->and($linha->valor_atual)->toBe('15');
});

test('valor_atual nao e clampado quando o maximo cai depois', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $vida = Campo::create([
        'modulo_id' => $atributos->id, 'nome' => 'Vida', 'tipo' => 'numero', 'ordem' => 1, 'rastreia_atual' => true,
    ]);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $this->actingAs($jogadorUser);

    $editor = Livewire::test(FichaEditor::class, ['ficha' => $ficha])
        ->set("valoresCampos.{$vida->id}", 20)
        ->call('salvarAtributos');
    $editor->call('definirAtual', $vida->id); // "atual" ainda não setado -> usa 0 do buffer

    // define o atual em 18 explicitamente.
    $editor->set("valoresAtuais.{$vida->id}", 18)->call('definirAtual', $vida->id);

    // máximo cai pra 10 (edição manual pra baixo).
    $editor->set("valoresCampos.{$vida->id}", 10)->call('salvarAtributos');

    // valor_atual salvo continua 18 -- não foi clampado nem apagado.
    expect(FichaCampo::where('campo_id', $vida->id)->first()->valor_atual)->toBe('18');
});

test('definirAtual aceita valor fora do intervalo 0..maximo sem clampar', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $vida = Campo::create([
        'modulo_id' => $atributos->id, 'nome' => 'Vida', 'tipo' => 'numero', 'ordem' => 1, 'rastreia_atual' => true,
    ]);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $this->actingAs($jogadorUser);

    $editor = Livewire::test(FichaEditor::class, ['ficha' => $ficha])
        ->set("valoresCampos.{$vida->id}", 20)
        ->call('salvarAtributos');

    // 99 é maior que o máximo (20) -- escolha explícita sempre vence.
    $editor->set("valoresAtuais.{$vida->id}", 99)->call('definirAtual', $vida->id);

    expect(FichaCampo::where('campo_id', $vida->id)->first()->valor_atual)->toBe('99');
});

test('ajustarAtual recusa campo sem rastreia_atual', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $forca = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Força', 'tipo' => 'numero', 'ordem' => 1]);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $this->actingAs($jogadorUser);

    // abort_if() dentro de uma action do Livewire vira uma resposta
    // assertável (422), não uma exceção que propaga pro teste -- diferente
    // de findOrFail() (ver outros testes deste arquivo, ex: "jogador nao
    // consegue adicionar conteudo privado de outro criador na ficha").
    Livewire::test(FichaEditor::class, ['ficha' => $ficha])
        ->call('ajustarAtual', $forca->id, -1.0)
        ->assertStatus(422);
});

// ── Campo referencia+multiplo quantificavel (Gap 7 -- inventário com quantidade) ──

function criarCampoInventarioQuantificavel(Sistema $sistema): array
{
    $pericias = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Inventário', 'papel' => 'ficha']);
    $itens = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Itens']);

    $campo = Campo::create([
        'modulo_id' => $pericias->id, 'nome' => 'Itens Carregados', 'tipo' => 'referencia',
        'referencia_modulo_id' => $itens->id, 'multiplo' => true, 'quantificavel' => true, 'ordem' => 1,
    ]);

    return [$pericias, $itens, $campo];
}

test('criador habilita quantificavel num campo referencia multiplo valido', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $pericias = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Inventário', 'papel' => 'ficha']);
    $itens = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Itens']);
    $this->actingAs($criadorUser);

    Livewire::test(CamposManager::class, ['modulo' => $pericias])
        ->set('novoNome', 'Itens Carregados')
        ->set('novoTipo', 'referencia')
        ->set('novoReferenciaModuloId', $itens->id)
        ->set('novoMultiplo', true)
        ->set('novoQuantificavel', true)
        ->call('adicionar')
        ->assertHasNoErrors();

    expect(Campo::where('modulo_id', $pericias->id)->first()->quantificavel)->toBeTrue();
});

test('quantificavel so vale com multiplo marcado', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $pericias = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Inventário', 'papel' => 'ficha']);
    $itens = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Itens']);
    $this->actingAs($criadorUser);

    Livewire::test(CamposManager::class, ['modulo' => $pericias])
        ->set('novoNome', 'Item Único')
        ->set('novoTipo', 'referencia')
        ->set('novoReferenciaModuloId', $itens->id)
        ->set('novoMultiplo', false)
        ->set('novoQuantificavel', true)
        ->call('adicionar')
        ->assertHasErrors('novoQuantificavel');

    expect(Campo::where('modulo_id', $pericias->id)->count())->toBe(0);
});

test('quantificavel so vale em modulo papel=ficha', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $classes = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Classes']); // papel=catalogo
    $itens = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Itens']);
    $this->actingAs($criadorUser);

    Livewire::test(CamposManager::class, ['modulo' => $classes])
        ->set('novoNome', 'Itens Iniciais')
        ->set('novoTipo', 'referencia')
        ->set('novoReferenciaModuloId', $itens->id)
        ->set('novoMultiplo', true)
        ->set('novoQuantificavel', true)
        ->call('adicionar')
        ->assertHasErrors('novoQuantificavel');

    expect(Campo::where('modulo_id', $classes->id)->count())->toBe(0);
});

test('quantificavel nao pode ser combinado com modo=orcamento', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $pericias = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Perícias', 'papel' => 'ficha']);
    $habilidades = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Habilidades e Magias']);
    $custo = Campo::create(['modulo_id' => $habilidades->id, 'nome' => 'Custo', 'tipo' => 'numero', 'ordem' => 1]);
    $this->actingAs($criadorUser);

    Livewire::test(CamposManager::class, ['modulo' => $pericias])
        ->set('novoNome', 'Habilidades Escolhidas')
        ->set('novoTipo', 'referencia')
        ->set('novoReferenciaModuloId', $habilidades->id)
        ->set('novoMultiplo', true)
        ->set('novoModo', 'orcamento')
        ->set('novoOrcamentoMaximo', '7')
        ->set('novoOrcamentoCampoCustoId', $custo->id)
        ->set('novoQuantificavel', true)
        ->call('adicionar')
        ->assertHasErrors('novoQuantificavel');

    expect(Campo::where('modulo_id', $pericias->id)->count())->toBe(0);
});

test('jogador escolhe itens com quantidade e salva o mapa id=>quantidade', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    [, $itensModulo, $campo] = criarCampoInventarioQuantificavel($sistema);

    $pocao = ModuloConteudo::create(['modulo_id' => $itensModulo->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Poção de Cura', 'visibilidade' => 'publico']);
    $flecha = ModuloConteudo::create(['modulo_id' => $itensModulo->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Flecha', 'visibilidade' => 'publico']);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $this->actingAs($jogadorUser);

    Livewire::test(FichaEditor::class, ['ficha' => $ficha])
        ->set("valoresCampos.{$campo->id}.{$pocao->id}", 3)
        ->set("valoresCampos.{$campo->id}.{$flecha->id}", 20)
        ->call('salvarAtributos')
        ->assertHasNoErrors();

    $salvo = json_decode(FichaCampo::where('ficha_id', $ficha->id)->where('campo_id', $campo->id)->first()->valor, true);
    expect($salvo)->toBe([(string) $pocao->id => 3, (string) $flecha->id => 20]);
});

test('quantidade zerada remove o item do mapa salvo', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    [, $itensModulo, $campo] = criarCampoInventarioQuantificavel($sistema);
    $pocao = ModuloConteudo::create(['modulo_id' => $itensModulo->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Poção de Cura', 'visibilidade' => 'publico']);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $this->actingAs($jogadorUser);

    $editor = Livewire::test(FichaEditor::class, ['ficha' => $ficha])
        ->set("valoresCampos.{$campo->id}.{$pocao->id}", 2)
        ->call('salvarAtributos');
    expect(FichaCampo::where('campo_id', $campo->id)->exists())->toBeTrue();

    $editor->set("valoresCampos.{$campo->id}.{$pocao->id}", 0)->call('salvarAtributos');
    expect(FichaCampo::where('campo_id', $campo->id)->exists())->toBeFalse();
});

test('nao deixa alternar quantificavel depois que a ficha ja tem dado salvo no campo', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    [$pericias, $itensModulo, $campo] = criarCampoInventarioQuantificavel($sistema);
    $pocao = ModuloConteudo::create(['modulo_id' => $itensModulo->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Poção de Cura', 'visibilidade' => 'publico']);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $this->actingAs($jogadorUser);

    Livewire::test(FichaEditor::class, ['ficha' => $ficha])
        ->set("valoresCampos.{$campo->id}.{$pocao->id}", 3)
        ->call('salvarAtributos');

    $this->actingAs($criadorUser);
    Livewire::test(CamposManager::class, ['modulo' => $pericias])
        ->call('editar', $campo->id)
        ->set('editQuantificavel', false)
        ->call('salvarEdicao')
        ->assertHasErrors('editQuantificavel');

    expect($campo->fresh()->quantificavel)->toBeTrue();
});

// ── Trocar de tipo não pode deixar config órfã de outro modo/tipo ───────────
// (bug real reportado pelo usuário: o aviso de consequência aparecia, o
// confirm() era aceito, mas salvarEdicao()/adicionar() falhava calado --
// a mensagem de erro apontava pra um campo (editModo, editRastreiaAtual,
// editDadoCombinadoId...) cujo <select>/checkbox já não estava mais na
// tela pro tipo novo, então ninguém via o erro nenhum. Corrigido com
// updatedEditTipo()/updatedNovoTipo() resetando tudo que é específico de
// outro tipo/modo assim que o <select> de tipo muda.)

test('trocar tipo de campo modo=formula pra texto agora salva sem erro (bug real corrigido)', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $campo = Campo::create([
        'modulo_id' => $atributos->id, 'nome' => 'Modificador', 'tipo' => 'numero',
        'modo' => 'formula', 'formula' => 'piso((forca - 10) / 2)', 'ordem' => 1,
    ]);
    $this->actingAs($criadorUser);

    Livewire::test(CamposManager::class, ['modulo' => $atributos])
        ->call('editar', $campo->id)
        ->set('editTipo', 'texto')
        ->call('salvarEdicao')
        ->assertHasNoErrors();

    expect($campo->fresh()->tipo)->toBe('texto');
    expect($campo->fresh()->modo)->toBe('livre');
});

test('adicionar campo trocando de tipo=numero+modo=formula pra texto sem tocar no modo salva sem erro', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $this->actingAs($criadorUser);

    Livewire::test(CamposManager::class, ['modulo' => $atributos])
        ->set('novoNome', 'Teste')
        ->set('novoTipo', 'numero')
        ->set('novoModo', 'formula')
        ->set('novoFormula', '1 + 1')
        ->set('novoTipo', 'texto')
        ->call('adicionar')
        ->assertHasNoErrors();

    $campo = Campo::where('modulo_id', $atributos->id)->first();
    expect($campo)->not->toBeNull();
    expect($campo->tipo)->toBe('texto');
    expect($campo->modo)->toBe('livre');
});

test('trocar tipo de campo com rastreia_atual ligado reseta o flag e salva sem erro', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $campo = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Vida', 'tipo' => 'numero', 'rastreia_atual' => true, 'ordem' => 1]);
    $this->actingAs($criadorUser);

    Livewire::test(CamposManager::class, ['modulo' => $atributos])
        ->call('editar', $campo->id)
        ->set('editTipo', 'texto')
        ->call('salvarEdicao')
        ->assertHasNoErrors();

    expect($campo->fresh()->tipo)->toBe('texto');
    expect($campo->fresh()->rastreia_atual)->toBeFalse();
});

test('trocar tipo de campo com dado_combinado_id preenchido reseta e salva sem erro', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $forca = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Bônus de Força', 'tipo' => 'dado', 'ordem' => 1]);
    $campo = Campo::create([
        'modulo_id' => $atributos->id, 'nome' => 'Ataque', 'tipo' => 'dado',
        'dado_combinado_id' => $forca->id, 'ordem' => 2,
    ]);
    $this->actingAs($criadorUser);

    Livewire::test(CamposManager::class, ['modulo' => $atributos])
        ->call('editar', $campo->id)
        ->set('editTipo', 'texto')
        ->call('salvarEdicao')
        ->assertHasNoErrors();

    expect($campo->fresh()->tipo)->toBe('texto');
    expect($campo->fresh()->dado_combinado_id)->toBeNull();
});

// ── Aviso de perda de dado ao trocar o TIPO de um campo já usado ────────────

test('trocar tipo de campo com item de catalogo ja preenchido avisa quantos itens seriam afetados', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $itens = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'itens']);
    $campo = Campo::create(['modulo_id' => $itens->id, 'nome' => 'Peso', 'tipo' => 'numero', 'ordem' => 1]);
    ModuloConteudo::create(['modulo_id' => $itens->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Espada', 'data_json' => [$campo->id => 3.5]]);
    ModuloConteudo::create(['modulo_id' => $itens->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Escudo', 'data_json' => [$campo->id => 6.0]]);
    // item sem esse campo preenchido -- não deve contar.
    ModuloConteudo::create(['modulo_id' => $itens->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Sem peso', 'data_json' => [$campo->id => null]]);

    $this->actingAs($criadorUser);
    $componente = Livewire::test(CamposManager::class, ['modulo' => $itens])
        ->call('editar', $campo->id);

    // ainda sem trocar o tipo -- nenhum aviso.
    expect($componente->get('editTipo'))->toBe('numero');
    expect($componente->instance()->dadosAfetadosPelaTrocaDeTipo())->toBe(0);

    $componente->set('editTipo', 'texto');
    expect($componente->instance()->dadosAfetadosPelaTrocaDeTipo())->toBe(2);

    // e a EDIÇÃO EM SI não é bloqueada -- só avisada.
    $componente->call('salvarEdicao')->assertHasNoErrors();
    expect($campo->fresh()->tipo)->toBe('texto');
});

test('trocar tipo de campo de ficha ja preenchido avisa quantos personagens seriam afetados', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $campo = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Força', 'tipo' => 'numero', 'ordem' => 1]);

    $jogador1 = User::factory()->create()->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói 1']);
    $jogador2 = User::factory()->create()->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói 2']);
    FichaCampo::create(['ficha_id' => $jogador1->id, 'campo_id' => $campo->id, 'valor' => '15']);
    FichaCampo::create(['ficha_id' => $jogador2->id, 'campo_id' => $campo->id, 'valor' => '12']);

    $this->actingAs($criadorUser);
    $componente = Livewire::test(CamposManager::class, ['modulo' => $atributos])
        ->call('editar', $campo->id)
        ->set('editTipo', 'texto');

    expect($componente->instance()->dadosAfetadosPelaTrocaDeTipo())->toBe(2);
});

test('trocar so o nome ou obrigatorio, sem mudar o tipo, nao mostra aviso mesmo com dado existente', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $itens = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'itens']);
    $campo = Campo::create(['modulo_id' => $itens->id, 'nome' => 'Peso', 'tipo' => 'numero', 'ordem' => 1]);
    ModuloConteudo::create(['modulo_id' => $itens->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Espada', 'data_json' => [$campo->id => 3.5]]);

    $this->actingAs($criadorUser);
    $componente = Livewire::test(CamposManager::class, ['modulo' => $itens])
        ->call('editar', $campo->id)
        ->set('editNome', 'Peso (kg)')
        ->set('editNecessario', true);

    expect($componente->instance()->dadosAfetadosPelaTrocaDeTipo())->toBe(0);
});

test('campo sem nenhum dado preenchido nao mostra aviso ao trocar de tipo', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $itens = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'itens']);
    $campo = Campo::create(['modulo_id' => $itens->id, 'nome' => 'Peso', 'tipo' => 'numero', 'ordem' => 1]);
    ModuloConteudo::create(['modulo_id' => $itens->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Item Genérico']); // data_json vazio

    $this->actingAs($criadorUser);
    $componente = Livewire::test(CamposManager::class, ['modulo' => $itens])
        ->call('editar', $campo->id)
        ->set('editTipo', 'texto');

    expect($componente->instance()->dadosAfetadosPelaTrocaDeTipo())->toBe(0);
});

test('tela mostra o texto de aviso quando a troca de tipo afeta dado existente', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $itens = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'itens']);
    $campo = Campo::create(['modulo_id' => $itens->id, 'nome' => 'Peso', 'tipo' => 'numero', 'ordem' => 1]);
    ModuloConteudo::create(['modulo_id' => $itens->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Espada', 'data_json' => [$campo->id => 3.5]]);

    $this->actingAs($criadorUser);

    Livewire::test(CamposManager::class, ['modulo' => $itens])
        ->call('editar', $campo->id)
        ->assertDontSee('vai fazer o valor já preenchido')
        ->set('editTipo', 'texto')
        ->assertSee('vai fazer o valor já preenchido')
        ->assertSee('1 item do catálogo');
});

test('campo referencia multiplo comum sem quantificavel continua salvando lista simples de ids', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $pericias = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Perícias', 'papel' => 'ficha']);
    $magias = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Magias']);
    $campo = Campo::create([
        'modulo_id' => $pericias->id, 'nome' => 'Magias Conhecidas', 'tipo' => 'referencia',
        'referencia_modulo_id' => $magias->id, 'multiplo' => true, 'ordem' => 1,
    ]);
    $bola = ModuloConteudo::create(['modulo_id' => $magias->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Bola de Fogo', 'visibilidade' => 'publico']);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $this->actingAs($jogadorUser);

    Livewire::test(FichaEditor::class, ['ficha' => $ficha])
        ->set("valoresCampos.{$campo->id}", [$bola->id])
        ->call('salvarAtributos');

    $salvo = json_decode(FichaCampo::where('ficha_id', $ficha->id)->where('campo_id', $campo->id)->first()->valor, true);
    expect($salvo)->toBe([$bola->id]);
});

// ── Campo::modo=tabela (Gap 3 -- progressão por nível) ──────────────────────

test('criador cria campo modo tabela num modulo catalogo', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $classes = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'classes']); // papel=catalogo (padrão)
    $this->actingAs($criadorUser);

    Livewire::test(CamposManager::class, ['modulo' => $classes])
        ->set('novoNome', 'Espaços de Magia Nível 1')
        ->set('novoTipo', 'numero')
        ->set('novoModo', 'tabela')
        ->call('adicionar')
        ->assertHasNoErrors();

    expect(Campo::where('modulo_id', $classes->id)->first()->ehTabela())->toBeTrue();
});

test('modo tabela exige tipo numero', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $classes = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'classes']);
    $this->actingAs($criadorUser);

    Livewire::test(CamposManager::class, ['modulo' => $classes])
        ->set('novoNome', 'Descrição')
        ->set('novoTipo', 'texto')
        ->set('novoModo', 'tabela')
        ->call('adicionar')
        ->assertHasErrors('novoModo');

    expect(Campo::where('modulo_id', $classes->id)->count())->toBe(0);
});

test('modo tabela nao vale em modulo papel=ficha', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $this->actingAs($criadorUser);

    Livewire::test(CamposManager::class, ['modulo' => $atributos])
        ->set('novoNome', 'Vida')
        ->set('novoTipo', 'numero')
        ->set('novoModo', 'tabela')
        ->call('adicionar')
        ->assertHasErrors('novoModo');

    expect(Campo::where('modulo_id', $atributos->id)->count())->toBe(0);
});

test('item de catalogo com campo tabela grava mapa nivel=>valor em data_json', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $classes = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'classes']);
    $espacos = Campo::create([
        'modulo_id' => $classes->id, 'nome' => 'Espaços de Magia Nível 1', 'tipo' => 'numero', 'ordem' => 1,
        'modo' => 'tabela',
    ]);
    $this->actingAs($criadorUser);

    $this->post(route('criador.sistemas.modulos.conteudos.store', [$sistema, $classes]), [
        'nome' => 'Mago', 'visibilidade' => 'publico',
        'campos' => [$espacos->id => '1:2, 3:3, 5:4'],
    ])->assertSessionHasNoErrors();

    $conteudo = ModuloConteudo::where('nome', 'Mago')->first();
    expect($conteudo->data_json[$espacos->id])->toEqual([1 => 2.0, 3 => 3.0, 5 => 4.0]);

    // tela "Ver" precisa mostrar a tabela sem quebrar (campo-valor.blade.php).
    $this->get(route('criador.sistemas.modulos.conteudos.show', [$sistema, $classes, $conteudo]))
        ->assertOk()
        ->assertSee('1:2, 3:3, 5:4');
});

test('salvar item de catalogo com tabela malformada falha com mensagem clara em vez de gravar valor errado', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $classes = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'classes']);
    $espacos = Campo::create([
        'modulo_id' => $classes->id, 'nome' => 'Espaços de Magia Nível 1', 'tipo' => 'numero', 'ordem' => 1,
        'modo' => 'tabela',
    ]);
    $this->actingAs($criadorUser);

    $this->post(route('criador.sistemas.modulos.conteudos.store', [$sistema, $classes]), [
        'nome' => 'Mago', 'visibilidade' => 'publico',
        'campos' => [$espacos->id => 'lixo sem sentido'],
    ])->assertSessionHasErrors('campos');

    expect(ModuloConteudo::where('nome', 'Mago')->exists())->toBeFalse();
});

test('ficha resolve valor de tabela por nivel via formula', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $classes = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'classes']);
    $espacos = Campo::create([
        'modulo_id' => $classes->id, 'nome' => 'Espaços de Magia Nível 1', 'tipo' => 'numero', 'ordem' => 1,
        'modo' => 'tabela',
    ]);
    $mago = ModuloConteudo::create([
        'modulo_id' => $classes->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Mago', 'visibilidade' => 'publico',
        'data_json' => [$espacos->id => [1 => 2.0, 3 => 3.0, 5 => 4.0]],
    ]);
    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $espacosFicha = Campo::create([
        'modulo_id' => $atributos->id, 'nome' => 'Espaços Disponíveis', 'tipo' => 'numero', 'ordem' => 1,
        'modo' => 'formula', 'formula' => 'espacos_de_magia_nivel_1', 'formula_travada' => true,
    ]);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $ficha->conteudos()->attach($mago->id, ['level' => 2]);
    $this->actingAs($jogadorUser);

    // nível 2 -- entre a chave 1 (valor 2) e a chave 3 -- segura em 2.
    expect(Livewire::test(FichaEditor::class, ['ficha' => $ficha])->viewData('valoresFormulaCalculados')[$espacosFicha->id])->toBe(2.0);

    $ficha->conteudos()->updateExistingPivot($mago->id, ['level' => 3]);
    // unsetRelation -- Livewire::test() reusa a MESMA instância de $ficha
    // passada, e "conteudos" já ficou em cache da chamada anterior; sem
    // isso o segundo Livewire::test() enxergaria o pivot ANTIGO (nível 2),
    // não o valor recém-atualizado -- um artefato só deste teste reusar a
    // mesma instância, não um bug de produção (uma requisição de verdade
    // sempre busca a Ficha do zero).
    $ficha->unsetRelation('conteudos');
    expect(Livewire::test(FichaEditor::class, ['ficha' => $ficha])->viewData('valoresFormulaCalculados')[$espacosFicha->id])->toBe(3.0);
});

test('ficha soma tabela por nivel entre conteudos que usam o mesmo campo (multiclasse)', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $classes = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'classes']);
    $espacos = Campo::create([
        'modulo_id' => $classes->id, 'nome' => 'Espaços de Magia Nível 1', 'tipo' => 'numero', 'ordem' => 1,
        'modo' => 'tabela',
    ]);
    $mago = ModuloConteudo::create([
        'modulo_id' => $classes->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Mago', 'visibilidade' => 'publico',
        'data_json' => [$espacos->id => [1 => 2.0, 3 => 3.0]],
    ]);
    $bruxo = ModuloConteudo::create([
        'modulo_id' => $classes->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Bruxo', 'visibilidade' => 'publico',
        'data_json' => [$espacos->id => [1 => 1.0, 2 => 2.0]],
    ]);
    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $espacosFicha = Campo::create([
        'modulo_id' => $atributos->id, 'nome' => 'Espaços Disponíveis', 'tipo' => 'numero', 'ordem' => 1,
        'modo' => 'formula', 'formula' => 'espacos_de_magia_nivel_1', 'formula_travada' => true,
    ]);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $ficha->conteudos()->attach($mago->id, ['level' => 3]); // 3.0
    $ficha->conteudos()->attach($bruxo->id, ['level' => 2]); // 2.0
    $this->actingAs($jogadorUser);

    expect(Livewire::test(FichaEditor::class, ['ficha' => $ficha])->viewData('valoresFormulaCalculados')[$espacosFicha->id])->toBe(5.0);
});

test('dois campos tabela de modulos diferentes com o mesmo nome normalizado nao sao somados', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $classes = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'classes']);
    $talentos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Talentos']);
    $bonusClasse = Campo::create(['modulo_id' => $classes->id, 'nome' => 'Bônus', 'tipo' => 'numero', 'ordem' => 1, 'modo' => 'tabela']);
    $bonusTalento = Campo::create(['modulo_id' => $talentos->id, 'nome' => 'Bônus', 'tipo' => 'numero', 'ordem' => 1, 'modo' => 'tabela']);

    $mago = ModuloConteudo::create([
        'modulo_id' => $classes->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Mago', 'visibilidade' => 'publico',
        'data_json' => [$bonusClasse->id => [1 => 5.0]],
    ]);
    $duro = ModuloConteudo::create([
        'modulo_id' => $talentos->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Durão', 'visibilidade' => 'publico',
        'data_json' => [$bonusTalento->id => [1 => 10.0]],
    ]);

    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $usaBonus = Campo::create([
        'modulo_id' => $atributos->id, 'nome' => 'Usa Bônus', 'tipo' => 'numero', 'ordem' => 1,
        'modo' => 'formula', 'formula' => 'bonus', 'formula_travada' => true,
    ]);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $ficha->conteudos()->attach($mago->id, ['level' => 1]);
    $ficha->conteudos()->attach($duro->id, ['level' => 1]);
    $this->actingAs($jogadorUser);

    $editor = Livewire::test(FichaEditor::class, ['ficha' => $ficha]);

    // nem 5.0, nem 10.0, nem 15.0 -- o nome é ambíguo entre dois Campos
    // DIFERENTES, então fica de fora do mapa e vira erro de campo
    // desconhecido, nunca um valor calculado por coincidência de nome.
    expect($editor->viewData('errosFormula')[$usaBonus->id])->toContain('desconhecido');
});

test('variavel embutida nivel sempre vence um campo tabela cujo nome tambem normaliza pra nivel', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $classes = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'classes']);
    $campoNivel = Campo::create(['modulo_id' => $classes->id, 'nome' => 'Nível', 'tipo' => 'numero', 'ordem' => 1, 'modo' => 'tabela']);
    $guerreiro = ModuloConteudo::create([
        'modulo_id' => $classes->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Guerreiro', 'visibilidade' => 'publico',
        'data_json' => [$campoNivel->id => [1 => 99.0]], // se isso vencesse, a fórmula abaixo daria 100
    ]);
    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $usaNivel = Campo::create([
        'modulo_id' => $atributos->id, 'nome' => 'Usa Nível', 'tipo' => 'numero', 'ordem' => 1,
        'modo' => 'formula', 'formula' => 'nivel + 1', 'formula_travada' => true,
    ]);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $ficha->conteudos()->attach($guerreiro->id, ['level' => 3]);
    $this->actingAs($jogadorUser);

    // nivel embutido (nível total = 3) + 1 = 4 -- não 99 + 1.
    expect(Livewire::test(FichaEditor::class, ['ficha' => $ficha])->viewData('valoresFormulaCalculados')[$usaNivel->id])->toBe(4.0);
});

test('conteudo sem nivel proprio usa o nivel total da ficha como fallback pra tabela', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $classes = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'classes']);
    $racas = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'racas']);
    $bonusRacial = Campo::create(['modulo_id' => $racas->id, 'nome' => 'Bônus Racial', 'tipo' => 'numero', 'ordem' => 1, 'modo' => 'tabela']);

    $guerreiro = ModuloConteudo::create(['modulo_id' => $classes->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Guerreiro', 'visibilidade' => 'publico']);
    $anao = ModuloConteudo::create([
        'modulo_id' => $racas->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Anão', 'visibilidade' => 'publico',
        'data_json' => [$bonusRacial->id => [1 => 1.0, 5 => 2.0]],
    ]);

    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $usaBonus = Campo::create([
        'modulo_id' => $atributos->id, 'nome' => 'Usa Bônus Racial', 'tipo' => 'numero', 'ordem' => 1,
        'modo' => 'formula', 'formula' => 'bonus_racial', 'formula_travada' => true,
    ]);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $ficha->conteudos()->attach($guerreiro->id, ['level' => 5]); // nível TOTAL da ficha = 5
    // 'level' explicitamente null -- mesmo formato que FichaEditor::
    // adicionarConteudo() grava quando nenhum nível é digitado (attach()
    // sem nenhum array de pivot deixaria a coluna de fora do INSERT e o
    // DEFAULT(1) do banco entraria em ação, o que não é o caso real de
    // "sem nível" que queremos testar aqui).
    $ficha->conteudos()->attach($anao->id, ['level' => null]);
    $this->actingAs($jogadorUser);

    // nível total = 5 -- bate a chave 5 da tabela racial (2.0), não a chave 1.
    expect(Livewire::test(FichaEditor::class, ['ficha' => $ficha])->viewData('valoresFormulaCalculados')[$usaBonus->id])->toBe(2.0);
});

test('Ficha::nivel() soma classes identificadas por papel_catalogo=classe com nome qualquer', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    // nome NÃO é "classes" -- só a marcação explícita identifica.
    $arquetipos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Arquétipos', 'papel_catalogo' => 'classe']);
    $guerreiro = ModuloConteudo::create(['modulo_id' => $arquetipos->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Guerreiro', 'visibilidade' => 'publico']);
    $mago = ModuloConteudo::create(['modulo_id' => $arquetipos->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Mago', 'visibilidade' => 'publico']);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $ficha->conteudos()->attach([$guerreiro->id => ['level' => 3], $mago->id => ['level' => 2]]);
    $ficha->load('conteudos.modulo');

    expect($ficha->nivel())->toBe(5);
    expect(in_array($ficha->classeAtual()?->id, [$guerreiro->id, $mago->id], true))->toBeTrue();
});

// ── Atributo simples de conteúdo escolhido em fórmula da ficha ──────────────

test('ficha resolve bonus numerico plano de conteudo escolhido via formula', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $racas = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'racas']);
    $bonusForca = Campo::create(['modulo_id' => $racas->id, 'nome' => 'Bônus de Força', 'tipo' => 'numero', 'ordem' => 1]);
    $anao = ModuloConteudo::create([
        'modulo_id' => $racas->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Anão', 'visibilidade' => 'publico',
        'data_json' => [$bonusForca->id => 2.0],
    ]);

    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $forcaBase = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Força Base', 'tipo' => 'numero', 'ordem' => 1]);
    $forcaTotal = Campo::create([
        'modulo_id' => $atributos->id, 'nome' => 'Força Total', 'tipo' => 'numero', 'ordem' => 2,
        'modo' => 'formula', 'formula' => 'forca_base + bonus_de_forca', 'formula_travada' => true,
    ]);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $ficha->conteudos()->attach($anao->id);
    $this->actingAs($jogadorUser);

    $editor = Livewire::test(FichaEditor::class, ['ficha' => $ficha])
        ->set("valoresCampos.{$forcaBase->id}", 14);

    expect($editor->viewData('valoresFormulaCalculados')[$forcaTotal->id])->toBe(16.0);
});

test('ficha soma bonus numerico plano entre dois conteudos escolhidos com o mesmo campo', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $classes = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'classes']);
    $pvBase = Campo::create(['modulo_id' => $classes->id, 'nome' => 'PV Base', 'tipo' => 'numero', 'ordem' => 1]);
    $guerreiro = ModuloConteudo::create([
        'modulo_id' => $classes->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Guerreiro', 'visibilidade' => 'publico',
        'data_json' => [$pvBase->id => 10.0],
    ]);
    $mago = ModuloConteudo::create([
        'modulo_id' => $classes->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Mago', 'visibilidade' => 'publico',
        'data_json' => [$pvBase->id => 6.0],
    ]);

    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $usaPvBase = Campo::create([
        'modulo_id' => $atributos->id, 'nome' => 'Usa PV Base', 'tipo' => 'numero', 'ordem' => 1,
        'modo' => 'formula', 'formula' => 'pv_base', 'formula_travada' => true,
    ]);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $ficha->conteudos()->attach([$guerreiro->id => ['level' => 1], $mago->id => ['level' => 1]]);
    $this->actingAs($jogadorUser);

    expect(Livewire::test(FichaEditor::class, ['ficha' => $ficha])->viewData('valoresFormulaCalculados')[$usaPvBase->id])->toBe(16.0);
});

test('ficha resolve booleano plano de conteudo escolhido via se()', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $racas = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'racas']);
    $visao = Campo::create(['modulo_id' => $racas->id, 'nome' => 'Visão no Escuro', 'tipo' => 'booleano', 'ordem' => 1]);
    $anao = ModuloConteudo::create([
        'modulo_id' => $racas->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Anão', 'visibilidade' => 'publico',
        'data_json' => [$visao->id => true],
    ]);
    $humano = ModuloConteudo::create([
        'modulo_id' => $racas->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Humano', 'visibilidade' => 'publico',
        'data_json' => [$visao->id => false],
    ]);

    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $usaVisao = Campo::create([
        'modulo_id' => $atributos->id, 'nome' => 'Enxerga no Escuro', 'tipo' => 'numero', 'ordem' => 1,
        'modo' => 'formula', 'formula' => 'se(visao_no_escuro, 1, 0)', 'formula_travada' => true,
    ]);

    $jogadorUser = User::factory()->create();
    $fichaAnao = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói Anão']);
    $fichaAnao->conteudos()->attach($anao->id);
    $fichaHumano = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói Humano']);
    $fichaHumano->conteudos()->attach($humano->id);
    $this->actingAs($jogadorUser);

    expect(Livewire::test(FichaEditor::class, ['ficha' => $fichaAnao])->viewData('valoresFormulaCalculados')[$usaVisao->id])->toBe(1.0);
    expect(Livewire::test(FichaEditor::class, ['ficha' => $fichaHumano])->viewData('valoresFormulaCalculados')[$usaVisao->id])->toBe(0.0);
});

test('dois conteudos escolhidos com o mesmo campo booleano nao dobram o valor -- OR, nao soma', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $classes = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'classes']);
    $visao = Campo::create(['modulo_id' => $classes->id, 'nome' => 'Visão no Escuro', 'tipo' => 'booleano', 'ordem' => 1]);
    $classeA = ModuloConteudo::create([
        'modulo_id' => $classes->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Classe A', 'visibilidade' => 'publico',
        'data_json' => [$visao->id => true],
    ]);
    $classeB = ModuloConteudo::create([
        'modulo_id' => $classes->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Classe B', 'visibilidade' => 'publico',
        'data_json' => [$visao->id => true],
    ]);

    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    // multiplica em vez de usar se() -- se() só testaria "!= 0", o que
    // mascararia o bug de somar 2.0 em vez de manter 1.0 (ver docs).
    $bonusVisao = Campo::create([
        'modulo_id' => $atributos->id, 'nome' => 'Bônus de Visão', 'tipo' => 'numero', 'ordem' => 1,
        'modo' => 'formula', 'formula' => 'visao_no_escuro * 5', 'formula_travada' => true,
    ]);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $ficha->conteudos()->attach([$classeA->id => ['level' => 1], $classeB->id => ['level' => 1]]);
    $this->actingAs($jogadorUser);

    expect(Livewire::test(FichaEditor::class, ['ficha' => $ficha])->viewData('valoresFormulaCalculados')[$bonusVisao->id])->toBe(5.0);
});

// ── Treino concedido por conteudo escolhido, sem campo manual na ficha
// ── (Achado 2 -- ja resolvido por variaveisDeConteudosEscolhidos(), estas
// ── travam o comportamento e a nuance documentados em decisoes-estruturais).

test('antecedente escolhido concede treino automaticamente -- ficha nao precisa de campo booleano proprio', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $antecedentes = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Antecedentes']);
    $treinoFurtividade = Campo::create(['modulo_id' => $antecedentes->id, 'nome' => 'Treinado em Furtividade', 'tipo' => 'booleano', 'ordem' => 1]);
    $criminoso = ModuloConteudo::create([
        'modulo_id' => $antecedentes->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Criminoso', 'visibilidade' => 'publico',
        'data_json' => [$treinoFurtividade->id => true],
    ]);

    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    // o modulo papel=ficha NUNCA tem um Campo "Treinado em Furtividade" --
    // a fórmula só enxerga o nome porque o Criminoso foi escolhido.
    $bonusFurtividade = Campo::create([
        'modulo_id' => $atributos->id, 'nome' => 'Bônus de Furtividade', 'tipo' => 'numero', 'ordem' => 1,
        'modo' => 'formula', 'formula' => 'se(treinado_em_furtividade, 5, 0)', 'formula_travada' => true,
    ]);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $ficha->conteudos()->attach($criminoso->id);
    $this->actingAs($jogadorUser);

    $editor = Livewire::test(FichaEditor::class, ['ficha' => $ficha]);
    expect($editor->viewData('valoresFormulaCalculados')[$bonusFurtividade->id])->toBe(5.0);
    expect($editor->viewData('errosFormula')[$bonusFurtividade->id] ?? null)->toBeNull();
});

test('sem nenhum conteudo que conceda o treino, a formula da erro isolado -- nao vira false silenciosamente', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $antecedentes = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Antecedentes']);
    $treinoFurtividade = Campo::create(['modulo_id' => $antecedentes->id, 'nome' => 'Treinado em Furtividade', 'tipo' => 'booleano', 'ordem' => 1]);
    ModuloConteudo::create([
        'modulo_id' => $antecedentes->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Criminoso', 'visibilidade' => 'publico',
        'data_json' => [$treinoFurtividade->id => true],
    ]);

    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $ok = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Força', 'tipo' => 'numero', 'ordem' => 1]);
    $bonusFurtividade = Campo::create([
        'modulo_id' => $atributos->id, 'nome' => 'Bônus de Furtividade', 'tipo' => 'numero', 'ordem' => 2,
        'modo' => 'formula', 'formula' => 'se(treinado_em_furtividade, 5, 0)', 'formula_travada' => true,
    ]);

    $jogadorUser = User::factory()->create();
    // ficha nova, NENHUM antecedente escolhido ainda.
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $this->actingAs($jogadorUser);

    $editor = Livewire::test(FichaEditor::class, ['ficha' => $ficha])
        ->set("valoresCampos.{$ok->id}", 10)
        ->assertOk();

    // erro fica ISOLADO só no campo que usa o nome ainda não concedido --
    // não derruba os outros campos da ficha, e principalmente não vira
    // 0.0/false silenciosamente (mascararia erro de digitação de verdade).
    expect($editor->viewData('errosFormula')[$bonusFurtividade->id])->toContain('desconhecido');
    expect($editor->viewData('valoresFormulaCalculados')[$bonusFurtividade->id] ?? null)->toBeNull();
});

test('resultado de campo modo formula de item de catalogo fica exposto pra formula da ficha', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $classes = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'classes']);
    $dadoVida = Campo::create(['modulo_id' => $classes->id, 'nome' => 'Dado de Vida Numero', 'tipo' => 'numero', 'ordem' => 1]);
    $pvBase = Campo::create([
        'modulo_id' => $classes->id, 'nome' => 'PV Base', 'tipo' => 'numero', 'ordem' => 2,
        'modo' => 'formula', 'formula' => 'dado_de_vida_numero * 2',
    ]);
    $guerreiro = ModuloConteudo::create([
        'modulo_id' => $classes->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Guerreiro', 'visibilidade' => 'publico',
        'data_json' => [$dadoVida->id => 10.0, $pvBase->id => 20.0], // já calculado por ConteudoController::montarDataJson()
    ]);

    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $usaPvBase = Campo::create([
        'modulo_id' => $atributos->id, 'nome' => 'Usa PV Base', 'tipo' => 'numero', 'ordem' => 1,
        'modo' => 'formula', 'formula' => 'pv_base + 5', 'formula_travada' => true,
    ]);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $ficha->conteudos()->attach($guerreiro->id);
    $this->actingAs($jogadorUser);

    expect(Livewire::test(FichaEditor::class, ['ficha' => $ficha])->viewData('valoresFormulaCalculados')[$usaPvBase->id])->toBe(25.0);
});

test('campo novo adicionado ao modulo depois que o conteudo ja existia nao quebra formula da ficha', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $racas = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'racas']);
    $humano = ModuloConteudo::create(['modulo_id' => $racas->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Humano', 'visibilidade' => 'publico']);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $ficha->conteudos()->attach($humano->id);
    $this->actingAs($jogadorUser);

    // campo criado DEPOIS do conteúdo já ter sido escolhido -- data_json
    // do Humano nunca teve essa chave.
    $bonusForca = Campo::create(['modulo_id' => $racas->id, 'nome' => 'Bônus de Força', 'tipo' => 'numero', 'ordem' => 1]);

    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $usaBonus = Campo::create([
        'modulo_id' => $atributos->id, 'nome' => 'Usa Bônus', 'tipo' => 'numero', 'ordem' => 1,
        'modo' => 'formula', 'formula' => 'bonus_de_forca + 10', 'formula_travada' => true,
    ]);

    expect(Livewire::test(FichaEditor::class, ['ficha' => $ficha])->viewData('valoresFormulaCalculados')[$usaBonus->id])->toBe(10.0);
});

test('dois campos planos de modulos diferentes com o mesmo nome normalizado nao sao somados', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $classes = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'classes']);
    $talentos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Talentos']);
    $bonusClasse = Campo::create(['modulo_id' => $classes->id, 'nome' => 'Bônus', 'tipo' => 'numero', 'ordem' => 1]);
    $bonusTalento = Campo::create(['modulo_id' => $talentos->id, 'nome' => 'Bônus', 'tipo' => 'numero', 'ordem' => 1]);

    $guerreiro = ModuloConteudo::create([
        'modulo_id' => $classes->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Guerreiro', 'visibilidade' => 'publico',
        'data_json' => [$bonusClasse->id => 5.0],
    ]);
    $duro = ModuloConteudo::create([
        'modulo_id' => $talentos->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Durão', 'visibilidade' => 'publico',
        'data_json' => [$bonusTalento->id => 10.0],
    ]);

    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $usaBonus = Campo::create([
        'modulo_id' => $atributos->id, 'nome' => 'Usa Bônus', 'tipo' => 'numero', 'ordem' => 1,
        'modo' => 'formula', 'formula' => 'bonus', 'formula_travada' => true,
    ]);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $ficha->conteudos()->attach($guerreiro->id);
    $ficha->conteudos()->attach($duro->id);
    $this->actingAs($jogadorUser);

    $editor = Livewire::test(FichaEditor::class, ['ficha' => $ficha]);

    expect($editor->viewData('errosFormula')[$usaBonus->id])->toContain('desconhecido');
});

test('ficha editor mostra painel expandivel com todos os campos do conteudo escolhido, incluindo descricao', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $racas = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'racas']);
    $bonusForca = Campo::create(['modulo_id' => $racas->id, 'nome' => 'Bônus de Força', 'tipo' => 'numero', 'ordem' => 1]);
    $bonusExtra = Campo::create(['modulo_id' => $racas->id, 'nome' => 'Bônus Nunca Preenchido', 'tipo' => 'numero', 'ordem' => 2]);
    $tamanho = Campo::create(['modulo_id' => $racas->id, 'nome' => 'Tamanho', 'tipo' => 'texto', 'ordem' => 3]);
    $anao = ModuloConteudo::create([
        'modulo_id' => $racas->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Anão', 'visibilidade' => 'publico',
        'descricao' => 'Baixos e resistentes.',
        'data_json' => [$bonusForca->id => 2.0, $tamanho->id => 'Médio'],
    ]);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $ficha->conteudos()->attach($anao->id);
    $this->actingAs($jogadorUser);

    // o painel de detalhes fica em x-show (Alpine, escondido até clicar em
    // "expandir"), mas o conteúdo já vem no HTML -- inclusive campos texto/
    // lista/dado, não só número/booleano como no resumo antigo, e campos
    // sem valor aparecem com o placeholder em vez de sumir.
    Livewire::test(FichaEditor::class, ['ficha' => $ficha])
        ->assertSee('Baixos e resistentes.')
        ->assertSee('Bônus de Força')
        ->assertSee('Bônus Nunca Preenchido')
        ->assertSee('— não preenchido —')
        ->assertSee('Tamanho')
        ->assertSee('Médio');
});

// ── ModuloConteudoPrerequisito aplicado ao escolher conteúdo (Achado A) ─────

test('adicionar conteudo com pre-requisito tipo=item nao atendido bloqueia', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $talentos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Talentos']);
    $basico = ModuloConteudo::create(['modulo_id' => $talentos->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Talento Básico', 'visibilidade' => 'publico']);
    $avancado = ModuloConteudo::create(['modulo_id' => $talentos->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Talento Avançado', 'visibilidade' => 'publico']);
    $avancado->prerequisitos()->create(['tipo' => ModuloConteudoPrerequisito::TIPO_ITEM, 'prerequisito_conteudo_id' => $basico->id, 'ordem' => 0]);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $this->actingAs($jogadorUser);

    Livewire::test(FichaEditor::class, ['ficha' => $ficha])
        ->set("novoConteudoId.{$talentos->id}", $avancado->id)
        ->call('adicionarConteudo', $talentos->id)
        ->assertHasErrors("novoConteudoId.{$talentos->id}")
        ->assertSee('Pré-requisito não atendido');

    expect($ficha->conteudos()->where('modulo_conteudo_id', $avancado->id)->exists())->toBeFalse();
});

test('adicionar conteudo com pre-requisito tipo=item atendido permite', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $talentos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Talentos']);
    $basico = ModuloConteudo::create(['modulo_id' => $talentos->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Talento Básico', 'visibilidade' => 'publico']);
    $avancado = ModuloConteudo::create(['modulo_id' => $talentos->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Talento Avançado', 'visibilidade' => 'publico']);
    $avancado->prerequisitos()->create(['tipo' => ModuloConteudoPrerequisito::TIPO_ITEM, 'prerequisito_conteudo_id' => $basico->id, 'ordem' => 0]);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $ficha->conteudos()->attach($basico->id);
    $this->actingAs($jogadorUser);

    Livewire::test(FichaEditor::class, ['ficha' => $ficha])
        ->set("novoConteudoId.{$talentos->id}", $avancado->id)
        ->call('adicionarConteudo', $talentos->id)
        ->assertHasNoErrors();

    expect($ficha->conteudos()->where('modulo_conteudo_id', $avancado->id)->exists())->toBeTrue();
});

test('pre-requisito tipo=item cujo alvo esta em outro modulo funciona normalmente', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $classes = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Classes']);
    $guerreiro = ModuloConteudo::create(['modulo_id' => $classes->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Guerreiro', 'visibilidade' => 'publico']);
    $talentos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Talentos']);
    $talentoDeGuerreiro = ModuloConteudo::create(['modulo_id' => $talentos->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Ataque Extra', 'visibilidade' => 'publico']);
    // pré-requisito aponta pra um conteúdo de OUTRO módulo (Classes, não
    // Talentos) -- prova que a checagem em runtime não presume mesmo
    // módulo, só a tela do Criador restringe a lista de escolha.
    $talentoDeGuerreiro->prerequisitos()->create(['tipo' => ModuloConteudoPrerequisito::TIPO_ITEM, 'prerequisito_conteudo_id' => $guerreiro->id, 'ordem' => 0]);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $ficha->conteudos()->attach($guerreiro->id);
    $this->actingAs($jogadorUser);

    Livewire::test(FichaEditor::class, ['ficha' => $ficha])
        ->set("novoConteudoId.{$talentos->id}", $talentoDeGuerreiro->id)
        ->call('adicionarConteudo', $talentos->id)
        ->assertHasNoErrors();

    expect($ficha->conteudos()->where('modulo_conteudo_id', $talentoDeGuerreiro->id)->exists())->toBeTrue();
});

test('adicionar conteudo com pre-requisito tipo=atributo (nivel embutido) nao atendido bloqueia', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $talentos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Talentos']);
    $poderoso = ModuloConteudo::create(['modulo_id' => $talentos->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Talento Poderoso', 'visibilidade' => 'publico']);
    $poderoso->prerequisitos()->create(['tipo' => ModuloConteudoPrerequisito::TIPO_ATRIBUTO, 'atributo' => 'nivel', 'valor_minimo' => 5, 'ordem' => 0]);

    $jogadorUser = User::factory()->create();
    // ficha sem classe escolhida -> Ficha::nivel() cai no default 1, abaixo do mínimo de 5.
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $this->actingAs($jogadorUser);

    Livewire::test(FichaEditor::class, ['ficha' => $ficha])
        ->set("novoConteudoId.{$talentos->id}", $poderoso->id)
        ->call('adicionarConteudo', $talentos->id)
        ->assertHasErrors("novoConteudoId.{$talentos->id}");

    expect($ficha->conteudos()->where('modulo_conteudo_id', $poderoso->id)->exists())->toBeFalse();
});

test('adicionar conteudo com pre-requisito tipo=atributo atendido exatamente no minimo permite', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    // nome 'classes' em minúsculo -- convenção que Modulo::ehClasse() reconhece sem papel_catalogo explícito.
    $classes = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'classes']);
    $guerreiro = ModuloConteudo::create(['modulo_id' => $classes->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Guerreiro', 'visibilidade' => 'publico']);
    $talentos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Talentos']);
    $poderoso = ModuloConteudo::create(['modulo_id' => $talentos->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Talento Poderoso', 'visibilidade' => 'publico']);
    $poderoso->prerequisitos()->create(['tipo' => ModuloConteudoPrerequisito::TIPO_ATRIBUTO, 'atributo' => 'nivel', 'valor_minimo' => 5, 'ordem' => 0]);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    // nível EXATAMENTE 5 -- prova a fronteira >=, não só folgado.
    $ficha->conteudos()->attach($guerreiro->id, ['level' => 5]);
    $this->actingAs($jogadorUser);

    Livewire::test(FichaEditor::class, ['ficha' => $ficha])
        ->set("novoConteudoId.{$talentos->id}", $poderoso->id)
        ->call('adicionarConteudo', $talentos->id)
        ->assertHasNoErrors();

    expect($ficha->conteudos()->where('modulo_conteudo_id', $poderoso->id)->exists())->toBeTrue();
});

test('pre-requisito tipo=atributo pode referenciar um campo comum da ficha, nao so nivel', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $forca = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Força', 'tipo' => 'numero', 'ordem' => 1]);
    $talentos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Talentos']);
    $poderoso = ModuloConteudo::create(['modulo_id' => $talentos->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Talento Poderoso', 'visibilidade' => 'publico']);
    $poderoso->prerequisitos()->create(['tipo' => ModuloConteudoPrerequisito::TIPO_ATRIBUTO, 'atributo' => 'Força', 'valor_minimo' => 13, 'ordem' => 0]);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    FichaCampo::create(['ficha_id' => $ficha->id, 'campo_id' => $forca->id, 'valor' => '10']);
    $this->actingAs($jogadorUser);

    Livewire::test(FichaEditor::class, ['ficha' => $ficha])
        ->set("novoConteudoId.{$talentos->id}", $poderoso->id)
        ->call('adicionarConteudo', $talentos->id)
        ->assertHasErrors("novoConteudoId.{$talentos->id}");

    FichaCampo::where('ficha_id', $ficha->id)->where('campo_id', $forca->id)->update(['valor' => '13']);

    Livewire::test(FichaEditor::class, ['ficha' => $ficha])
        ->set("novoConteudoId.{$talentos->id}", $poderoso->id)
        ->call('adicionarConteudo', $talentos->id)
        ->assertHasNoErrors();

    expect($ficha->conteudos()->where('modulo_conteudo_id', $poderoso->id)->exists())->toBeTrue();
});

test('pre-requisito tipo=atributo com nome que nao resolve pra nada bloqueia -- gate fechado por padrao', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $talentos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Talentos']);
    $poderoso = ModuloConteudo::create(['modulo_id' => $talentos->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Talento Poderoso', 'visibilidade' => 'publico']);
    // erro de digitação do Criador -- nenhum Campo nem variável embutida se chama isso.
    $poderoso->prerequisitos()->create(['tipo' => ModuloConteudoPrerequisito::TIPO_ATRIBUTO, 'atributo' => 'sabedoria_ancestral', 'valor_minimo' => 10, 'ordem' => 0]);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $this->actingAs($jogadorUser);

    Livewire::test(FichaEditor::class, ['ficha' => $ficha])
        ->set("novoConteudoId.{$talentos->id}", $poderoso->id)
        ->call('adicionarConteudo', $talentos->id)
        ->assertHasErrors("novoConteudoId.{$talentos->id}");

    expect($ficha->conteudos()->where('modulo_conteudo_id', $poderoso->id)->exists())->toBeFalse();
});

test('pre-requisito tipo=texto nunca bloqueia, mesmo prosa livre nao verificavel', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $talentos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Talentos']);
    $poderoso = ModuloConteudo::create(['modulo_id' => $talentos->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Talento Poderoso', 'visibilidade' => 'publico']);
    $poderoso->prerequisitos()->create(['tipo' => ModuloConteudoPrerequisito::TIPO_TEXTO, 'texto' => 'Aprovação do mestre', 'ordem' => 0]);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $this->actingAs($jogadorUser);

    Livewire::test(FichaEditor::class, ['ficha' => $ficha])
        ->set("novoConteudoId.{$talentos->id}", $poderoso->id)
        ->call('adicionarConteudo', $talentos->id)
        ->assertHasNoErrors();

    expect($ficha->conteudos()->where('modulo_conteudo_id', $poderoso->id)->exists())->toBeTrue();
});

test('dois pre-requisitos, so um nao atendido, ainda bloqueia', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $talentos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Talentos']);
    $basico = ModuloConteudo::create(['modulo_id' => $talentos->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Talento Básico', 'visibilidade' => 'publico']);
    $avancado = ModuloConteudo::create(['modulo_id' => $talentos->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Talento Avançado', 'visibilidade' => 'publico']);
    $avancado->prerequisitos()->create(['tipo' => ModuloConteudoPrerequisito::TIPO_ITEM, 'prerequisito_conteudo_id' => $basico->id, 'ordem' => 0]);
    $avancado->prerequisitos()->create(['tipo' => ModuloConteudoPrerequisito::TIPO_ATRIBUTO, 'atributo' => 'nivel', 'valor_minimo' => 5, 'ordem' => 1]);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    // atende o pré-requisito de item, mas fica no nível padrão 1 -- falta o de atributo.
    $ficha->conteudos()->attach($basico->id);
    $this->actingAs($jogadorUser);

    Livewire::test(FichaEditor::class, ['ficha' => $ficha])
        ->set("novoConteudoId.{$talentos->id}", $avancado->id)
        ->call('adicionarConteudo', $talentos->id)
        ->assertHasErrors("novoConteudoId.{$talentos->id}");

    expect($ficha->conteudos()->where('modulo_conteudo_id', $avancado->id)->exists())->toBeFalse();
});

// ── Modulo::selecao_unica ────────────────────────────────────────────────────

test('novo modulo nasce com selecao_unica=false por padrao', function () {
    [, $sistema] = criarSistemaComCriador();

    $modulo = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Magias', 'papel' => 'catalogo']);

    expect($modulo->selecao_unica)->toBeFalse();
});

test('marcar modulo como papel=ficha via update sempre volta selecao_unica pra false', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $this->actingAs($criadorUser);
    $modulo = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Raça', 'papel' => 'catalogo', 'selecao_unica' => true]);

    $this->put(route('criador.sistemas.modulos.update', [$sistema, $modulo]), [
        'nome' => 'Raça', 'papel' => 'ficha',
    ]);

    expect($modulo->fresh()->selecao_unica)->toBeFalse();
});

test('alternarSelecaoUnica nao faz nada em modulo papel=ficha', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $modulo = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $this->actingAs($criadorUser);

    Livewire::test(ModulosIndex::class, ['sistema' => $sistema])
        ->call('alternarSelecaoUnica', $modulo->id);

    expect($modulo->fresh()->selecao_unica)->toBeFalse();
});

test('alternarSelecaoUnica liga e desliga em modulo papel=catalogo', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $modulo = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Raça', 'papel' => 'catalogo']);
    $this->actingAs($criadorUser);

    Livewire::test(ModulosIndex::class, ['sistema' => $sistema])->call('alternarSelecaoUnica', $modulo->id);
    expect($modulo->fresh()->selecao_unica)->toBeTrue();

    Livewire::test(ModulosIndex::class, ['sistema' => $sistema])->call('alternarSelecaoUnica', $modulo->id);
    expect($modulo->fresh()->selecao_unica)->toBeFalse();
});

test('modulo selecao_unica bloqueia escolher um segundo item, mesmo chamando adicionarConteudo direto', function () {
    // usuário: "faça com que no modulo o criador pode colocar a opção de
    // escolher apenas um" -- ex: Raça só pode ter 1, diferente de Classes
    // (multiclasse, ver Ficha::classesAtuais()) ou Magias/Itens.
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $racas = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Raça', 'papel' => 'catalogo', 'selecao_unica' => true]);
    $humano = ModuloConteudo::create(['modulo_id' => $racas->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Humano', 'visibilidade' => 'publico']);
    $elfo = ModuloConteudo::create(['modulo_id' => $racas->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Elfo', 'visibilidade' => 'publico']);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $this->actingAs($jogadorUser);

    $editor = Livewire::test(FichaEditor::class, ['ficha' => $ficha])
        ->set("novoConteudoId.{$racas->id}", $humano->id)
        ->call('adicionarConteudo', $racas->id);

    expect($ficha->conteudos()->where('modulo_conteudo_id', $humano->id)->exists())->toBeTrue();

    // tenta escolher um SEGUNDO item do mesmo módulo -- selecao_unica barra,
    // mesmo que o jogador force a chamada (devtools/wire:click reenviado).
    $editor->set("novoConteudoId.{$racas->id}", $elfo->id)
        ->call('adicionarConteudo', $racas->id);

    expect($ficha->conteudos()->where('modulo_conteudo_id', $elfo->id)->exists())->toBeFalse();
    expect($ficha->conteudos()->where('modulo_id', $racas->id)->count())->toBe(1);
});

test('modulo selecao_unica permite escolher outro item DEPOIS de remover o atual', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $racas = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Raça', 'papel' => 'catalogo', 'selecao_unica' => true]);
    $humano = ModuloConteudo::create(['modulo_id' => $racas->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Humano', 'visibilidade' => 'publico']);
    $elfo = ModuloConteudo::create(['modulo_id' => $racas->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Elfo', 'visibilidade' => 'publico']);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $ficha->conteudos()->attach($humano->id);
    $this->actingAs($jogadorUser);

    Livewire::test(FichaEditor::class, ['ficha' => $ficha])
        ->call('removerConteudo', $humano->id)
        ->set("novoConteudoId.{$racas->id}", $elfo->id)
        ->call('adicionarConteudo', $racas->id);

    expect($ficha->conteudos()->where('modulo_conteudo_id', $elfo->id)->exists())->toBeTrue();
});

test('ficha do jogador esconde o seletor de um modulo selecao_unica assim que tem 1 item escolhido', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $racas = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Raça', 'papel' => 'catalogo', 'selecao_unica' => true]);
    $humano = ModuloConteudo::create(['modulo_id' => $racas->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Humano', 'visibilidade' => 'publico']);
    ModuloConteudo::create(['modulo_id' => $racas->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Elfo', 'visibilidade' => 'publico']);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $ficha->conteudos()->attach($humano->id);
    $this->actingAs($jogadorUser);

    Livewire::test(FichaEditor::class, ['ficha' => $ficha])
        ->assertSee('Humano')
        ->assertDontSee('Elfo') // seletor sumiu -- Elfo nem aparece como opção
        ->assertSee('Escolha única');
});

// ── Campo::dado_combinado_id (dado combinado ao rolar) ──────────────────────

test('criador combina um campo dado com outro campo dado do mesmo sistema', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $fisico = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Físico', 'tipo' => 'dado', 'ordem' => 1]);
    $this->actingAs($criadorUser);

    Livewire::test(CamposManager::class, ['modulo' => $atributos])
        ->set('novoNome', 'Furtividade')
        ->set('novoTipo', 'dado')
        ->set('novoDadoCombinadoId', $fisico->id)
        ->call('adicionar')
        ->assertHasNoErrors();

    $furtividade = Campo::where('modulo_id', $atributos->id)->where('nome', 'Furtividade')->first();
    expect($furtividade->dado_combinado_id)->toBe($fisico->id);
});

test('dado_combinado_id so vale em campo tipo=dado', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $fisico = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Físico', 'tipo' => 'dado', 'ordem' => 1]);
    $this->actingAs($criadorUser);

    Livewire::test(CamposManager::class, ['modulo' => $atributos])
        ->set('novoNome', 'Nome Qualquer')
        ->set('novoTipo', 'numero')
        ->set('novoDadoCombinadoId', $fisico->id)
        ->call('adicionar')
        ->assertHasErrors('novoDadoCombinadoId');

    expect(Campo::where('modulo_id', $atributos->id)->where('nome', 'Nome Qualquer')->exists())->toBeFalse();
});

test('dado_combinado_id so vale em modulo papel=ficha', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $fisico = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Físico', 'tipo' => 'dado', 'ordem' => 1]);
    $criaturas = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Criaturas']); // papel=catalogo
    $this->actingAs($criadorUser);

    Livewire::test(CamposManager::class, ['modulo' => $criaturas])
        ->set('novoNome', 'Dano')
        ->set('novoTipo', 'dado')
        ->set('novoDadoCombinadoId', $fisico->id)
        ->call('adicionar')
        ->assertHasErrors('novoDadoCombinadoId');

    expect(Campo::where('modulo_id', $criaturas->id)->count())->toBe(0);
});

test('dado_combinado_id precisa apontar pra um campo que tambem e tipo=dado', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $forca = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Força', 'tipo' => 'numero', 'ordem' => 1]);
    $this->actingAs($criadorUser);

    Livewire::test(CamposManager::class, ['modulo' => $atributos])
        ->set('novoNome', 'Furtividade')
        ->set('novoTipo', 'dado')
        ->set('novoDadoCombinadoId', $forca->id)
        ->call('adicionar')
        ->assertHasErrors('novoDadoCombinadoId');

    expect(Campo::where('modulo_id', $atributos->id)->where('nome', 'Furtividade')->exists())->toBeFalse();
});

test('campo nao pode ser combinado com ele mesmo', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $fisico = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Físico', 'tipo' => 'dado', 'ordem' => 1]);
    $this->actingAs($criadorUser);

    Livewire::test(CamposManager::class, ['modulo' => $atributos])
        ->call('editar', $fisico->id)
        ->set('editDadoCombinadoId', $fisico->id)
        ->call('salvarEdicao')
        ->assertHasErrors('editDadoCombinadoId');

    expect($fisico->fresh()->dado_combinado_id)->toBeNull();
});

test('dado_combinado_id nao aceita campo de outro sistema', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);

    [$outroCriadorUser, $outroSistema] = criarSistemaComCriador(nome: 'Outro Sistema');
    $outroModulo = Modulo::create(['sistema_id' => $outroSistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $campoAlheio = Campo::create(['modulo_id' => $outroModulo->id, 'nome' => 'Físico', 'tipo' => 'dado', 'ordem' => 1]);

    $this->actingAs($criadorUser);
    Livewire::test(CamposManager::class, ['modulo' => $atributos])
        ->set('novoNome', 'Furtividade')
        ->set('novoTipo', 'dado')
        ->set('novoDadoCombinadoId', $campoAlheio->id)
        ->call('adicionar')
        ->assertHasErrors('novoDadoCombinadoId');

    expect(Campo::where('modulo_id', $atributos->id)->where('nome', 'Furtividade')->exists())->toBeFalse();
});

test('nao deixa excluir campo usado como dado combinado de outro', function () {
    [$criadorUser, $sistema] = criarSistemaComCriador();
    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $fisico = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Físico', 'tipo' => 'dado', 'ordem' => 1]);
    Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Furtividade', 'tipo' => 'dado', 'ordem' => 2, 'dado_combinado_id' => $fisico->id]);
    $this->actingAs($criadorUser);

    Livewire::test(CamposManager::class, ['modulo' => $atributos])
        ->call('excluir', $fisico->id);

    expect(Campo::where('id', $fisico->id)->exists())->toBeTrue();
});
