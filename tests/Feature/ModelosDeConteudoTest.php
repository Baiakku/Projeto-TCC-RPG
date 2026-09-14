<?php

use App\Models\Campo;
use App\Models\Modulo;
use App\Models\ModuloConteudo;
use App\Models\Sistema;
use App\Models\User;
use App\Support\ModelosDeConteudo;

function criarCriadorESistemaParaModelos(): array
{
    $criadorUser = User::factory()->create();
    $sistema = Sistema::create(['criador_id' => $criadorUser->criador->id, 'nome' => 'Sistema Teste', 'publico' => true]);

    return [$criadorUser->criador, $sistema];
}

test('categorias tem as 9 chaves esperadas', function () {
    expect(array_keys(ModelosDeConteudo::categorias()))
        ->toBe(['racas', 'magias', 'classes', 'antecedentes', 'itens', 'condicoes', 'criaturas', 'pericias', 'habilidades']);
});

test('toda chave usada em valores de exemplo existe nos campos da mesma categoria', function () {
    $problemas = [];

    foreach (ModelosDeConteudo::categorias() as $chave => $categoria) {
        foreach ($categoria['exemplos'] as $nomeExemplo => $exemplo) {
            foreach (array_keys($exemplo['valores'] ?? []) as $nomeCampo) {
                if (! array_key_exists($nomeCampo, $categoria['campos'])) {
                    $problemas[] = "{$chave}.{$nomeExemplo} usa campo \"{$nomeCampo}\" que não existe em 'campos'";
                }
            }
        }
    }

    expect($problemas)->toBe([]);
});

test('importar cria so o modulo e os campos das categorias marcadas, nenhum conteudo', function () {
    [, $sistema] = criarCriadorESistemaParaModelos();

    ModelosDeConteudo::importar($sistema, ['racas', 'condicoes']);

    expect(Modulo::where('sistema_id', $sistema->id)->pluck('nome')->sort()->values()->all())->toBe(['condicoes', 'racas']);

    $racas = Modulo::where('sistema_id', $sistema->id)->where('nome', 'racas')->first();
    expect($racas->papel_catalogo)->toBe(Modulo::PAPEL_CATALOGO_RACA);
    expect(Campo::where('modulo_id', $racas->id)->pluck('nome')->sort()->values()->all())->toBe(['Bônus de Atributo', 'Deslocamento (m)', 'Tamanho']);

    // NENHUM item de exemplo (Humano, Elfo, ...) deve ser criado -- só a estrutura.
    expect(ModuloConteudo::where('modulo_id', $racas->id)->count())->toBe(0);

    $condicoes = Modulo::where('sistema_id', $sistema->id)->where('nome', 'condicoes')->first();
    expect(Campo::where('modulo_id', $condicoes->id)->count())->toBe(0);
    expect(ModuloConteudo::where('modulo_id', $condicoes->id)->count())->toBe(0);
});

test('campo lista vem com as opcoes certas', function () {
    [, $sistema] = criarCriadorESistemaParaModelos();

    ModelosDeConteudo::importar($sistema, ['racas']);

    $racas = Modulo::where('sistema_id', $sistema->id)->where('nome', 'racas')->first();
    $tamanho = Campo::where('modulo_id', $racas->id)->where('nome', 'Tamanho')->first();

    expect($tamanho->tipo)->toBe(Campo::TIPO_LISTA);
    expect($tamanho->opcoes_json)->toBe(['Pequeno', 'Médio', 'Grande']);
});

test('classe selecionada sem magias marcado ainda escaffolda o modulo magias completo (dependencia da referencia)', function () {
    [, $sistema] = criarCriadorESistemaParaModelos();

    ModelosDeConteudo::importar($sistema, ['classes']);

    $classes = Modulo::where('sistema_id', $sistema->id)->where('nome', 'classes')->first();
    $magias = Modulo::where('sistema_id', $sistema->id)->where('nome', 'magias')->first();

    // "magias" precisa existir (com os campos de verdade, não um shell vazio)
    // pra "Magias Iniciais" ter um referencia_modulo_id válido -- mesmo que
    // o Criador não tenha marcado "magias" explicitamente. Nenhum ModuloConteudo
    // é criado em nenhum dos dois módulos, marcados ou não.
    expect($magias)->not->toBeNull();
    expect(Campo::where('modulo_id', $magias->id)->pluck('nome')->sort()->values()->all())
        ->toBe(['Alcance', 'Componentes', 'Duração', 'Escola', 'Nível', 'Tempo de Conjuração']);
    expect(ModuloConteudo::where('modulo_id', $magias->id)->count())->toBe(0);

    $campoMagiasIniciais = Campo::where('modulo_id', $classes->id)->where('nome', 'Magias Iniciais')->first();
    expect($campoMagiasIniciais->tipo)->toBe(Campo::TIPO_REFERENCIA);
    expect($campoMagiasIniciais->referencia_modulo_id)->toBe($magias->id);
    expect($campoMagiasIniciais->multiplo)->toBeTrue();
});

test('categoria desconhecida em selecionados e ignorada sem quebrar', function () {
    [, $sistema] = criarCriadorESistemaParaModelos();

    ModelosDeConteudo::importar($sistema, ['categoria_que_nao_existe', 'racas']);

    expect(Modulo::where('sistema_id', $sistema->id)->count())->toBe(1);
    expect(Modulo::where('sistema_id', $sistema->id)->first()->nome)->toBe('racas');
});

test('importar duas vezes com selecao sobreposta nao duplica', function () {
    [, $sistema] = criarCriadorESistemaParaModelos();

    ModelosDeConteudo::importar($sistema, ['racas']);
    ModelosDeConteudo::importar($sistema, ['racas', 'magias']);

    expect(Modulo::where('sistema_id', $sistema->id)->count())->toBe(2);
    $racas = Modulo::where('sistema_id', $sistema->id)->where('nome', 'racas')->first();
    expect(Campo::where('modulo_id', $racas->id)->count())->toBe(3);
});

test('categoria pericias cria o campo atributo-chave', function () {
    [, $sistema] = criarCriadorESistemaParaModelos();

    ModelosDeConteudo::importar($sistema, ['pericias']);

    $pericias = Modulo::where('sistema_id', $sistema->id)->where('nome', 'pericias')->first();
    $campo = Campo::where('modulo_id', $pericias->id)->where('nome', 'Atributo-Chave')->first();

    expect($campo)->not->toBeNull();
    expect($campo->tipo)->toBe(Campo::TIPO_LISTA);
    expect(ModuloConteudo::where('modulo_id', $pericias->id)->count())->toBe(0);
});

test('categoria habilidades cria o campo tipo', function () {
    [, $sistema] = criarCriadorESistemaParaModelos();

    ModelosDeConteudo::importar($sistema, ['habilidades']);

    $habilidades = Modulo::where('sistema_id', $sistema->id)->where('nome', 'habilidades')->first();
    $campo = Campo::where('modulo_id', $habilidades->id)->where('nome', 'Tipo')->first();

    expect($campo)->not->toBeNull();
    expect($campo->opcoes_json)->toBe(['Talento', 'Característica de Classe', 'Traço Racial']);
    expect(ModuloConteudo::where('modulo_id', $habilidades->id)->count())->toBe(0);
});
