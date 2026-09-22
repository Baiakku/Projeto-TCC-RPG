<?php

use App\Models\Criador;
use App\Models\Modulo;
use App\Models\ModuloConteudo;
use App\Models\Sistema;
use App\Models\User;
use Database\Seeders\DndClassesEMagiasSeeder;
use Database\Seeders\DndSistemaSeeder;

function criarCriadorESistemaDndCompleto(): array
{
    $criadorUser = User::factory()->create();
    $sistema = Sistema::create(['criador_id' => $criadorUser->criador->id, 'nome' => 'D&D 5e', 'publico' => true]);

    return [$criadorUser->criador, $sistema];
}

function seedDndCompleto(Sistema $sistema, Criador $criador): array
{
    $modulos = (new DndSistemaSeeder())->seed($sistema, $criador);
    (new DndClassesEMagiasSeeder())->seed($sistema, $criador, $modulos['classes'], $modulos['habilidades'], $modulos['magias']);

    return $modulos;
}

test('completa as 12 classes clássicas do PHB', function () {
    [$criador, $sistema] = criarCriadorESistemaDndCompleto();

    $modulos = seedDndCompleto($sistema, $criador);

    $nomes = ModuloConteudo::where('modulo_id', $modulos['classes']->id)->pluck('nome')->all();
    expect($nomes)->toHaveCount(12)->toContain(
        'Guerreiro', 'Mago', 'Ladino', 'Clérigo', 'Bárbaro', 'Bardo', 'Druida',
        'Feiticeiro', 'Monge', 'Paladino', 'Patrulheiro', 'Bruxo',
    );
});

test('classes que já existiam mantêm Dado de Vida/Magias Iniciais e ganham Habilidades, sem perder nada', function () {
    [$criador, $sistema] = criarCriadorESistemaDndCompleto();
    $modulos = seedDndCompleto($sistema, $criador);

    $campoDadoVida = $modulos['classes']->campos->firstWhere('nome', 'Dado de Vida');
    $campoMagiasIniciais = $modulos['classes']->campos->firstWhere('nome', 'Magias Iniciais');
    $campoHabilidades = $modulos['classes']->campos->firstWhere('nome', 'Habilidades');

    $mago = ModuloConteudo::where('modulo_id', $modulos['classes']->id)->where('nome', 'Mago')->first();

    // campos que DndSistemaSeeder já tinha preenchido continuam intactos.
    expect($mago->data_json[$campoDadoVida->id])->toBe('1d6');
    expect($mago->data_json[$campoMagiasIniciais->id])->not->toBeEmpty();

    // campo novo, acrescentado por este seeder sem apagar os de cima.
    expect($mago->data_json[$campoHabilidades->id])->not->toBeEmpty();

    $nomesHabilidades = ModuloConteudo::whereIn('id', $mago->data_json[$campoHabilidades->id])->pluck('nome')->all();
    expect($nomesHabilidades)->toContain('Conjuração (Mago)', 'Domínio de Magia');
});

test('traços de classe cobrem do nível 1 ao 20, incluindo traços de subclasse', function () {
    [$criador, $sistema] = criarCriadorESistemaDndCompleto();
    $modulos = seedDndCompleto($sistema, $criador);

    $campoHabilidades = $modulos['classes']->campos->firstWhere('nome', 'Habilidades');
    $campoNivel = $modulos['habilidades']->campos->firstWhere('nome', 'Nível');
    $campoSubclasse = $modulos['habilidades']->campos->firstWhere('nome', 'Subclasse');

    $guerreiro = ModuloConteudo::where('modulo_id', $modulos['classes']->id)->where('nome', 'Guerreiro')->first();
    $habilidadesGuerreiro = ModuloConteudo::whereIn('id', $guerreiro->data_json[$campoHabilidades->id])->get();

    $niveis = $habilidadesGuerreiro->pluck('data_json')->map(fn ($d) => $d[$campoNivel->id])->unique()->sort()->values();
    expect((int) $niveis->last())->toBe(20);
    expect((int) $niveis->first())->toBe(1);

    $comSubclasse = $habilidadesGuerreiro->filter(fn ($h) => filled($h->data_json[$campoSubclasse->id] ?? null));
    expect($comSubclasse)->not->toBeEmpty();
    expect($comSubclasse->pluck('data_json')->map(fn ($d) => $d[$campoSubclasse->id])->unique()->first())->toBe('Campeão');
});

test('cada classe nova referencia só as próprias habilidades, sem se misturar com as outras', function () {
    [$criador, $sistema] = criarCriadorESistemaDndCompleto();
    $modulos = seedDndCompleto($sistema, $criador);

    $campoHabilidades = $modulos['classes']->campos->firstWhere('nome', 'Habilidades');
    $monge = ModuloConteudo::where('modulo_id', $modulos['classes']->id)->where('nome', 'Monge')->first();
    $barbaro = ModuloConteudo::where('modulo_id', $modulos['classes']->id)->where('nome', 'Bárbaro')->first();

    $nomesMonge = ModuloConteudo::whereIn('id', $monge->data_json[$campoHabilidades->id])->pluck('nome')->all();
    expect($nomesMonge)->toContain('Ki')->not->toContain('Fúria');

    $nomesBarbaro = ModuloConteudo::whereIn('id', $barbaro->data_json[$campoHabilidades->id])->pluck('nome')->all();
    expect($nomesBarbaro)->toContain('Fúria')->not->toContain('Ki');
});

test('Monge não conjura magia, e as 4 classes conjuradoras novas usam o atributo certo', function () {
    [$criador, $sistema] = criarCriadorESistemaDndCompleto();
    $modulos = seedDndCompleto($sistema, $criador);

    $campoAtributo = $modulos['classes']->campos->firstWhere('nome', 'Atributo de Conjuração');
    $campoMagiasIniciais = $modulos['classes']->campos->firstWhere('nome', 'Magias Iniciais');

    $porNome = fn (string $nome) => ModuloConteudo::where('modulo_id', $modulos['classes']->id)->where('nome', $nome)->first();

    expect($porNome('Monge')->data_json[$campoAtributo->id])->toBe('Nenhum');
    expect($porNome('Monge')->data_json[$campoMagiasIniciais->id])->toBe([]);

    expect($porNome('Feiticeiro')->data_json[$campoAtributo->id])->toBe('Carisma');
    expect($porNome('Paladino')->data_json[$campoAtributo->id])->toBe('Carisma');
    expect($porNome('Patrulheiro')->data_json[$campoAtributo->id])->toBe('Sabedoria');
    expect($porNome('Bruxo')->data_json[$campoAtributo->id])->toBe('Carisma');

    foreach (['Feiticeiro', 'Paladino', 'Patrulheiro', 'Bruxo'] as $nome) {
        expect($porNome($nome)->data_json[$campoMagiasIniciais->id])->not->toBeEmpty();
    }
});

test('a lista de magias fica bem mais ampla, cobrindo do truque ao 9º círculo, sem duplicar as 7 originais', function () {
    [$criador, $sistema] = criarCriadorESistemaDndCompleto();
    $modulos = seedDndCompleto($sistema, $criador);

    $totalMagias = ModuloConteudo::where('modulo_id', $modulos['magias']->id)->count();
    expect($totalMagias)->toBeGreaterThan(60);

    $campoNivel = $modulos['magias']->campos->firstWhere('nome', 'Nível');
    $niveisPresentes = ModuloConteudo::where('modulo_id', $modulos['magias']->id)->get()
        ->pluck('data_json')->map(fn ($d) => $d[$campoNivel->id])->unique()->sort()->values();

    foreach (range(0, 9) as $nivel) {
        expect($niveisPresentes)->toContain($nivel);
    }

    // as 7 originais continuam existindo uma única vez cada.
    expect(ModuloConteudo::where('modulo_id', $modulos['magias']->id)->where('nome', 'Bola de Fogo')->count())->toBe(1);
    expect(ModuloConteudo::where('modulo_id', $modulos['magias']->id)->where('nome', 'Relâmpago')->count())->toBe(1);
});

test('rodar o seeder duas vezes não duplica nada nem some com o que já tinha (idempotente)', function () {
    [$criador, $sistema] = criarCriadorESistemaDndCompleto();
    $modulos = seedDndCompleto($sistema, $criador);

    $antesClasses = ModuloConteudo::where('modulo_id', $modulos['classes']->id)->count();
    $antesHabilidades = ModuloConteudo::where('modulo_id', $modulos['habilidades']->id)->count();
    $antesMagias = ModuloConteudo::where('modulo_id', $modulos['magias']->id)->count();

    $campoHabilidades = $modulos['classes']->campos->firstWhere('nome', 'Habilidades');
    $campoDadoVida = $modulos['classes']->campos->firstWhere('nome', 'Dado de Vida');
    $magoAntes = ModuloConteudo::where('modulo_id', $modulos['classes']->id)->where('nome', 'Mago')->first();

    (new DndClassesEMagiasSeeder())->seed($sistema, $criador, $modulos['classes'], $modulos['habilidades'], $modulos['magias']);

    expect(ModuloConteudo::where('modulo_id', $modulos['classes']->id)->count())->toBe($antesClasses);
    expect(ModuloConteudo::where('modulo_id', $modulos['habilidades']->id)->count())->toBe($antesHabilidades);
    expect(ModuloConteudo::where('modulo_id', $modulos['magias']->id)->count())->toBe($antesMagias);

    $magoDepois = ModuloConteudo::where('modulo_id', $modulos['classes']->id)->where('nome', 'Mago')->first();
    expect($magoDepois->data_json[$campoDadoVida->id])->toBe($magoAntes->data_json[$campoDadoVida->id]);
    expect($magoDepois->data_json[$campoHabilidades->id])->toBe($magoAntes->data_json[$campoHabilidades->id]);
});
