<?php

use App\Livewire\Jogador\FichaEditor;
use App\Models\Campo;
use App\Models\Ficha;
use App\Models\FichaCampo;
use App\Models\Modulo;
use App\Models\ModuloConteudo;
use App\Models\Sistema;
use App\Models\User;
use Database\Seeders\DndSistemaSeeder;
use Livewire\Livewire;

function criarCriadorESistemaDnd(): array
{
    $criadorUser = User::factory()->create();
    $sistema = Sistema::create(['criador_id' => $criadorUser->criador->id, 'nome' => 'D&D 5e', 'publico' => true]);

    return [$criadorUser->criador, $sistema];
}

test('monta os módulos papel=ficha (atributos, combate e pericias) corretamente', function () {
    [$criador, $sistema] = criarCriadorESistemaDnd();

    $modulos = (new DndSistemaSeeder())->seed($sistema, $criador);

    expect($modulos['atributos']->papel)->toBe(Modulo::PAPEL_FICHA);
    // 6 brutos + 6 modificadores + 6 "treinado em salvaguarda" + 6 salvaguardas.
    expect($modulos['atributos']->campos)->toHaveCount(24);
    expect($modulos['atributos']->campos->pluck('nome')->take(6)->all())
        ->toBe(['Força', 'Destreza', 'Constituição', 'Inteligência', 'Sabedoria', 'Carisma']);
    expect($modulos['atributos']->campos->firstWhere('nome', 'Modificador de Força')->tipo)->toBe(Campo::TIPO_NUMERO);
    expect($modulos['atributos']->campos->firstWhere('nome', 'Treinado em Salvaguarda de Força')->tipo)->toBe(Campo::TIPO_BOOLEANO);
    expect($modulos['atributos']->campos->firstWhere('nome', 'Salvaguarda de Força')->formula_travada)->toBeTrue();

    expect($modulos['combate']->papel)->toBe(Modulo::PAPEL_FICHA);
    expect($modulos['combate']->campos)->toHaveCount(6);
    expect($modulos['combate']->campos->firstWhere('nome', 'Inspiração')->tipo)->toBe('booleano');
    expect($modulos['combate']->campos->firstWhere('nome', 'Pontos de Vida')->rastreia_atual)->toBeTrue();
    expect($modulos['combate']->campos->firstWhere('nome', 'Classe de Armadura')->formula_travada)->toBeFalse();
    expect($modulos['combate']->campos->firstWhere('nome', 'Bônus de Proficiência')->formula_travada)->toBeTrue();

    expect($modulos['pericias']->papel)->toBe(Modulo::PAPEL_FICHA);
    // 18 perícias * 2 (treinado + valor calculado).
    expect($modulos['pericias']->campos)->toHaveCount(36);
    expect($modulos['pericias']->campos->firstWhere('nome', 'Furtividade')->formula_travada)->toBeTrue();
    expect($modulos['pericias']->campos->firstWhere('nome', 'Treinado em Furtividade')->tipo)->toBe(Campo::TIPO_BOOLEANO);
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

    expect(Modulo::where('sistema_id', $sistema->id)->count())->toBe(11); // atributos, combate, pericias, magias, habilidades, antecedentes, classes, racas, itens, condicoes, criaturas
    expect(ModuloConteudo::whereHas('modulo', fn ($q) => $q->where('sistema_id', $sistema->id)->where('nome', 'magias'))->count())->toBe(7);
    expect(Campo::whereHas('modulo', fn ($q) => $q->where('sistema_id', $sistema->id)->where('nome', 'classes'))->count())->toBe(4);
    expect(Campo::whereHas('modulo', fn ($q) => $q->where('sistema_id', $sistema->id)->where('nome', 'Perícias'))->count())->toBe(36);
});

test('condicoes usam a descricao nativa do conteudo, sem precisar de campo extra', function () {
    [$criador, $sistema] = criarCriadorESistemaDnd();

    $modulos = (new DndSistemaSeeder())->seed($sistema, $criador);

    $paralisado = ModuloConteudo::where('modulo_id', $modulos['condicoes']->id)->where('nome', 'Paralisado')->first();
    expect($paralisado->descricao)->not->toBeEmpty();
});

// ── Fórmulas calculadas de verdade (enriquecimento 2026-09-14) ─────────────

test('modificador de forca calcula certo a partir do valor bruto', function () {
    [$criador, $sistema] = criarCriadorESistemaDnd();
    $modulos = (new DndSistemaSeeder())->seed($sistema, $criador);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $campoForca = $modulos['atributos']->campos->firstWhere('nome', 'Força');
    $campoModificador = $modulos['atributos']->campos->firstWhere('nome', 'Modificador de Força');
    FichaCampo::create(['ficha_id' => $ficha->id, 'campo_id' => $campoForca->id, 'valor' => '16']);
    $this->actingAs($jogadorUser);

    $editor = Livewire::test(FichaEditor::class, ['ficha' => $ficha]);
    expect($editor->viewData('valoresFormulaCalculados')[$campoModificador->id])->toBe(3.0);
});

test('bonus de proficiencia calcula certo a partir do nivel da classe escolhida', function () {
    [$criador, $sistema] = criarCriadorESistemaDnd();
    $modulos = (new DndSistemaSeeder())->seed($sistema, $criador);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $guerreiro = ModuloConteudo::where('modulo_id', $modulos['classes']->id)->where('nome', 'Guerreiro')->first();
    $ficha->conteudos()->attach($guerreiro->id, ['level' => 5]);
    $campoBonus = $modulos['combate']->campos->firstWhere('nome', 'Bônus de Proficiência');
    $this->actingAs($jogadorUser);

    // nível 5 -> teto(5/4)+1 = 2+1 = 3.
    $editor = Livewire::test(FichaEditor::class, ['ficha' => $ficha]);
    expect($editor->viewData('valoresFormulaCalculados')[$campoBonus->id])->toBe(3.0);
});

test('pericia treinada soma modificador do atributo-chave com bonus de proficiencia, destreinada fica so o modificador', function () {
    [$criador, $sistema] = criarCriadorESistemaDnd();
    $modulos = (new DndSistemaSeeder())->seed($sistema, $criador);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $guerreiro = ModuloConteudo::where('modulo_id', $modulos['classes']->id)->where('nome', 'Guerreiro')->first();
    $ficha->conteudos()->attach($guerreiro->id, ['level' => 5]); // bônus de proficiência = 3
    $campoDestreza = $modulos['atributos']->campos->firstWhere('nome', 'Destreza');
    FichaCampo::create(['ficha_id' => $ficha->id, 'campo_id' => $campoDestreza->id, 'valor' => '14']); // modificador = 2
    $campoTreinado = $modulos['pericias']->campos->firstWhere('nome', 'Treinado em Furtividade');
    $campoFurtividade = $modulos['pericias']->campos->firstWhere('nome', 'Furtividade');
    $this->actingAs($jogadorUser);

    FichaCampo::create(['ficha_id' => $ficha->id, 'campo_id' => $campoTreinado->id, 'valor' => '1']);
    expect(Livewire::test(FichaEditor::class, ['ficha' => $ficha])->viewData('valoresFormulaCalculados')[$campoFurtividade->id])->toBe(5.0);

    FichaCampo::where('ficha_id', $ficha->id)->where('campo_id', $campoTreinado->id)->update(['valor' => '0']);
    expect(Livewire::test(FichaEditor::class, ['ficha' => $ficha])->viewData('valoresFormulaCalculados')[$campoFurtividade->id])->toBe(2.0);
});

test('salvaguarda treinada soma modificador do atributo com bonus de proficiencia', function () {
    [$criador, $sistema] = criarCriadorESistemaDnd();
    $modulos = (new DndSistemaSeeder())->seed($sistema, $criador);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $guerreiro = ModuloConteudo::where('modulo_id', $modulos['classes']->id)->where('nome', 'Guerreiro')->first();
    $ficha->conteudos()->attach($guerreiro->id, ['level' => 5]); // bônus de proficiência = 3
    $campoForca = $modulos['atributos']->campos->firstWhere('nome', 'Força');
    FichaCampo::create(['ficha_id' => $ficha->id, 'campo_id' => $campoForca->id, 'valor' => '18']); // modificador = 4
    $campoTreinado = $modulos['atributos']->campos->firstWhere('nome', 'Treinado em Salvaguarda de Força');
    FichaCampo::create(['ficha_id' => $ficha->id, 'campo_id' => $campoTreinado->id, 'valor' => '1']);
    $campoSalvaguarda = $modulos['atributos']->campos->firstWhere('nome', 'Salvaguarda de Força');
    $this->actingAs($jogadorUser);

    // 4 (modificador) + 3 (proficiência, treinada) = 7.
    $editor = Livewire::test(FichaEditor::class, ['ficha' => $ficha]);
    expect($editor->viewData('valoresFormulaCalculados')[$campoSalvaguarda->id])->toBe(7.0);
});

test('classe de armadura destravada aceita override manual sem perder a sugestao calculada', function () {
    [$criador, $sistema] = criarCriadorESistemaDnd();
    $modulos = (new DndSistemaSeeder())->seed($sistema, $criador);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $campoDestreza = $modulos['atributos']->campos->firstWhere('nome', 'Destreza');
    FichaCampo::create(['ficha_id' => $ficha->id, 'campo_id' => $campoDestreza->id, 'valor' => '14']); // modificador = 2
    $campoCa = $modulos['combate']->campos->firstWhere('nome', 'Classe de Armadura');
    // usando armadura pesada -- digita 18 direto, ignorando a sugestão de 12 (10+2).
    FichaCampo::create(['ficha_id' => $ficha->id, 'campo_id' => $campoCa->id, 'valor' => '18']);
    $this->actingAs($jogadorUser);

    $editor = Livewire::test(FichaEditor::class, ['ficha' => $ficha]);
    expect($editor->viewData('valoresFormulaCalculados')[$campoCa->id])->toBe(12.0); // sugestão calculada continua disponível
    expect($ficha->maximoEfetivo($campoCa))->toBe(18.0); // valor efetivo é o digitado, destravada nunca força a sugestão por cima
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

    // Força 18 -> modificador +4, calculado de ponta a ponta pelo seeder completo.
    $campoModificador = \App\Models\Campo::whereHas('modulo', fn ($q) => $q->where('sistema_id', $dyd->id)->where('nome', 'Atributos'))
        ->where('nome', 'Modificador de Força')->first();
    expect($aldric->valoresFormula()['sugestoes'][$campoModificador->id])->toBe(4.0);

    $sylaveth = \App\Models\Ficha::where('nome', 'Sylaveth')->first();
    expect($sylaveth->conteudos()->whereHas('modulo', fn ($q) => $q->where('nome', 'magias'))->count())->toBe(2);
    expect($sylaveth->conteudos()->whereHas('modulo', fn ($q) => $q->where('nome', 'antecedentes'))->count())->toBe(1);
});
