<?php

use App\Livewire\Jogador\FichaEditor;
use App\Models\Campo;
use App\Models\FichaCampo;
use App\Models\Modulo;
use App\Models\ModuloConteudo;
use App\Models\Sistema;
use App\Models\User;
use Database\Seeders\TormentaSistemaSeeder;
use Livewire\Livewire;

function criarCriadorESistemaTormenta(): array
{
    $criadorUser = User::factory()->create();
    $sistema = Sistema::create(['criador_id' => $criadorUser->criador->id, 'nome' => 'Tormenta20', 'publico' => true]);

    return [$criadorUser->criador, $sistema];
}

test('monta os módulos papel=ficha (atributos, combate e pericias) corretamente', function () {
    [$criador, $sistema] = criarCriadorESistemaTormenta();

    $modulos = (new TormentaSistemaSeeder())->seed($sistema, $criador);

    expect($modulos['atributos']->papel)->toBe(Modulo::PAPEL_FICHA);
    // 6 brutos + 6 modificadores -- sem salvaguardas separadas, T20 trata isso como perícia.
    expect($modulos['atributos']->campos)->toHaveCount(12);
    expect($modulos['atributos']->campos->firstWhere('nome', 'Modificador de Inteligência')->formula_travada)->toBeTrue();

    expect($modulos['combate']->papel)->toBe(Modulo::PAPEL_FICHA);
    expect($modulos['combate']->campos)->toHaveCount(6);
    expect($modulos['combate']->campos->firstWhere('nome', 'Pontos de Vida')->rastreia_atual)->toBeTrue();
    expect($modulos['combate']->campos->firstWhere('nome', 'Pontos de Mana')->rastreia_atual)->toBeTrue();
    expect($modulos['combate']->campos->firstWhere('nome', 'Defesa')->formula_travada)->toBeFalse();
    expect($modulos['combate']->campos->firstWhere('nome', 'Iniciativa')->formula_travada)->toBeTrue();

    // 30 perícias oficiais (Fortitude/Reflexos/Vontade inclusas) * 2 (treinado + calculada).
    expect($modulos['pericias']->papel)->toBe(Modulo::PAPEL_FICHA);
    expect($modulos['pericias']->campos)->toHaveCount(60);
    expect($modulos['pericias']->campos->firstWhere('nome', 'Fortitude')->formula_travada)->toBeTrue();
    expect($modulos['pericias']->campos->firstWhere('nome', 'Treinado em Vontade')->tipo)->toBe(Campo::TIPO_BOOLEANO);
});

test('módulos de catálogo têm campos de verdade preenchidos, incluindo o panteão de Arton', function () {
    [$criador, $sistema] = criarCriadorESistemaTormenta();

    $modulos = (new TormentaSistemaSeeder())->seed($sistema, $criador);

    $campoDominio = Campo::where('modulo_id', $modulos['divindades']->id)->where('nome', 'Domínio')->first();
    $allihanna = ModuloConteudo::where('modulo_id', $modulos['divindades']->id)->where('nome', 'Allihanna')->first();
    expect($allihanna->data_json[$campoDominio->id])->toBe('Natureza');
    expect(ModuloConteudo::where('modulo_id', $modulos['divindades']->id)->count())->toBe(13);

    $campoCirculo = Campo::where('modulo_id', $modulos['magias']->id)->where('nome', 'Círculo')->first();
    $campoTradicao = Campo::where('modulo_id', $modulos['magias']->id)->where('nome', 'Tradição')->first();
    expect($campoTradicao->opcoes_json)->toBe(['Arcana', 'Divina', 'Ambas']);
    expect($campoCirculo)->not->toBeNull();

    $campoNd = Campo::where('modulo_id', $modulos['criaturas']->id)->where('nome', 'Nível de Desafio')->first();
    $dragao = ModuloConteudo::where('modulo_id', $modulos['criaturas']->id)->where('nome', 'Dragão Menor')->first();
    expect($dragao->data_json[$campoNd->id])->toBe(10);
});

test('origens (equivalente a antecedentes) trazem Perícias e Poder de Origem estruturados', function () {
    [$criador, $sistema] = criarCriadorESistemaTormenta();

    $modulos = (new TormentaSistemaSeeder())->seed($sistema, $criador);

    expect(ModuloConteudo::where('modulo_id', $modulos['origens']->id)->count())->toBe(20);

    $campoPericias = $modulos['origens']->campos->firstWhere('nome', 'Perícias');
    $campoPoder = $modulos['origens']->campos->firstWhere('nome', 'Poder de Origem');
    $academico = ModuloConteudo::where('modulo_id', $modulos['origens']->id)->where('nome', 'Acadêmico')->first();

    expect($academico->data_json[$campoPericias->id])->toBe('Investigação, Ofício');
    expect($academico->data_json[$campoPoder->id])->toBe('Conhecimento Enciclopédico');
    expect($academico->descricao)->not->toBeEmpty();
});

test('classes existem com Atributo-Chave certo, mas Habilidades/Magias Iniciais ainda vazias (só estrutura)', function () {
    [$criador, $sistema] = criarCriadorESistemaTormenta();

    $modulos = (new TormentaSistemaSeeder())->seed($sistema, $criador);

    $nomes = ModuloConteudo::where('modulo_id', $modulos['classes']->id)->pluck('nome')->all();
    expect($nomes)->toHaveCount(14)->toContain(
        'Arcanista', 'Bárbaro', 'Bardo', 'Bucaneiro', 'Caçador', 'Cavaleiro', 'Clérigo',
        'Druida', 'Guerreiro', 'Inventor', 'Ladino', 'Lutador', 'Nobre', 'Paladino',
    );

    $campoAtributo = $modulos['classes']->campos->firstWhere('nome', 'Atributo-Chave');
    $campoHabilidades = $modulos['classes']->campos->firstWhere('nome', 'Habilidades');
    $campoMagiasIniciais = $modulos['classes']->campos->firstWhere('nome', 'Magias Iniciais');

    $arcanista = ModuloConteudo::where('modulo_id', $modulos['classes']->id)->where('nome', 'Arcanista')->first();
    expect($arcanista->data_json[$campoAtributo->id])->toBe('Inteligência');
    expect($arcanista->data_json[$campoHabilidades->id])->toBe([]);
    expect($arcanista->data_json[$campoMagiasIniciais->id])->toBe([]);
});

test('rodar o seeder duas vezes não duplica nada (idempotente)', function () {
    [$criador, $sistema] = criarCriadorESistemaTormenta();

    (new TormentaSistemaSeeder())->seed($sistema, $criador);
    (new TormentaSistemaSeeder())->seed($sistema, $criador);

    // atributos, combate, pericias, magias, habilidades, divindades, origens, classes, racas, itens, condicoes, criaturas
    expect(Modulo::where('sistema_id', $sistema->id)->count())->toBe(12);
    expect(ModuloConteudo::whereHas('modulo', fn ($q) => $q->where('sistema_id', $sistema->id)->where('nome', 'classes'))->count())->toBe(14);
    expect(ModuloConteudo::whereHas('modulo', fn ($q) => $q->where('sistema_id', $sistema->id)->where('nome', 'divindades'))->count())->toBe(13);
});

test('condicoes usam a descricao nativa do conteudo, sem precisar de campo extra', function () {
    [$criador, $sistema] = criarCriadorESistemaTormenta();

    $modulos = (new TormentaSistemaSeeder())->seed($sistema, $criador);

    $sangrando = ModuloConteudo::where('modulo_id', $modulos['condicoes']->id)->where('nome', 'Sangrando')->first();
    expect($sangrando->descricao)->not->toBeEmpty();
});

test('pericia soma modificador do atributo-chave, bonus por treino e piso(nivel/2), igual a regra de T20', function () {
    [$criador, $sistema] = criarCriadorESistemaTormenta();
    $modulos = (new TormentaSistemaSeeder())->seed($sistema, $criador);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $arcanista = ModuloConteudo::where('modulo_id', $modulos['classes']->id)->where('nome', 'Arcanista')->first();
    $ficha->conteudos()->attach($arcanista->id, ['level' => 6]); // piso(6/2) = 3

    $campoInt = $modulos['atributos']->campos->firstWhere('nome', 'Inteligência');
    FichaCampo::create(['ficha_id' => $ficha->id, 'campo_id' => $campoInt->id, 'valor' => '16']); // modificador = 3
    $campoTreinado = $modulos['pericias']->campos->firstWhere('nome', 'Treinado em Misticismo');
    FichaCampo::create(['ficha_id' => $ficha->id, 'campo_id' => $campoTreinado->id, 'valor' => '1']);
    $campoMisticismo = $modulos['pericias']->campos->firstWhere('nome', 'Misticismo');
    $this->actingAs($jogadorUser);

    // 3 (modificador) + 2 (treinado) + 3 (piso(6/2)) = 8.
    $editor = Livewire::test(FichaEditor::class, ['ficha' => $ficha]);
    expect($editor->viewData('valoresFormulaCalculados')[$campoMisticismo->id])->toBe(8.0);
});

test('Defesa destravada aceita override manual sem perder a sugestao calculada', function () {
    [$criador, $sistema] = criarCriadorESistemaTormenta();
    $modulos = (new TormentaSistemaSeeder())->seed($sistema, $criador);

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Herói']);
    $campoDestreza = $modulos['atributos']->campos->firstWhere('nome', 'Destreza');
    FichaCampo::create(['ficha_id' => $ficha->id, 'campo_id' => $campoDestreza->id, 'valor' => '14']); // modificador = 2
    $campoDefesa = $modulos['combate']->campos->firstWhere('nome', 'Defesa');
    // usando armadura -- digita 16 direto, ignorando a sugestão de 12 (10+2).
    FichaCampo::create(['ficha_id' => $ficha->id, 'campo_id' => $campoDefesa->id, 'valor' => '16']);
    $this->actingAs($jogadorUser);

    $editor = Livewire::test(FichaEditor::class, ['ficha' => $ficha]);
    expect($editor->viewData('valoresFormulaCalculados')[$campoDefesa->id])->toBe(12.0);
    expect($ficha->maximoEfetivo($campoDefesa))->toBe(16.0);
});
