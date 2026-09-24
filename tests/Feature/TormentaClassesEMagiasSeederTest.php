<?php

use App\Models\Criador;
use App\Models\ModuloConteudo;
use App\Models\Sistema;
use App\Models\User;
use Database\Seeders\TormentaClassesEMagiasSeeder;
use Database\Seeders\TormentaSistemaSeeder;

function criarCriadorESistemaTormentaCompleto(): array
{
    $criadorUser = User::factory()->create();
    $sistema = Sistema::create(['criador_id' => $criadorUser->criador->id, 'nome' => 'Tormenta20', 'publico' => true]);

    return [$criadorUser->criador, $sistema];
}

function seedTormentaCompleto(Sistema $sistema, Criador $criador): array
{
    $modulos = (new TormentaSistemaSeeder())->seed($sistema, $criador);
    (new TormentaClassesEMagiasSeeder())->seed($sistema, $criador, $modulos['classes'], $modulos['habilidades'], $modulos['magias']);

    return $modulos;
}

test('completa as 14 classes do livro básico', function () {
    [$criador, $sistema] = criarCriadorESistemaTormentaCompleto();

    $modulos = seedTormentaCompleto($sistema, $criador);

    $nomes = ModuloConteudo::where('modulo_id', $modulos['classes']->id)->pluck('nome')->all();
    expect($nomes)->toHaveCount(14)->toContain(
        'Arcanista', 'Bárbaro', 'Bardo', 'Bucaneiro', 'Caçador', 'Cavaleiro', 'Clérigo',
        'Druida', 'Guerreiro', 'Inventor', 'Ladino', 'Lutador', 'Nobre', 'Paladino',
    );
});

test('classes mantêm Pontos de Vida/Mana por Nível e Atributo-Chave, e ganham Habilidades sem perder nada', function () {
    [$criador, $sistema] = criarCriadorESistemaTormentaCompleto();
    $modulos = seedTormentaCompleto($sistema, $criador);

    $campoPv = $modulos['classes']->campos->firstWhere('nome', 'Pontos de Vida por Nível');
    $campoAtributo = $modulos['classes']->campos->firstWhere('nome', 'Atributo-Chave');
    $campoHabilidades = $modulos['classes']->campos->firstWhere('nome', 'Habilidades');

    $arcanista = ModuloConteudo::where('modulo_id', $modulos['classes']->id)->where('nome', 'Arcanista')->first();

    // campos que TormentaSistemaSeeder já tinha preenchido continuam intactos.
    expect($arcanista->data_json[$campoPv->id])->toBe('1d6');
    expect($arcanista->data_json[$campoAtributo->id])->toBe('Inteligência');

    // campo novo, acrescentado por este seeder sem apagar os de cima.
    expect($arcanista->data_json[$campoHabilidades->id])->not->toBeEmpty();

    $nomesHabilidades = ModuloConteudo::whereIn('id', $arcanista->data_json[$campoHabilidades->id])->pluck('nome')->all();
    expect($nomesHabilidades)->toContain('Magia (Arcanista)', 'Escola de Magia');
});

test('poderes de classe cobrem do nível 1 ao 20, incluindo o Aprimoramento de Atributo transversal', function () {
    [$criador, $sistema] = criarCriadorESistemaTormentaCompleto();
    $modulos = seedTormentaCompleto($sistema, $criador);

    $campoHabilidades = $modulos['classes']->campos->firstWhere('nome', 'Habilidades');
    $campoNivel = $modulos['habilidades']->campos->firstWhere('nome', 'Nível');

    $guerreiro = ModuloConteudo::where('modulo_id', $modulos['classes']->id)->where('nome', 'Guerreiro')->first();
    $habilidadesGuerreiro = ModuloConteudo::whereIn('id', $guerreiro->data_json[$campoHabilidades->id])->get();

    $niveis = $habilidadesGuerreiro->pluck('data_json')->map(fn ($d) => $d[$campoNivel->id])->unique()->sort()->values();
    expect((int) $niveis->first())->toBe(1);
    expect((int) $niveis->last())->toBe(20);

    $nomes = $habilidadesGuerreiro->pluck('nome')->all();
    expect($nomes)->toContain('Aprimoramento de Atributo (Guerreiro 19)');
});

test('cada classe referencia só as próprias habilidades, sem se misturar com as outras', function () {
    [$criador, $sistema] = criarCriadorESistemaTormentaCompleto();
    $modulos = seedTormentaCompleto($sistema, $criador);

    $campoHabilidades = $modulos['classes']->campos->firstWhere('nome', 'Habilidades');
    $barbaro = ModuloConteudo::where('modulo_id', $modulos['classes']->id)->where('nome', 'Bárbaro')->first();
    $lutador = ModuloConteudo::where('modulo_id', $modulos['classes']->id)->where('nome', 'Lutador')->first();

    $nomesBarbaro = ModuloConteudo::whereIn('id', $barbaro->data_json[$campoHabilidades->id])->pluck('nome')->all();
    expect($nomesBarbaro)->toContain('Fúria (Bárbaro)')->not->toContain('Artes Marciais (T20)');

    $nomesLutador = ModuloConteudo::whereIn('id', $lutador->data_json[$campoHabilidades->id])->pluck('nome')->all();
    expect($nomesLutador)->toContain('Artes Marciais (T20)')->not->toContain('Fúria (Bárbaro)');
});

test('só as classes conjuradoras ganham Magias Iniciais, com o atributo-chave certo', function () {
    [$criador, $sistema] = criarCriadorESistemaTormentaCompleto();
    $modulos = seedTormentaCompleto($sistema, $criador);

    $campoAtributo = $modulos['classes']->campos->firstWhere('nome', 'Atributo-Chave');
    $campoMagiasIniciais = $modulos['classes']->campos->firstWhere('nome', 'Magias Iniciais');
    $porNome = fn (string $nome) => ModuloConteudo::where('modulo_id', $modulos['classes']->id)->where('nome', $nome)->first();

    foreach (['Arcanista', 'Bardo', 'Clérigo', 'Druida', 'Paladino'] as $nome) {
        expect($porNome($nome)->data_json[$campoMagiasIniciais->id])->not->toBeEmpty();
    }

    expect($porNome('Arcanista')->data_json[$campoAtributo->id])->toBe('Inteligência');
    expect($porNome('Clérigo')->data_json[$campoAtributo->id])->toBe('Sabedoria');

    // Guerreiro não conjura -- fica vazio, mas o campo existe.
    expect($porNome('Guerreiro')->data_json[$campoMagiasIniciais->id])->toBe([]);
});

test('a lista de magias fica bem mais ampla, cobrindo do 1º ao 5º círculo', function () {
    [$criador, $sistema] = criarCriadorESistemaTormentaCompleto();
    $modulos = seedTormentaCompleto($sistema, $criador);

    $totalMagias = ModuloConteudo::where('modulo_id', $modulos['magias']->id)->count();
    expect($totalMagias)->toBeGreaterThan(30);

    $campoCirculo = $modulos['magias']->campos->firstWhere('nome', 'Círculo');
    $circulosPresentes = ModuloConteudo::where('modulo_id', $modulos['magias']->id)->get()
        ->pluck('data_json')->map(fn ($d) => $d[$campoCirculo->id])->unique()->sort()->values();

    foreach (range(1, 5) as $circulo) {
        expect($circulosPresentes)->toContain($circulo);
    }
});

test('rodar o seeder duas vezes não duplica nada nem some com o que já tinha (idempotente)', function () {
    [$criador, $sistema] = criarCriadorESistemaTormentaCompleto();
    $modulos = seedTormentaCompleto($sistema, $criador);

    $antesClasses = ModuloConteudo::where('modulo_id', $modulos['classes']->id)->count();
    $antesHabilidades = ModuloConteudo::where('modulo_id', $modulos['habilidades']->id)->count();
    $antesMagias = ModuloConteudo::where('modulo_id', $modulos['magias']->id)->count();

    $campoHabilidades = $modulos['classes']->campos->firstWhere('nome', 'Habilidades');
    $campoPv = $modulos['classes']->campos->firstWhere('nome', 'Pontos de Vida por Nível');
    $arcanistaAntes = ModuloConteudo::where('modulo_id', $modulos['classes']->id)->where('nome', 'Arcanista')->first();

    (new TormentaClassesEMagiasSeeder())->seed($sistema, $criador, $modulos['classes'], $modulos['habilidades'], $modulos['magias']);

    expect(ModuloConteudo::where('modulo_id', $modulos['classes']->id)->count())->toBe($antesClasses);
    expect(ModuloConteudo::where('modulo_id', $modulos['habilidades']->id)->count())->toBe($antesHabilidades);
    expect(ModuloConteudo::where('modulo_id', $modulos['magias']->id)->count())->toBe($antesMagias);

    $arcanistaDepois = ModuloConteudo::where('modulo_id', $modulos['classes']->id)->where('nome', 'Arcanista')->first();
    expect($arcanistaDepois->data_json[$campoPv->id])->toBe($arcanistaAntes->data_json[$campoPv->id]);
    expect($arcanistaDepois->data_json[$campoHabilidades->id])->toBe($arcanistaAntes->data_json[$campoHabilidades->id]);
});
