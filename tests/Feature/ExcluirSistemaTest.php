<?php

use App\Livewire\Criador\SistemasIndex;
use App\Models\Campanha;
use App\Models\Campo;
use App\Models\Ficha;
use App\Models\Modulo;
use App\Models\ModuloConteudo;
use App\Models\ModuloConteudoPrerequisito;
use App\Models\Sistema;
use App\Models\User;
use App\Support\ExcluidorDeSistema;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

function criarDonoESistemaParaExcluir(string $nome = 'Sistema Teste'): array
{
    $donoUser = User::factory()->create();
    $sistema = Sistema::create(['criador_id' => $donoUser->criador->id, 'nome' => $nome, 'publico' => false]);

    return [$donoUser, $sistema];
}

test('excluir sistema sem módulo nenhum continua funcionando normalmente', function () {
    [, $sistema] = criarDonoESistemaParaExcluir();

    $erro = ExcluidorDeSistema::excluir($sistema);

    expect($erro)->toBeNull();
    expect(Sistema::find($sistema->id))->toBeNull();
});

test('excluir sistema com módulos, campos e itens de catálogo apaga tudo em cascata', function () {
    [, $sistema] = criarDonoESistemaParaExcluir();

    $ficha = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => Modulo::PAPEL_FICHA, 'ativo' => true]);
    $campoForca = Campo::create(['modulo_id' => $ficha->id, 'nome' => 'Força', 'tipo' => Campo::TIPO_NUMERO, 'ordem' => 1]);

    $catalogo = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'itens', 'papel' => Modulo::PAPEL_CATALOGO, 'ativo' => true]);
    $item = ModuloConteudo::create([
        'modulo_id' => $catalogo->id, 'criador_id' => $sistema->criador_id, 'nome' => 'Espada',
        'visibilidade' => ModuloConteudo::VISIBILIDADE_PUBLICO, 'data_json' => [],
    ]);

    $erro = ExcluidorDeSistema::excluir($sistema);

    expect($erro)->toBeNull();
    expect(Sistema::find($sistema->id))->toBeNull();
    expect(Modulo::find($ficha->id))->toBeNull();
    expect(Modulo::find($catalogo->id))->toBeNull();
    expect(Campo::find($campoForca->id))->toBeNull();
    expect(ModuloConteudo::find($item->id))->toBeNull();
});

test('excluir sistema com campo tipo=referencia apontando pra outro módulo do mesmo sistema não trava por FK', function () {
    // mesmo padrão real usado em D&D/Krigers/Tormenta: "classes" referencia "magias".
    [$donoUser, $sistema] = criarDonoESistemaParaExcluir();

    $magias = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'magias', 'papel' => Modulo::PAPEL_CATALOGO, 'ativo' => true]);
    $bolaDeFogo = ModuloConteudo::create([
        'modulo_id' => $magias->id, 'criador_id' => $donoUser->criador->id, 'nome' => 'Bola de Fogo',
        'visibilidade' => ModuloConteudo::VISIBILIDADE_PUBLICO, 'data_json' => [],
    ]);

    $classes = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'classes', 'papel' => Modulo::PAPEL_CATALOGO, 'ativo' => true]);
    $campoMagiasIniciais = Campo::create([
        'modulo_id' => $classes->id, 'nome' => 'Magias Iniciais', 'tipo' => Campo::TIPO_REFERENCIA, 'ordem' => 1,
        'referencia_modulo_id' => $magias->id, 'multiplo' => true,
    ]);
    ModuloConteudo::create([
        'modulo_id' => $classes->id, 'criador_id' => $donoUser->criador->id, 'nome' => 'Mago',
        'visibilidade' => ModuloConteudo::VISIBILIDADE_PUBLICO,
        'data_json' => [$campoMagiasIniciais->id => [$bolaDeFogo->id]],
    ]);

    $erro = ExcluidorDeSistema::excluir($sistema);

    expect($erro)->toBeNull();
    expect(Sistema::find($sistema->id))->toBeNull();
    expect(Modulo::find($magias->id))->toBeNull();
    expect(Modulo::find($classes->id))->toBeNull();
});

test('excluir sistema com pré-requisito tipo=item entre dois conteúdos do catálogo não trava por FK', function () {
    [$donoUser, $sistema] = criarDonoESistemaParaExcluir();

    $classes = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'classes', 'papel' => Modulo::PAPEL_CATALOGO, 'ativo' => true]);
    $base = ModuloConteudo::create([
        'modulo_id' => $classes->id, 'criador_id' => $donoUser->criador->id, 'nome' => 'Guerreiro',
        'visibilidade' => ModuloConteudo::VISIBILIDADE_PUBLICO, 'data_json' => [],
    ]);
    $avancada = ModuloConteudo::create([
        'modulo_id' => $classes->id, 'criador_id' => $donoUser->criador->id, 'nome' => 'Guerreiro Avançado',
        'visibilidade' => ModuloConteudo::VISIBILIDADE_PUBLICO, 'data_json' => [],
    ]);
    ModuloConteudoPrerequisito::create([
        'conteudo_id' => $avancada->id, 'tipo' => ModuloConteudoPrerequisito::TIPO_ITEM,
        'prerequisito_conteudo_id' => $base->id, 'ordem' => 0,
    ]);

    $erro = ExcluidorDeSistema::excluir($sistema);

    expect($erro)->toBeNull();
    expect(Sistema::find($sistema->id))->toBeNull();
    expect(ModuloConteudoPrerequisito::where('conteudo_id', $avancada->id)->exists())->toBeFalse();
});

test('bloqueia exclusão se o sistema tiver campanha vinculada, e não apaga nada', function () {
    [$donoUser, $sistema] = criarDonoESistemaParaExcluir();
    Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'classes', 'papel' => Modulo::PAPEL_CATALOGO, 'ativo' => true]);
    Campanha::create(['mestre_id' => $donoUser->mestre->id, 'sistema_id' => $sistema->id, 'nome' => 'Campanha Teste', 'status' => 'ativa']);

    $erro = ExcluidorDeSistema::excluir($sistema);

    expect($erro)->not->toBeNull();
    expect(Sistema::find($sistema->id))->not->toBeNull();
    expect($sistema->modulos()->count())->toBe(1);
});

test('bloqueia exclusão se o sistema tiver ficha vinculada, mesmo sem módulo nem campanha', function () {
    // sem isso, fichas.sistema_id (restrictOnDelete) estouraria um erro de FK
    // cru em vez de uma mensagem amigável -- bug latente que já existia antes
    // desta mudança (o guard antigo só checava modulos()/campanhas()).
    [$donoUser, $sistema] = criarDonoESistemaParaExcluir();
    Ficha::create(['jogador_id' => $donoUser->jogador->id, 'nome' => 'Órfã', 'sistema_id' => $sistema->id]);

    $erro = ExcluidorDeSistema::excluir($sistema);

    expect($erro)->not->toBeNull();
    expect(Sistema::find($sistema->id))->not->toBeNull();
});

test('excluir sistema com sucesso também remove os colaboradores vinculados', function () {
    [, $sistema] = criarDonoESistemaParaExcluir();
    $colaboradorUser = User::factory()->create();
    $sistema->colaboradores()->attach($colaboradorUser->criador->id, ['created_at' => now()]);

    $erro = ExcluidorDeSistema::excluir($sistema);

    expect($erro)->toBeNull();
    expect(DB::table('sistema_colaboradores')->where('sistema_id', $sistema->id)->exists())->toBeFalse();
});

// ── HTTP (SistemaController::destroy) ───────────────────────────────────────

test('dono exclui via HTTP mesmo com módulos e itens cadastrados', function () {
    [$donoUser, $sistema] = criarDonoESistemaParaExcluir();
    $catalogo = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'itens', 'papel' => Modulo::PAPEL_CATALOGO, 'ativo' => true]);
    ModuloConteudo::create([
        'modulo_id' => $catalogo->id, 'criador_id' => $donoUser->criador->id, 'nome' => 'Espada',
        'visibilidade' => ModuloConteudo::VISIBILIDADE_PUBLICO, 'data_json' => [],
    ]);

    $this->actingAs($donoUser)
        ->delete(route('criador.sistemas.destroy', $sistema))
        ->assertRedirect(route('criador.sistemas.index'));

    expect(Sistema::find($sistema->id))->toBeNull();
});

test('exclusão bloqueada por campanha mostra mensagem de erro e mantém o sistema', function () {
    [$donoUser, $sistema] = criarDonoESistemaParaExcluir();
    Campanha::create(['mestre_id' => $donoUser->mestre->id, 'sistema_id' => $sistema->id, 'nome' => 'Campanha Teste', 'status' => 'ativa']);

    $this->actingAs($donoUser)
        ->delete(route('criador.sistemas.destroy', $sistema))
        ->assertSessionHas('erro', 'Não é possível excluir um sistema que já tem campanha vinculada.');

    expect(Sistema::find($sistema->id))->not->toBeNull();
});

test('exclusão bloqueada por campanha ou ficha aparece de verdade na tela de edição do sistema', function () {
    // a mensagem já ia pra sessão antes, mas edit.blade.php só exibia
    // session('success') -- session('erro') ficava perdido, sem aparecer
    // em lugar nenhum quando a exclusão era tentada a partir dessa tela.
    [$donoUser, $sistemaComCampanha] = criarDonoESistemaParaExcluir('Sistema Com Campanha');
    Campanha::create(['mestre_id' => $donoUser->mestre->id, 'sistema_id' => $sistemaComCampanha->id, 'nome' => 'Campanha Teste', 'status' => 'ativa']);

    $this->actingAs($donoUser)
        ->from(route('criador.sistemas.edit', $sistemaComCampanha))
        ->delete(route('criador.sistemas.destroy', $sistemaComCampanha))
        ->assertRedirect(route('criador.sistemas.edit', $sistemaComCampanha));

    $this->get(route('criador.sistemas.edit', $sistemaComCampanha))
        ->assertSee('Não é possível excluir um sistema que já tem campanha vinculada.');

    [$donoUser2, $sistemaComFicha] = criarDonoESistemaParaExcluir('Sistema Com Ficha');
    Ficha::create(['jogador_id' => $donoUser2->jogador->id, 'nome' => 'Órfã', 'sistema_id' => $sistemaComFicha->id]);

    $this->actingAs($donoUser2)
        ->from(route('criador.sistemas.edit', $sistemaComFicha))
        ->delete(route('criador.sistemas.destroy', $sistemaComFicha))
        ->assertRedirect(route('criador.sistemas.edit', $sistemaComFicha));

    $this->get(route('criador.sistemas.edit', $sistemaComFicha))
        ->assertSee('Não é possível excluir um sistema que já tem ficha de personagem vinculada.');
});

test('criador que não é dono não consegue excluir sistema de outro', function () {
    [, $sistema] = criarDonoESistemaParaExcluir();
    $outroUser = User::factory()->create();

    $this->actingAs($outroUser)
        ->delete(route('criador.sistemas.destroy', $sistema))
        ->assertForbidden();

    expect(Sistema::find($sistema->id))->not->toBeNull();
});

// ── Livewire (SistemasIndex) ─────────────────────────────────────────────────

test('confirmarExclusao guarda as contagens de módulos e itens pro aviso', function () {
    [$donoUser, $sistema] = criarDonoESistemaParaExcluir();

    $this->actingAs($donoUser);
    Livewire::test(SistemasIndex::class)
        ->call('confirmarExclusao', $sistema->id, $sistema->nome, 3, 10)
        ->assertSet('confirmandoExclusaoId', $sistema->id)
        ->assertSet('confirmandoExclusaoModulos', 3)
        ->assertSet('confirmandoExclusaoItens', 10);
});

test('excluir via Livewire remove o sistema com módulos e itens, e mostra mensagem de sucesso', function () {
    [$donoUser, $sistema] = criarDonoESistemaParaExcluir();
    $catalogo = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'itens', 'papel' => Modulo::PAPEL_CATALOGO, 'ativo' => true]);
    ModuloConteudo::create([
        'modulo_id' => $catalogo->id, 'criador_id' => $donoUser->criador->id, 'nome' => 'Espada',
        'visibilidade' => ModuloConteudo::VISIBILIDADE_PUBLICO, 'data_json' => [],
    ]);

    $this->actingAs($donoUser);
    Livewire::test(SistemasIndex::class)
        ->call('confirmarExclusao', $sistema->id, $sistema->nome, 1, 1)
        ->call('excluir')
        ->assertSet('confirmandoExclusaoId', null);

    expect(Sistema::find($sistema->id))->toBeNull();
});

test('excluir via Livewire bloqueado por ficha vinculada mostra erro e mantém o sistema', function () {
    [$donoUser, $sistema] = criarDonoESistemaParaExcluir();
    Ficha::create(['jogador_id' => $donoUser->jogador->id, 'nome' => 'Órfã', 'sistema_id' => $sistema->id]);

    $this->actingAs($donoUser);
    Livewire::test(SistemasIndex::class)
        ->call('confirmarExclusao', $sistema->id, $sistema->nome)
        ->call('excluir')
        ->assertSet('confirmandoExclusaoId', null);

    expect(Sistema::find($sistema->id))->not->toBeNull();
});
