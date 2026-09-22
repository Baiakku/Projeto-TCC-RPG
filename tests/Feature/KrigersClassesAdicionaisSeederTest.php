<?php

use App\Models\Criador;
use App\Models\Ficha;
use App\Models\FichaCampo;
use App\Models\Modulo;
use App\Models\ModuloConteudo;
use App\Models\ModuloConteudoPrerequisito;
use App\Models\Sistema;
use App\Models\User;
use Database\Seeders\KrigersClassesAdicionaisSeeder;
use Database\Seeders\KrigersSistemaSeeder;

function criarCriadorESistemaKrigers(): array
{
    $criadorUser = User::factory()->create();
    $sistema = Sistema::create(['criador_id' => $criadorUser->criador->id, 'nome' => 'Krigers', 'publico' => true]);

    return [$criadorUser->criador, $sistema];
}

function seedKrigersCompleto(Sistema $sistema, Criador $criador): array
{
    $modulos = (new KrigersSistemaSeeder())->seed($sistema, $criador);
    (new KrigersClassesAdicionaisSeeder())->seed(
        $sistema, $criador,
        $modulos['classes'], $modulos['habilidades'], $modulos['magias'], $modulos['antecedentes'],
    );

    return $modulos;
}

test('cadastra as 17 classes adicionais + Caçador e os 15 antecedentes do Livro', function () {
    [$criador, $sistema] = criarCriadorESistemaKrigers();

    $modulos = seedKrigersCompleto($sistema, $criador);

    $nomes = ModuloConteudo::where('modulo_id', $modulos['classes']->id)->pluck('nome')->all();
    expect($nomes)->toHaveCount(18)->toContain(
        'Caçador', 'Furioso', 'Bardo', 'Guerreiro', 'Líder', 'Metamorfo', 'Paladino', 'Pólvora',
        'Psiônico', 'Necromante', 'Druida', 'Alquimista', 'Mago', 'Lutador', 'Ladino', 'Feiticeiro',
        'Clérigo', 'Artífice',
    );

    expect(ModuloConteudo::where('modulo_id', $modulos['antecedentes']->id)->count())->toBe(15);
});

test('roda duas vezes sem duplicar nada (idempotente)', function () {
    [$criador, $sistema] = criarCriadorESistemaKrigers();

    $modulos = seedKrigersCompleto($sistema, $criador);
    $antesClasses = ModuloConteudo::where('modulo_id', $modulos['classes']->id)->count();
    $antesHabilidades = ModuloConteudo::where('modulo_id', $modulos['habilidades']->id)->count();
    $antesMagias = ModuloConteudo::where('modulo_id', $modulos['magias']->id)->count();

    (new KrigersClassesAdicionaisSeeder())->seed(
        $sistema, $criador,
        $modulos['classes'], $modulos['habilidades'], $modulos['magias'], $modulos['antecedentes'],
    );

    expect(ModuloConteudo::where('modulo_id', $modulos['classes']->id)->count())->toBe($antesClasses);
    expect(ModuloConteudo::where('modulo_id', $modulos['habilidades']->id)->count())->toBe($antesHabilidades);
    expect(ModuloConteudo::where('modulo_id', $modulos['magias']->id)->count())->toBe($antesMagias);
});

test('Furioso e Guerreiro referenciam suas próprias listas de habilidades, sem se misturar', function () {
    [$criador, $sistema] = criarCriadorESistemaKrigers();
    $modulos = seedKrigersCompleto($sistema, $criador);

    $campoHabilidades = $modulos['classes']->campos->firstWhere('nome', 'Habilidades');
    $furioso = ModuloConteudo::where('modulo_id', $modulos['classes']->id)->where('nome', 'Furioso')->first();
    $guerreiro = ModuloConteudo::where('modulo_id', $modulos['classes']->id)->where('nome', 'Guerreiro')->first();

    expect($furioso->data_json[$campoHabilidades->id])->toHaveCount(39);
    expect($guerreiro->data_json[$campoHabilidades->id])->toHaveCount(59);

    $nomesFurioso = ModuloConteudo::whereIn('id', $furioso->data_json[$campoHabilidades->id])->pluck('nome')->all();
    expect($nomesFurioso)->toContain('Crescimento Colossal / Reuzen')->not->toContain('Sequência Letal / Mestre de Armas');
});

test('Mago cadastra as magias no módulo magias, não no módulo habilidades', function () {
    [$criador, $sistema] = criarCriadorESistemaKrigers();
    $modulos = seedKrigersCompleto($sistema, $criador);

    $missilMagico = ModuloConteudo::where('modulo_id', $modulos['magias']->id)->where('nome', 'Mísseis Mágicos (evocação)')->first();
    expect($missilMagico)->not->toBeNull();

    $campoNivel = $modulos['magias']->campos->firstWhere('nome', 'Nível');
    $campoOrigem = $modulos['magias']->campos->firstWhere('nome', 'Origem');
    expect($missilMagico->data_json[$campoNivel->id])->toBe(1);
    expect($missilMagico->data_json[$campoOrigem->id])->toBe('Arcana');

    // "Conjurador Iniciante" é habilidade de classe genérica do Mago, não um feitiço.
    expect(ModuloConteudo::where('modulo_id', $modulos['habilidades']->id)->where('nome', 'Conjurador Iniciante')->exists())->toBeTrue();
    expect(ModuloConteudo::where('modulo_id', $modulos['magias']->id)->where('nome', 'Conjurador Iniciante')->exists())->toBeFalse();
});

test('Condição vira Pré-requisito tipo=atributo, não texto solto na descrição', function () {
    [$criador, $sistema] = criarCriadorESistemaKrigers();
    $modulos = seedKrigersCompleto($sistema, $criador);

    $cacador = ModuloConteudo::where('modulo_id', $modulos['classes']->id)->where('nome', 'Caçador')->first();
    $furioso = ModuloConteudo::where('modulo_id', $modulos['classes']->id)->where('nome', 'Guerreiro')->first();

    $condicaoCacador = $cacador->prerequisitos->firstWhere('tipo', ModuloConteudoPrerequisito::TIPO_ATRIBUTO);
    expect($condicaoCacador)->not->toBeNull();
    expect($condicaoCacador->atributo)->toBe('Precisão');
    expect($condicaoCacador->valor_minimo)->toBe(2);

    $condicaoGuerreiro = $furioso->prerequisitos->firstWhere('tipo', ModuloConteudoPrerequisito::TIPO_ATRIBUTO);
    expect($condicaoGuerreiro->atributo)->toBe('Força');
    expect($condicaoGuerreiro->valor_minimo)->toBe(2);

    expect($cacador->descricao)->not->toContain('Condição:');
    expect($furioso->descricao)->not->toContain('Condição:');

    // rodar de novo não duplica o pré-requisito (idempotente).
    (new KrigersClassesAdicionaisSeeder())->seed(
        $sistema, $criador,
        $modulos['classes'], $modulos['habilidades'], $modulos['magias'], $modulos['antecedentes'],
    );
    expect($furioso->fresh()->prerequisitos)->toHaveCount(1);
});

test('a Condição é checada de verdade quando um jogador tenta pegar a classe na ficha', function () {
    [$criador, $sistema] = criarCriadorESistemaKrigers();
    $modulos = seedKrigersCompleto($sistema, $criador);

    $furioso = ModuloConteudo::where('modulo_id', $modulos['classes']->id)->where('nome', 'Furioso')->first();

    $jogadorUser = User::factory()->create();
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $sistema->id, 'nome' => 'Teste']);

    $campoForca = $modulos['atributos']->campos->firstWhere('nome', 'Força');
    FichaCampo::create(['ficha_id' => $ficha->id, 'campo_id' => $campoForca->id, 'valor' => '1']);
    expect($furioso->prerequisitosNaoAtendidosPor($ficha))->toHaveCount(1);

    FichaCampo::where('ficha_id', $ficha->id)->where('campo_id', $campoForca->id)->update(['valor' => '2']);
    expect($furioso->prerequisitosNaoAtendidosPor($ficha->fresh()))->toHaveCount(0);
});

test('Perícias treinadas fica em campo de texto estruturado, e Maestrias de Ataques vira tabela própria', function () {
    [$criador, $sistema] = criarCriadorESistemaKrigers();
    $modulos = seedKrigersCompleto($sistema, $criador);

    $campoPericias = $modulos['classes']->campos->firstWhere('nome', 'Perícias');
    expect($campoPericias->tipo)->toBe(\App\Models\Campo::TIPO_TEXTO);

    $campoMaestriasDeAtaques = $modulos['classes']->campos->firstWhere('nome', 'Maestrias de Ataques');
    expect($campoMaestriasDeAtaques)->not->toBeNull();
    expect($campoMaestriasDeAtaques->modo)->toBe(\App\Models\Campo::MODO_TABELA);

    // "Maestria" (progressão própria já calibrada do Caçador) continua existindo
    // à parte -- são campos DIFERENTES, não a mesma coisa renomeada.
    expect($modulos['classes']->campos->firstWhere('nome', 'Maestria'))->not->toBeNull();

    $furioso = ModuloConteudo::where('modulo_id', $modulos['classes']->id)->where('nome', 'Furioso')->first();
    expect($furioso->data_json[$campoPericias->id])->toBeString()
        ->toContain('Acrobacia')->toContain('Sobrevivência');
    expect($furioso->data_json[$campoMaestriasDeAtaques->id])
        ->toBe([1 => 4, 2 => 0, 3 => 2, 4 => 0, 5 => 3, 6 => 0, 7 => 2, 8 => 3]);
});
