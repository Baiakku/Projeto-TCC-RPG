<?php

use App\Models\Campo;
use App\Models\Modulo;
use App\Models\ModuloConteudo;
use App\Models\Sistema;
use App\Models\User;
use App\Support\ClonadorDeSistema;

function criarSistemaParaClone(string $nome = 'Sistema Base'): Sistema
{
    $user = User::factory()->create();

    return Sistema::create(['criador_id' => $user->criador->id, 'nome' => $nome, 'publico' => true]);
}

test('clona modulo e campo simples, preservando os valores', function () {
    $base = criarSistemaParaClone();
    $modulo = Modulo::create([
        'sistema_id' => $base->id, 'nome' => 'Atributos', 'papel' => Modulo::PAPEL_FICHA, 'ativo' => true,
    ]);
    Campo::create([
        'modulo_id' => $modulo->id, 'nome' => 'Força', 'tipo' => Campo::TIPO_NUMERO,
        'ordem' => 1, 'necessario' => true, 'rastreia_atual' => true,
    ]);

    $novo = criarSistemaParaClone('Sistema Novo');
    $resultado = ClonadorDeSistema::clonarEstrutura($base, $novo);

    expect($resultado)->toBe(['modulos' => 1, 'campos' => 1]);

    $moduloNovo = $novo->modulos()->first();
    expect($moduloNovo)->not->toBeNull();
    expect($moduloNovo->id)->not->toBe($modulo->id);
    expect($moduloNovo->nome)->toBe('Atributos');
    expect($moduloNovo->papel)->toBe(Modulo::PAPEL_FICHA);
    expect($moduloNovo->ativo)->toBeTrue();

    $campoNovo = $moduloNovo->campos()->first();
    expect($campoNovo)->not->toBeNull();
    expect($campoNovo->id)->not->toBe(1);
    expect($campoNovo->nome)->toBe('Força');
    expect($campoNovo->tipo)->toBe(Campo::TIPO_NUMERO);
    expect($campoNovo->necessario)->toBeTrue();
    expect($campoNovo->rastreia_atual)->toBeTrue();

    // o sistema BASE nunca é alterado por clonar pra outro.
    expect($base->modulos()->count())->toBe(1);
    expect($modulo->fresh()->campos()->count())->toBe(1);
});

test('clona referencia_modulo_id apontando pro modulo CLONADO, nao pro original', function () {
    $base = criarSistemaParaClone();
    $magias = Modulo::create(['sistema_id' => $base->id, 'nome' => 'magias']);
    $classes = Modulo::create(['sistema_id' => $base->id, 'nome' => 'classes']);
    Campo::create([
        'modulo_id' => $classes->id, 'nome' => 'Magias Iniciais', 'tipo' => Campo::TIPO_REFERENCIA,
        'referencia_modulo_id' => $magias->id, 'multiplo' => true, 'ordem' => 1,
    ]);

    $novo = criarSistemaParaClone('Sistema Novo');
    ClonadorDeSistema::clonarEstrutura($base, $novo);

    $magiasNovo = $novo->modulos()->where('nome', 'magias')->first();
    $classesNovo = $novo->modulos()->where('nome', 'classes')->first();
    $campoNovo = $classesNovo->campos()->where('nome', 'Magias Iniciais')->first();

    expect($campoNovo->referencia_modulo_id)->toBe($magiasNovo->id);
    expect($campoNovo->referencia_modulo_id)->not->toBe($magias->id);
});

test('clona orcamento_campo_custo_id e dado_combinado_id apontando pro campo CLONADO', function () {
    $base = criarSistemaParaClone();
    $modulo = Modulo::create(['sistema_id' => $base->id, 'nome' => 'Ficha', 'papel' => Modulo::PAPEL_FICHA]);

    $pontosDisponiveis = Campo::create(['modulo_id' => $modulo->id, 'nome' => 'Pontos Disponíveis', 'tipo' => Campo::TIPO_NUMERO, 'ordem' => 1]);
    $pontosGastos = Campo::create([
        'modulo_id' => $modulo->id, 'nome' => 'Perícias Compradas', 'tipo' => Campo::TIPO_REFERENCIA,
        'modo' => Campo::MODO_ORCAMENTO, 'orcamento_maximo' => 10, 'orcamento_campo_custo_id' => $pontosDisponiveis->id, 'ordem' => 2,
    ]);

    $modificador = Campo::create(['modulo_id' => $modulo->id, 'nome' => 'Modificador de Força', 'tipo' => Campo::TIPO_NUMERO, 'ordem' => 3]);
    $dano = Campo::create([
        'modulo_id' => $modulo->id, 'nome' => 'Dano da Espada', 'tipo' => Campo::TIPO_DADO,
        'dado_combinado_id' => $modificador->id, 'ordem' => 4,
    ]);

    $novo = criarSistemaParaClone('Sistema Novo');
    ClonadorDeSistema::clonarEstrutura($base, $novo);

    $moduloNovo = $novo->modulos()->first();
    $pontosDisponiveisNovo = $moduloNovo->campos()->where('nome', 'Pontos Disponíveis')->first();
    $pontosGastosNovo = $moduloNovo->campos()->where('nome', 'Perícias Compradas')->first();
    $modificadorNovo = $moduloNovo->campos()->where('nome', 'Modificador de Força')->first();
    $danoNovo = $moduloNovo->campos()->where('nome', 'Dano da Espada')->first();

    expect($pontosGastosNovo->orcamento_campo_custo_id)->toBe($pontosDisponiveisNovo->id);
    expect($pontosGastosNovo->orcamento_campo_custo_id)->not->toBe($pontosDisponiveis->id);

    expect($danoNovo->dado_combinado_id)->toBe($modificadorNovo->id);
    expect($danoNovo->dado_combinado_id)->not->toBe($modificador->id);
});

test('nao copia nenhum ModuloConteudo -- so a estrutura', function () {
    $base = criarSistemaParaClone();
    $modulo = Modulo::create(['sistema_id' => $base->id, 'nome' => 'racas']);
    Campo::create(['modulo_id' => $modulo->id, 'nome' => 'Tamanho', 'tipo' => Campo::TIPO_TEXTO, 'ordem' => 1]);
    ModuloConteudo::create([
        'modulo_id' => $modulo->id, 'criador_id' => $base->criador_id,
        'nome' => 'Elfo', 'data_json' => ['Tamanho' => 'Médio'],
    ]);

    $novo = criarSistemaParaClone('Sistema Novo');
    ClonadorDeSistema::clonarEstrutura($base, $novo);

    expect($novo->conteudos()->count())->toBe(0);
    // o conteudo do sistema base continua intacto.
    expect($base->conteudos()->count())->toBe(1);
});

test('clonar de um sistema sem nenhum modulo nao cria nada e nao quebra', function () {
    $base = criarSistemaParaClone();
    $novo = criarSistemaParaClone('Sistema Novo');

    $resultado = ClonadorDeSistema::clonarEstrutura($base, $novo);

    expect($resultado)->toBe(['modulos' => 0, 'campos' => 0]);
    expect($novo->modulos()->count())->toBe(0);
});

// ── SistemaController::store() -- fluxo de ponta a ponta via "Baseado em" ───

test('criar sistema com "Baseado em" clona a estrutura do sistema base de verdade', function () {
    $base = criarSistemaParaClone('Sistema D20 Genérico');
    $modulo = Modulo::create(['sistema_id' => $base->id, 'nome' => 'Atributos', 'papel' => Modulo::PAPEL_FICHA]);
    Campo::create(['modulo_id' => $modulo->id, 'nome' => 'Força', 'tipo' => Campo::TIPO_NUMERO, 'ordem' => 1]);
    Campo::create(['modulo_id' => $modulo->id, 'nome' => 'Destreza', 'tipo' => Campo::TIPO_NUMERO, 'ordem' => 2]);

    $criadorUser = User::factory()->create();
    $this->actingAs($criadorUser);

    $response = $this->post(route('criador.sistemas.store'), [
        'nome' => 'Meu Sistema Derivado',
        'sistema_base_id' => $base->id,
        'publico' => false,
    ]);

    $novo = Sistema::where('nome', 'Meu Sistema Derivado')->first();
    expect($novo)->not->toBeNull();
    expect($novo->sistema_base_id)->toBe($base->id);
    expect($novo->modulos()->count())->toBe(1);
    expect($novo->modulos()->first()->campos()->count())->toBe(2);
    expect($novo->modulos()->first()->campos()->pluck('nome')->all())->toBe(['Força', 'Destreza']);

    $response->assertRedirect(route('criador.sistemas.edit', $novo));
    $response->assertSessionHas('success');
    expect(session('success'))->toContain('1 módulo(s) e 2 campo(s) copiados de "Sistema D20 Genérico"');

    // o sistema base continua com o módulo original, intocado.
    expect($base->modulos()->count())->toBe(1);
});

test('criar sistema sem "Baseado em" nao clona nada', function () {
    $base = criarSistemaParaClone();
    Modulo::create(['sistema_id' => $base->id, 'nome' => 'Atributos']);

    $criadorUser = User::factory()->create();
    $this->actingAs($criadorUser);

    $this->post(route('criador.sistemas.store'), [
        'nome' => 'Sistema do Zero',
        'publico' => false,
    ]);

    $novo = Sistema::where('nome', 'Sistema do Zero')->first();
    expect($novo)->not->toBeNull();
    expect($novo->sistema_base_id)->toBeNull();
    expect($novo->modulos()->count())->toBe(0);
});

test('criar sistema baseado num sistema sem modulos nenhuns nao mostra contagem na mensagem', function () {
    $base = criarSistemaParaClone('Sistema Vazio');

    $criadorUser = User::factory()->create();
    $this->actingAs($criadorUser);

    $this->post(route('criador.sistemas.store'), [
        'nome' => 'Sistema Filho',
        'sistema_base_id' => $base->id,
        'publico' => false,
    ]);

    $novo = Sistema::where('nome', 'Sistema Filho')->first();
    expect($novo->modulos()->count())->toBe(0);
    expect(session('success'))->toBe('Sistema "Sistema Filho" criado com sucesso!');
});
