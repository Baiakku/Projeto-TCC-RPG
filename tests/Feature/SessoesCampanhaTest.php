<?php

use App\Events\SessaoStatusAtualizado;
use App\Livewire\Jogador\SessaoPainel;
use App\Livewire\Mestre\SessoesPainel;
use App\Livewire\MesaVirtualBoard;
use App\Models\Campanha;
use App\Models\CampanhaJogador;
use App\Models\Campo;
use App\Models\ChatMensagem;
use App\Models\Estrutura;
use App\Models\Ficha;
use App\Models\FichaCampo;
use App\Models\MesaDesenho;
use App\Models\MesaLayout;
use App\Models\MesaToken;
use App\Models\Modulo;
use App\Models\ModuloConteudo;
use App\Models\Sessao;
use App\Models\SessaoJogador;
use App\Models\Sistema;
use App\Models\User;
use App\Support\RolagemDados;
use Illuminate\Support\Facades\Event;
use Livewire\Attributes\On;
use Livewire\Livewire;

function criarCampanhaComJogador(): array
{
    $mestreUser = User::factory()->create();
    $jogadorUser = User::factory()->create();
    $criadorUser = User::factory()->create();

    $sistema = Sistema::create(['criador_id' => $criadorUser->criador->id, 'nome' => 'Sistema Teste', 'publico' => true]);

    $campanha = Campanha::create([
        'mestre_id' => $mestreUser->mestre->id,
        'sistema_id' => $sistema->id,
        'nome' => 'Campanha Teste',
        'status' => Campanha::STATUS_ATIVA,
    ]);

    CampanhaJogador::create([
        'campanha_id' => $campanha->id,
        'jogador_id' => $jogadorUser->jogador->id,
    ]);

    return [$mestreUser, $jogadorUser, $campanha];
}

/**
 * Cria um item de catálogo "Goblin" com um campo numérico (Vida) e um campo
 * de texto (Ataque), pra testar token do tipo criatura.
 */
function criarCriaturaNoCatalogo(Sistema $sistema): array
{
    $modulo = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Monstros']);

    $campoVida = Campo::create(['modulo_id' => $modulo->id, 'nome' => 'Vida', 'tipo' => Campo::TIPO_NUMERO, 'ordem' => 1]);
    $campoAtaque = Campo::create(['modulo_id' => $modulo->id, 'nome' => 'Ataque', 'tipo' => Campo::TIPO_TEXTO, 'ordem' => 2]);

    $conteudo = ModuloConteudo::create([
        'modulo_id' => $modulo->id,
        'criador_id' => $sistema->criador_id,
        'nome' => 'Goblin',
        'visibilidade' => ModuloConteudo::VISIBILIDADE_PUBLICO,
        'data_json' => [
            $campoVida->id => 7.0,
            $campoAtaque->id => 'Adaga',
        ],
    ]);

    return [$conteudo, $campoVida, $campoAtaque];
}

/**
 * Cria a Ficha de $jogadorUser pro sistema da campanha e a vincula no
 * CampanhaJogador já criado por criarCampanhaComJogador() -- elenco da
 * campanha com ficha, candidato a virar token "personagem".
 */
function criarFichaVinculadaNaCampanha(Campanha $campanha, User $jogadorUser): Ficha
{
    $ficha = $jogadorUser->jogador->fichas()->create(['sistema_id' => $campanha->sistema_id, 'nome' => 'Herói']);

    CampanhaJogador::where('campanha_id', $campanha->id)
        ->where('jogador_id', $jogadorUser->jogador->id)
        ->update(['ficha_id' => $ficha->id]);

    return $ficha;
}

test('mestre prepara sessão e é levado pra mesa', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $this->actingAs($mestreUser);

    $component = Livewire::test(SessoesPainel::class, ['campanha' => $campanha]);
    $component->call('prepararSessao');

    $sessao = $campanha->sessoes()->first();
    expect($sessao)->not->toBeNull();
    expect($sessao->status)->toBe(Sessao::STATUS_PREPARANDO);

    $component->assertRedirect(route('mestre.campanhas.sessoes.mesa', [$campanha, $sessao]));

    // não deixa preparar uma segunda enquanto já tem uma ativa
    $component->call('prepararSessao');
    expect($campanha->sessoes()->count())->toBe(1);
});

test('mestre de outra campanha não pode preparar sessão', function () {
    [, , $campanha] = criarCampanhaComJogador();
    $outroMestre = User::factory()->create();
    $this->actingAs($outroMestre);

    Livewire::test(SessoesPainel::class, ['campanha' => $campanha])
        ->assertSee('Forbidden');
});

test('sessão preparando não aparece pro jogador, mas aparece pro mestre', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $campanha->sessoes()->create(['nome' => 'Prep', 'status' => Sessao::STATUS_PREPARANDO]);

    $this->actingAs($jogadorUser);
    Livewire::test(SessaoPainel::class, ['campanha' => $campanha])
        ->assertDontSee('Prep');

    $this->actingAs($mestreUser);
    Livewire::test(SessoesPainel::class, ['campanha' => $campanha])
        ->assertSee('Prep')
        ->assertSee('Ir para a Mesa');
});

test('ciclo completo da mesa: abrir pra jogadores, iniciar e encerrar', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);

    // mount já cria a mesa virtual associada
    expect($sessao->fresh()->mesa)->not->toBeNull();

    $mesa->call('abrirParaJogadores');
    expect($sessao->fresh()->status)->toBe(Sessao::STATUS_AGUARDANDO);

    $mesa->call('iniciarSessao');
    expect($sessao->fresh()->status)->toBe(Sessao::STATUS_EM_ANDAMENTO);
    expect($sessao->fresh()->comecou_em)->not->toBeNull();

    $mesa->call('encerrarSessao');
    expect($sessao->fresh()->status)->toBe(Sessao::STATUS_ENCERRADO);
});

test('as 3 transicoes de status da sessao disparam SessaoStatusAtualizado com o payload certo', function () {
    Event::fake([SessaoStatusAtualizado::class]);

    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);
    $mesa->call('abrirParaJogadores')->call('iniciarSessao')->call('encerrarSessao');

    Event::assertDispatched(SessaoStatusAtualizado::class, 3);
    Event::assertDispatched(SessaoStatusAtualizado::class, fn ($e) => $e->campanhaId === $campanha->id && $e->sessaoId === $sessao->id);
});

test('listener de SessaoStatusAtualizado esta registrado no canal certo em MesaVirtualBoard e SessaoPainel', function () {
    // Confere a string EXATA do canal/evento -- nenhum teste HTTP alcança o
    // WebSocket de verdade, então um erro de digitação aqui (canal errado,
    // nome de evento errado) nunca quebraria nenhum outro teste, só ficaria
    // silenciosamente sem funcionar em produção.
    $mesaAttrs = (new ReflectionMethod(MesaVirtualBoard::class, 'onSessaoStatusAtualizado'))->getAttributes(On::class);
    expect($mesaAttrs)->toHaveCount(1);
    expect($mesaAttrs[0]->newInstance()->event)->toBe('echo-private:mesa.{sessao.id},SessaoStatusAtualizado');

    $painelAttrs = (new ReflectionMethod(SessaoPainel::class, 'onSessaoStatusAtualizado'))->getAttributes(On::class);
    expect($painelAttrs)->toHaveCount(1);
    expect($painelAttrs[0]->newInstance()->event)->toBe('echo-private:campanha.{campanha.id},SessaoStatusAtualizado');
});

// ── Jogador adiciona/move/abre o proprio token (self-service) ──────────────

test('jogador com ficha vinculada adiciona o proprio token na mesa sem depender do mestre', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $ficha = criarFichaVinculadaNaCampanha($campanha, $jogadorUser);
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);

    $this->actingAs($mestreUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);
    $mesa = $sessao->fresh()->mesa;

    $this->actingAs($jogadorUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->call('adicionarMeuToken');

    $token = $mesa->fresh()->tokens()->first();
    expect($token)->not->toBeNull();
    expect($token->ficha_id)->toBe($ficha->id);
    expect($token->controlado_por_jogador_id)->toBe($jogadorUser->jogador->id);
    expect($token->nome)->toBe('Herói');
});

test('adicionarMeuToken e idempotente -- chamar de novo nao duplica o token', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    criarFichaVinculadaNaCampanha($campanha, $jogadorUser);
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);

    $this->actingAs($mestreUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);
    $mesa = $sessao->fresh()->mesa;

    $this->actingAs($jogadorUser);
    $componenteJogador = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador']);
    $componenteJogador->call('adicionarMeuToken');
    $componenteJogador->call('adicionarMeuToken');

    expect($mesa->fresh()->tokens()->count())->toBe(1);
});

test('jogador sem ficha vinculada nesta campanha ainda assim ganha um token livre com o nome da conta', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    // sem criarFichaVinculadaNaCampanha() -- CampanhaJogador.ficha_id continua null.
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);

    $this->actingAs($mestreUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);
    $mesa = $sessao->fresh()->mesa;

    $this->actingAs($jogadorUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->call('adicionarMeuToken')
        ->assertOk();

    $token = $mesa->fresh()->tokens()->first();
    expect($token)->not->toBeNull();
    expect($token->ficha_id)->toBeNull();
    expect($token->ehPersonagem())->toBeFalse();
    expect($token->controlado_por_jogador_id)->toBe($jogadorUser->jogador->id);
    expect($token->nome)->toBe($jogadorUser->name);
});

test('mestre nao chama adicionarMeuToken (fluxo e so pra jogador, mestre ja tem criarToken)', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    criarFichaVinculadaNaCampanha($campanha, $jogadorUser);
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $this->actingAs($mestreUser);

    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->call('adicionarMeuToken')
        ->assertForbidden();
});

test('jogador move o proprio token que ele mesmo adicionou (self-service)', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    criarFichaVinculadaNaCampanha($campanha, $jogadorUser);
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);

    $this->actingAs($mestreUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);

    $this->actingAs($jogadorUser);
    $mesaJogador = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador']);
    $mesaJogador->call('adicionarMeuToken');
    $token = $sessao->fresh()->mesa->tokens()->first();

    $mesaJogador->call('moverToken', $token->id, 4.0, 6.0)->assertOk();

    expect($token->fresh()->pos_x)->toBe(4.5);
    expect($token->fresh()->pos_y)->toBe(6.5);
});

test('jogador clica no proprio token self-adicionado e ve a ficha dele, igual mestre ve token criatura', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $atributos = Modulo::create(['sistema_id' => $campanha->sistema_id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $vida = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Vida', 'tipo' => 'numero', 'ordem' => 1]);
    $ficha = criarFichaVinculadaNaCampanha($campanha, $jogadorUser);
    FichaCampo::create(['ficha_id' => $ficha->id, 'campo_id' => $vida->id, 'valor' => '30']);
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);

    $this->actingAs($mestreUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);

    $this->actingAs($jogadorUser);
    $mesaJogador = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador']);
    $mesaJogador->call('adicionarMeuToken');
    $token = $sessao->fresh()->mesa->tokens()->first();

    $mesaJogador->call('abrirToken', $token->id);

    expect($mesaJogador->get('tokenSelecionadoId'))->toBe($token->id);
    $dados = $mesaJogador->viewData('dadosFichaToken');
    expect($dados)->not->toBeNull();
    expect($dados['valores'][$vida->id]['maximo'])->toBe(30.0);
    $mesaJogador->assertSee('Herói');
});

test('botao de adicionar token muda de rotulo conforme tem ou nao ficha vinculada, e some depois de ter token', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $this->actingAs($mestreUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);

    $this->actingAs($jogadorUser);
    // sem ficha vinculada ainda -- botão aparece com rótulo genérico (token
    // livre), não o de "personagem".
    $semFicha = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador']);
    $semFicha->assertSee('+ Adicionar meu token')
        ->assertDontSee('Colocar meu personagem na mesa');
    $semFicha->call('adicionarMeuToken')->assertDontSee('+ Adicionar meu token');

    // outro jogador, agora COM ficha vinculada -- rótulo de "personagem".
    $outroJogadorUser = User::factory()->create();
    CampanhaJogador::create(['campanha_id' => $campanha->id, 'jogador_id' => $outroJogadorUser->jogador->id]);
    criarFichaVinculadaNaCampanha($campanha, $outroJogadorUser);

    $this->actingAs($outroJogadorUser);
    $comFicha = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->assertSee('Colocar meu personagem na mesa');

    $comFicha->call('adicionarMeuToken')->assertDontSee('Colocar meu personagem na mesa');
});

test('jogador não acessa a mesa de uma sessão em preparo', function () {
    [, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($jogadorUser);

    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->assertSee('Not Found');
});

test('jogador que não participa da campanha não acessa a mesa', function () {
    [, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $outroJogador = User::factory()->create();
    $this->actingAs($outroJogador);

    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->assertSee('Forbidden');
});

test('jogador confirma presença automaticamente ao entrar na mesa e não duplica', function () {
    [, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $this->actingAs($jogadorUser);

    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador']);
    expect(SessaoJogador::where('sessao_id', $sessao->id)->where('jogador_id', $jogadorUser->jogador->id)->count())->toBe(1);

    // recarregar a mesa nao duplica a presença
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador']);
    expect(SessaoJogador::where('sessao_id', $sessao->id)->where('jogador_id', $jogadorUser->jogador->id)->count())->toBe(1);
});

test('jogador não pode chamar ações de mestre mesmo forçando papel=mestre', function () {
    [, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $this->actingAs($jogadorUser);

    // autorizar() do mount() olha se o usuário é realmente o mestre da
    // campanha, não confia no papel que a página manda -- então isso barra
    // mesmo o jogador passando papel=mestre na mão.
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->assertSee('Forbidden');
});

test('mestre cria e remove token na mesa', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);
    $mesa->set('novoTokenNome', 'Goblin')->call('criarToken', 0, 0);

    $token = $sessao->fresh()->mesa->tokens()->first();
    expect($token)->not->toBeNull();
    expect($token->nome)->toBe('Goblin');
    // mesa nova nasce em grade quadrada -- célula (0,0) tem centro em (0.5, 0.5).
    expect((float) $token->pos_x)->toBe(0.5);
    expect((float) $token->pos_y)->toBe(0.5);

    $mesa->call('removerToken', $token->id);
    expect($sessao->fresh()->mesa->tokens()->count())->toBe(0);
});

test('mesa é infinita: mover token bem longe da origem não trava em lugar nenhum', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);
    $mesa->set('novoTokenNome', 'Herói')->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();

    // grade quadrada sem limite -- só encaixa na célula mais próxima, não
    // trava em lugar nenhum não importa quão longe da origem.
    $mesa->call('moverToken', $token->id, 1500.3, -820.7);

    $token->refresh();
    expect((float) $token->pos_x)->toBe(1500.5);
    expect((float) $token->pos_y)->toBe(-820.5);
});

test('layout livre não encaixa em célula nenhuma -- fica exatamente onde soltou', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);
    $mesa->set('novoTokenNome', 'Herói')->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();

    $mesa->set('layoutTipo', 'sem_grid')->call('salvarLayout');

    $mesa->call('moverToken', $token->id, 150.4, -20.9);
    $token->refresh();
    expect((float) $token->pos_x)->toBe(150.4);
    expect((float) $token->pos_y)->toBe(-20.9);
});

test('layout hexagonal trava na célula hexagonal mais próxima', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);
    $mesa->set('novoTokenNome', 'Herói')->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();

    $mesa->set('layoutTipo', 'hexagonal')->call('salvarLayout');

    $mesa->call('moverToken', $token->id, 1.2, 0.8);
    $token->refresh();

    // espaçamento de linha = sqrt(3)/2 ≈ 0.866. y=0.8 cai na linha 0 (par,
    // sem deslocamento); x=1.2 vira col=1 -- centro em (1.5, 0.5773...).
    expect((float) $token->pos_x)->toBe(1.5);
    expect(round((float) $token->pos_y, 6))->toBe(0.57735);
});

test('trocar o layout reencaixa os tokens que já estão na mesa', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);
    $mesa->set('novoTokenNome', 'Herói')->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();
    $token->update(['pos_x' => 1.3, 'pos_y' => 2.7]);

    $mesa->set('layoutTipo', 'hexagonal')->call('salvarLayout');

    $token->refresh();
    // espaçamento 0.866: y=2.7 cai na linha 3 (ímpar, desloca +0.5); x=1.3
    // descontando o deslocamento vira col=0 -- centro em (1.0, 3.1754...).
    expect((float) $token->pos_x)->toBe(1.0);
    expect(round((float) $token->pos_y, 6))->toBe(3.175426);
});

test('salvarLayout grava largura/altura quando informadas', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);
    $mesa->set('layoutTipo', 'quadrado')
        ->set('layoutLargura', 30)
        ->set('layoutAltura', 20)
        ->call('salvarLayout');

    $mesaFresca = $sessao->fresh()->mesa;
    expect($mesaFresca->largura)->toBe(30);
    expect($mesaFresca->altura)->toBe(20);
});

test('salvarLayout com largura/altura vazias limpa o limite (grava null)', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $mesa = $sessao->mesa()->create(['nome' => 'S1', 'largura' => 30, 'altura' => 20]);
    $this->actingAs($mestreUser);

    $mesaComponente = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);
    $mesaComponente->set('layoutTipo', 'quadrado')
        ->set('layoutLargura', null)
        ->set('layoutAltura', 0)
        ->call('salvarLayout');

    $mesa->refresh();
    expect($mesa->largura)->toBeNull();
    expect($mesa->altura)->toBeNull();
});

test('largura/altura da mesa agora travam o movimento do token na borda mais próxima', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $mesa = $sessao->mesa()->create(['nome' => 'S1', 'largura' => 5, 'altura' => 5]);
    $token = $mesa->tokens()->create(['nome' => 'Herói']);
    $this->actingAs($mestreUser);

    // move MUITO além da largura/altura definidas (5x5) -- fica preso na
    // célula válida mais próxima da borda (col/row 4, a última dentro de
    // um limite de 5 células), em vez de ir parar lá longe.
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->call('moverToken', $token->id, 500.2, 500.9)
        ->assertOk();

    $token->refresh();
    expect((float) $token->pos_x)->toBe(4.5);
    expect((float) $token->pos_y)->toBe(4.5);
});

test('criarToken grudado além do limite nasce preso na borda', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $sessao->mesa()->create(['nome' => 'S1', 'largura' => 5, 'altura' => 5]);
    $this->actingAs($mestreUser);

    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('novoTokenNome', 'Herói')
        ->call('criarToken', 500, 500);

    $token = $sessao->fresh()->mesa->tokens()->first();
    expect((float) $token->pos_x)->toBe(4.5);
    expect((float) $token->pos_y)->toBe(4.5);
});

test('redimensionar um token além do limite empurra ele pra dentro', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $mesa = $sessao->mesa()->create(['nome' => 'S1', 'largura' => 5, 'altura' => 5]);
    $token = $mesa->tokens()->create(['nome' => 'Herói', 'pos_x' => 4.5, 'pos_y' => 4.5, 'tamanho' => 1]);
    $this->actingAs($mestreUser);

    // 1x1 encostado no canto cabe; virar 3x3 (centro +/- 1.5) estouraria
    // o limite de 5 -- tem que ser empurrado pra caber inteiro.
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->call('abrirToken', $token->id)
        ->set('tokenEditTamanho', 3)
        ->call('salvarToken');

    $token->refresh();
    expect($token->tamanho)->toBe(3);
    expect((float) $token->pos_x)->toBeLessThanOrEqual(3.5);
    expect((float) $token->pos_y)->toBeLessThanOrEqual(3.5);
});

test('encolher a mesa com token fora do novo limite bloqueia e avisa, sem salvar', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $mesa = $sessao->mesa()->create(['nome' => 'S1']);
    $token = $mesa->tokens()->create(['nome' => 'Herói', 'pos_x' => 50.5, 'pos_y' => 50.5]);
    $this->actingAs($mestreUser);

    $componente = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->call('iniciarEdicaoLayout')
        ->set('layoutLargura', 5)
        ->set('layoutAltura', 5)
        ->call('salvarLayout');

    $componente->assertSet('editandoLayout', true); // nunca fechou o painel
    $componente->assertSet('tokensForaDoLimiteIds', [$token->id]);

    $mesa->refresh();
    expect($mesa->largura)->toBeNull(); // nada foi salvo
    $token->refresh();
    expect((float) $token->pos_x)->toBe(50.5); // token não foi mexido
});

test('opção "mover pra borda" resolve o aviso e aplica o novo limite', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $mesa = $sessao->mesa()->create(['nome' => 'S1']);
    $token = $mesa->tokens()->create(['nome' => 'Herói', 'pos_x' => 50.5, 'pos_y' => 50.5]);
    $this->actingAs($mestreUser);

    $componente = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('layoutLargura', 5)
        ->set('layoutAltura', 5)
        ->call('salvarLayout')
        ->call('moverTokensParaBorda');

    $componente->assertSet('tokensForaDoLimiteIds', []);
    $componente->assertSet('editandoLayout', false); // salvou e fechou o painel

    $mesa->refresh();
    expect($mesa->largura)->toBe(5);
    $token->refresh();
    expect((float) $token->pos_x)->toBe(4.5);
    expect((float) $token->pos_y)->toBe(4.5);
});

test('opção "excluir" apaga os tokens fora e aplica o novo limite', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $mesa = $sessao->mesa()->create(['nome' => 'S1']);
    $dentro = $mesa->tokens()->create(['nome' => 'Fica', 'pos_x' => 2.5, 'pos_y' => 2.5]);
    $fora = $mesa->tokens()->create(['nome' => 'Sai', 'pos_x' => 50.5, 'pos_y' => 50.5]);
    $this->actingAs($mestreUser);

    $componente = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('layoutLargura', 5)
        ->set('layoutAltura', 5)
        ->call('salvarLayout')
        ->call('excluirTokensForaDoLimite');

    $componente->assertSet('editandoLayout', false);

    $mesa->refresh();
    expect($mesa->largura)->toBe(5);
    expect($mesa->tokens()->pluck('id')->all())->toBe([$dentro->id]);
    expect(MesaToken::find($fora->id))->toBeNull();
});

test('opção "mover manualmente" só dispensa o aviso, sem salvar nem mexer em token', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $mesa = $sessao->mesa()->create(['nome' => 'S1']);
    $token = $mesa->tokens()->create(['nome' => 'Herói', 'pos_x' => 50.5, 'pos_y' => 50.5]);
    $this->actingAs($mestreUser);

    $componente = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->call('iniciarEdicaoLayout')
        ->set('layoutLargura', 5)
        ->set('layoutAltura', 5)
        ->call('salvarLayout')
        ->call('dispensarAvisoLimiteTokens');

    $componente->assertSet('tokensForaDoLimiteIds', []);
    $componente->assertSet('editandoLayout', true); // painel continua aberto

    $mesa->refresh();
    expect($mesa->largura)->toBeNull(); // ainda não salvou

    // agora que o mestre "moveu manualmente" (simulado aqui direto no
    // banco), salvar de novo passa direto sem aviso nenhum.
    $token->update(['pos_x' => 2.5, 'pos_y' => 2.5]);
    $componente->call('salvarLayout');
    $componente->assertSet('editandoLayout', false);

    $mesa->refresh();
    expect($mesa->largura)->toBe(5);
});

test('jogador só move o token que ele controla, não os dos outros', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $sessao->mesa()->create(['nome' => 'S1']);

    $tokenDoJogador = $sessao->mesa->tokens()->create([
        'nome' => 'Meu Herói', 'controlado_por_jogador_id' => $jogadorUser->jogador->id,
    ]);
    $tokenDoMestre = $sessao->mesa->tokens()->create(['nome' => 'Goblin']);

    $this->actingAs($jogadorUser);
    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador']);

    // grade quadrada padrão -- (30.2, 40.9) encaixa na célula (30, 40),
    // centro em (30.5, 40.5).
    $mesa->call('moverToken', $tokenDoJogador->id, 30.2, 40.9);
    expect((float) $tokenDoJogador->fresh()->pos_x)->toBe(30.5);

    // a chamada é barrada (abort 403) -- o efeito observável é a posição
    // não mudar, já que uma checagem de "Forbidden" no HTML não se aplica
    // a aborts durante uma ação (só durante o mount inicial do componente).
    $mesa->call('moverToken', $tokenDoMestre->id, 30.2, 40.9);
    expect((float) $tokenDoMestre->fresh()->pos_x)->toBe(0.5);
});

test('jogador move o proprio token com nevoa ativa e revela a area ao redor', function () {
    [, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $mesa = $sessao->mesa()->create(['nome' => 'S1', 'fog_ativo' => true]);

    $token = $mesa->tokens()->create([
        'nome' => 'Meu Herói', 'controlado_por_jogador_id' => $jogadorUser->jogador->id,
    ]);

    expect($mesa->fogCelulas()->count())->toBe(0);

    $this->actingAs($jogadorUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->call('moverToken', $token->id, 10.2, 10.9);

    // token encaixou na célula (10,10), centro (10.5,10.5) -- a célula
    // onde ele está sempre é revelada (distância 0, nenhuma parede).
    expect($mesa->fogCelulas()->count())->toBeGreaterThan(0);
    expect($mesa->fogCelulas()->where('cel_x', 10)->where('cel_y', 10)->exists())->toBeTrue();
});

test('jogador move o proprio token numa mesa hexagonal e revela a area usando indice hexagonal, nao quadrado', function () {
    // regressão do bug real corrigido nesta rodada: LinhaDeVisao tratava
    // toda célula de névoa como quadrado de 1 unidade, mesmo em mesa
    // hexagonal (onde o índice é col/row "odd-r", com linha ímpar
    // deslocada e espaçamento vertical sqrt(3)/2) -- gerava um círculo
    // esticado/torto. Geometria exata já coberta em
    // tests/Feature/LinhaDeVisaoTest.php; aqui só confirma que
    // moverToken() liga tudo certo numa mesa hexagonal de verdade.
    [, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $mesa = $sessao->mesa()->create(['nome' => 'S1', 'fog_ativo' => true, 'grid_tipo' => 'hexagonal']);

    $token = $mesa->tokens()->create([
        'nome' => 'Meu Herói', 'controlado_por_jogador_id' => $jogadorUser->jogador->id,
    ]);

    $this->actingAs($jogadorUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->call('moverToken', $token->id, 10.2, 10.9);

    // (10.2, 10.9) encaixa na célula hexagonal (col=10, row=12) -- ver
    // App\Models\MesaVirtual::celulaHexagonal(). A célula onde o token
    // está sempre é revelada.
    expect($mesa->fogCelulas()->count())->toBeGreaterThan(0);
    expect($mesa->fogCelulas()->where('cel_x', 10)->where('cel_y', 12)->exists())->toBeTrue();
});

test('parede entre o token e uma celula proxima impede so aquela celula de ser revelada', function () {
    [, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $mesa = $sessao->mesa()->create(['nome' => 'S1', 'fog_ativo' => true]);

    $token = $mesa->tokens()->create([
        'nome' => 'Meu Herói', 'controlado_por_jogador_id' => $jogadorUser->jogador->id,
    ]);

    // parede vertical longa em x=3 -- fica entre a célula (0,0) (onde o
    // token vai parar) e a célula (5,0), mas não bloqueia a célula
    // (0,1) (bem perto, sem parede no caminho).
    $mesa->paredes()->create(['x1' => 3.0, 'y1' => -10.0, 'x2' => 3.0, 'y2' => 10.0]);

    $this->actingAs($jogadorUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->call('moverToken', $token->id, 0.2, 0.9);

    expect($mesa->fogCelulas()->where('cel_x', 5)->where('cel_y', 0)->exists())->toBeFalse();
    expect($mesa->fogCelulas()->where('cel_x', 0)->where('cel_y', 1)->exists())->toBeTrue();
});

test('mestre movendo um token nunca revela nevoa automaticamente', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $mesa = $sessao->mesa()->create(['nome' => 'S1', 'fog_ativo' => true]);

    $tokenDoJogador = $mesa->tokens()->create([
        'nome' => 'Meu Herói', 'controlado_por_jogador_id' => $jogadorUser->jogador->id,
    ]);
    $tokenDoMestre = $mesa->tokens()->create(['nome' => 'Goblin']);

    $this->actingAs($mestreUser);
    $mesaComponente = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);
    $mesaComponente->call('moverToken', $tokenDoMestre->id, 5.2, 5.9);
    $mesaComponente->call('moverToken', $tokenDoJogador->id, 6.2, 6.9);

    expect($mesa->fogCelulas()->count())->toBe(0);
});

test('nevoa desativada -- jogador move o token e nada e revelado', function () {
    [, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $mesa = $sessao->mesa()->create(['nome' => 'S1', 'fog_ativo' => false]);

    $token = $mesa->tokens()->create([
        'nome' => 'Meu Herói', 'controlado_por_jogador_id' => $jogadorUser->jogador->id,
    ]);

    $this->actingAs($jogadorUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->call('moverToken', $token->id, 5.2, 5.9);

    expect($mesa->fogCelulas()->count())->toBe(0);
});

test('mesa sem_grid -- jogador move o token e nada e revelado', function () {
    [, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $mesa = $sessao->mesa()->create(['nome' => 'S1', 'fog_ativo' => true, 'grid_tipo' => 'sem_grid']);

    $token = $mesa->tokens()->create([
        'nome' => 'Meu Herói', 'controlado_por_jogador_id' => $jogadorUser->jogador->id,
    ]);

    $this->actingAs($jogadorUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->call('moverToken', $token->id, 5.2, 5.9);

    expect($mesa->fogCelulas()->count())->toBe(0);
});

test('jogador move o token pra area ja totalmente revelada sem estourar a unique constraint', function () {
    [, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $mesa = $sessao->mesa()->create(['nome' => 'S1', 'fog_ativo' => true]);

    $token = $mesa->tokens()->create([
        'nome' => 'Meu Herói', 'controlado_por_jogador_id' => $jogadorUser->jogador->id,
    ]);

    // pré-revela um raio bem generoso ao redor de onde o token vai parar
    // (10.5, 10.5) -- maior que o raio de visão automática, cobrindo tudo
    // que ele tentaria revelar de novo.
    for ($x = 0; $x <= 20; $x++) {
        for ($y = 0; $y <= 20; $y++) {
            $mesa->fogCelulas()->create(['cel_x' => $x, 'cel_y' => $y]);
        }
    }
    $totalAntes = $mesa->fogCelulas()->count();

    $this->actingAs($jogadorUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->call('moverToken', $token->id, 10.2, 10.9)
        ->assertOk();

    expect($mesa->fogCelulas()->count())->toBe($totalAntes);
});

test('mestre envia e remove imagem de fundo da mesa', function () {
    Illuminate\Support\Facades\Storage::fake('public');

    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);
    $arquivo = Illuminate\Http\UploadedFile::fake()->create('mapa.jpg', 100, 'image/jpeg');

    $mesa->set('novaImagemFundo', $arquivo)->call('salvarImagemFundo');

    $caminho = $sessao->fresh()->mesa->imagem_fundo;
    expect($caminho)->not->toBeNull();
    Illuminate\Support\Facades\Storage::disk('public')->assertExists($caminho);

    $mesa->call('removerImagemFundo');

    expect($sessao->fresh()->mesa->imagem_fundo)->toBeNull();
    Illuminate\Support\Facades\Storage::disk('public')->assertMissing($caminho);
});

test('jogador não pode enviar imagem de fundo', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $sessao->mesa()->create(['nome' => 'S1']);

    $this->actingAs($jogadorUser);
    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador']);

    $mesa->call('salvarImagemFundo')->assertForbidden();
});

test('mestre cria token de criatura com atributos copiados do catálogo', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    [$goblin, $campoVida, $campoAtaque] = criarCriaturaNoCatalogo($campanha->sistema);
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);
    $mesa->set('novoTokenTipo', 'criatura')
        ->set('novoTokenConteudoId', $goblin->id)
        ->call('criarToken', 0, 0);

    $token = $sessao->fresh()->mesa->tokens()->first();
    expect($token)->not->toBeNull();
    expect($token->nome)->toBe('Goblin'); // sem nome digitado, usa o da criatura
    expect($token->ehCriatura())->toBeTrue();
    expect((float) $token->atributos_json[$campoVida->id])->toBe(7.0);
    expect($token->atributos_json[$campoAtaque->id])->toBe('Adaga');
});

test('mestre edita atributos do token sem alterar o item original do catálogo', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    [$goblin, $campoVida] = criarCriaturaNoCatalogo($campanha->sistema);
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);
    $mesa->set('novoTokenTipo', 'criatura')->set('novoTokenConteudoId', $goblin->id)->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();

    $mesa->call('abrirToken', $token->id);
    $mesa->set("tokenEditAtributos.{$campoVida->id}", 3)->call('salvarToken');

    expect((float) $token->fresh()->atributos_json[$campoVida->id])->toBe(3.0);
    // o item do catálogo continua intacto -- só a cópia no token mudou.
    expect((float) $goblin->fresh()->data_json[$campoVida->id])->toBe(7.0);
});

test('resetar atributos do token volta pros valores do catálogo', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    [$goblin, $campoVida] = criarCriaturaNoCatalogo($campanha->sistema);
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);
    $mesa->set('novoTokenTipo', 'criatura')->set('novoTokenConteudoId', $goblin->id)->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();

    $mesa->call('abrirToken', $token->id);
    $mesa->set("tokenEditAtributos.{$campoVida->id}", 1)->call('resetarAtributosToken');

    expect((float) $mesa->get("tokenEditAtributos.{$campoVida->id}"))->toBe(7.0);
});

test('jogador edita atributos do token que controla, mas não pode excluir', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    [$goblin, $campoVida] = criarCriaturaNoCatalogo($campanha->sistema);
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $mesaVirtual = $sessao->mesa()->create(['nome' => 'S1']);

    $token = $mesaVirtual->tokens()->create([
        'nome' => 'Goblin', 'controlado_por_jogador_id' => $jogadorUser->jogador->id,
        'modulo_conteudo_id' => $goblin->id, 'atributos_json' => $goblin->data_json,
    ]);

    $this->actingAs($jogadorUser);
    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador']);

    $mesa->call('abrirToken', $token->id);
    $mesa->set("tokenEditAtributos.{$campoVida->id}", 2)->call('salvarToken');
    expect((float) $token->fresh()->atributos_json[$campoVida->id])->toBe(2.0);

    $mesa->call('removerToken', $token->id)->assertForbidden();
    expect($token->fresh())->not->toBeNull();
});

test('jogador não abre token de outro jogador', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $outroJogadorUser = User::factory()->create();
    CampanhaJogador::create(['campanha_id' => $campanha->id, 'jogador_id' => $outroJogadorUser->jogador->id]);

    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $mesaVirtual = $sessao->mesa()->create(['nome' => 'S1']);
    $tokenDoOutro = $mesaVirtual->tokens()->create([
        'nome' => 'Herói do outro', 'controlado_por_jogador_id' => $outroJogadorUser->jogador->id,
    ]);

    $this->actingAs($jogadorUser);
    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador']);

    $mesa->call('abrirToken', $tokenDoOutro->id)->assertForbidden();
});

test('mestre muda o tamanho do token (grande, enorme, descomunal)', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);
    $mesa->set('novoTokenNome', 'Dragão')->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();
    expect($token->tamanho)->toBe(1); // padrão normal

    $mesa->call('abrirToken', $token->id);
    $mesa->set('tokenEditTamanho', 4)->call('salvarToken');
    expect($token->fresh()->tamanho)->toBe(4);

    // fora do intervalo 1-4 trava no extremo válido, não vira lixo no banco.
    $mesa->call('abrirToken', $token->id);
    $mesa->set('tokenEditTamanho', 99)->call('salvarToken');
    expect($token->fresh()->tamanho)->toBe(4);
});

test('token de tamanho par encaixa numa interseção da grade, ímpar no centro da célula', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);
    $mesa->set('novoTokenNome', 'Dragão')->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();

    // tamanho 1 (ímpar): move pro centro da célula, igual sempre foi.
    $mesa->call('moverToken', $token->id, 2.3, 3.7);
    expect((float) $token->fresh()->pos_x)->toBe(2.5);
    expect((float) $token->fresh()->pos_y)->toBe(3.5);

    // muda pra tamanho 2 (par) -- reencaixa a posição atual (2.5, 3.5) numa
    // interseção da grade (canto mais próximo), não no centro da célula.
    $mesa->call('abrirToken', $token->id);
    $mesa->set('tokenEditTamanho', 2)->call('salvarToken');
    expect((float) $token->fresh()->pos_x)->toBe(3.0);
    expect((float) $token->fresh()->pos_y)->toBe(4.0);

    // continua par: mover trava em interseções, não em centros de célula.
    $mesa->call('moverToken', $token->id, 5.3, 5.6);
    expect((float) $token->fresh()->pos_x)->toBe(5.0);
    expect((float) $token->fresh()->pos_y)->toBe(6.0);

    // volta pra tamanho 1 (ímpar) -- reencaixa de volta no centro da célula.
    $mesa->call('abrirToken', $token->id);
    $mesa->set('tokenEditTamanho', 1)->call('salvarToken');
    expect((float) $token->fresh()->pos_x)->toBe(5.5);
    expect((float) $token->fresh()->pos_y)->toBe(6.5);
});

test('trocar layout reencaixa token grande (par) numa interseção, não no centro', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);
    $mesa->set('novoTokenNome', 'Dragão')->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();
    $token->update(['tamanho' => 2, 'pos_x' => 4.4, 'pos_y' => 7.8]);

    // salvarLayout() reencaixa tokens existentes -- mesmo layout (quadrado),
    // só pra forçar o reencaixe e confirmar que respeita o tamanho par.
    $mesa->set('layoutTipo', 'quadrado')->call('salvarLayout');

    expect((float) $token->fresh()->pos_x)->toBe(4.0);
    expect((float) $token->fresh()->pos_y)->toBe(8.0);
});

test('mestre envia e remove imagem de um token', function () {
    Illuminate\Support\Facades\Storage::fake('public');

    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);
    $mesa->set('novoTokenNome', 'Goblin')->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();

    $mesa->call('abrirToken', $token->id);
    $arquivo = Illuminate\Http\UploadedFile::fake()->create('goblin.jpg', 80, 'image/jpeg');
    $mesa->set('tokenEditImagem', $arquivo)->call('enviarImagemToken');

    $caminho = $token->fresh()->imagem;
    expect($caminho)->not->toBeNull();
    Illuminate\Support\Facades\Storage::disk('public')->assertExists($caminho);

    $mesa->call('removerImagemToken');

    expect($token->fresh()->imagem)->toBeNull();
    Illuminate\Support\Facades\Storage::disk('public')->assertMissing($caminho);
});

test('excluir token com imagem também apaga o arquivo do disco', function () {
    Illuminate\Support\Facades\Storage::fake('public');

    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);
    $mesa->set('novoTokenNome', 'Goblin')->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();

    $mesa->call('abrirToken', $token->id);
    $arquivo = Illuminate\Http\UploadedFile::fake()->create('goblin.jpg', 80, 'image/jpeg');
    $mesa->set('tokenEditImagem', $arquivo)->call('enviarImagemToken');
    $caminho = $token->fresh()->imagem;

    $mesa->call('removerToken', $token->id);

    Illuminate\Support\Facades\Storage::disk('public')->assertMissing($caminho);
    expect(App\Models\MesaToken::find($token->id))->toBeNull();
});

// ── condições ligadas num token ──────────────────────────────────────────────

function criarCondicaoNoCatalogo(Sistema $sistema, string $nome = 'Envenenado'): ModuloConteudo
{
    $modulo = Modulo::firstOrCreate(
        ['sistema_id' => $sistema->id, 'nome' => 'condicoes'],
        ['papel' => Modulo::PAPEL_CATALOGO]
    );

    return ModuloConteudo::create([
        'modulo_id' => $modulo->id,
        'criador_id' => $sistema->criador_id,
        'nome' => $nome,
        'descricao' => 'Desvantagem em ataques.',
        'visibilidade' => ModuloConteudo::VISIBILIDADE_PUBLICO,
        'data_json' => [],
    ]);
}

test('mestre liga e desliga uma condicao num token', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $condicao = criarCondicaoNoCatalogo($campanha->sistema);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);
    $mesa->set('novoTokenNome', 'Goblin')->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();
    $mesa->call('abrirToken', $token->id);

    $mesa->call('alternarCondicaoToken', $condicao->id);
    expect($token->fresh()->condicoes->pluck('id')->all())->toBe([$condicao->id]);

    $mesa->call('alternarCondicaoToken', $condicao->id);
    expect($token->fresh()->condicoes)->toHaveCount(0);
});

test('jogador liga condicao no proprio token', function () {
    [, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $condicao = criarCondicaoNoCatalogo($campanha->sistema);

    $mesa = $sessao->mesa()->create(['nome' => 'M1']);
    $meuToken = $mesa->tokens()->create(['nome' => 'Herói', 'controlado_por_jogador_id' => $jogadorUser->jogador->id]);

    $this->actingAs($jogadorUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->call('abrirToken', $meuToken->id)
        ->call('alternarCondicaoToken', $condicao->id);

    expect($meuToken->fresh()->condicoes)->toHaveCount(1);
});

test('jogador nao consegue ligar condicao no token de outro mesmo forcando tokenSelecionadoId', function () {
    [, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $condicao = criarCondicaoNoCatalogo($campanha->sistema);

    $mesa = $sessao->mesa()->create(['nome' => 'M1']);
    $tokenDoMestre = $mesa->tokens()->create(['nome' => 'NPC']);

    $this->actingAs($jogadorUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->set('tokenSelecionadoId', $tokenDoMestre->id)
        ->call('alternarCondicaoToken', $condicao->id)
        ->assertForbidden();

    expect($tokenDoMestre->fresh()->condicoes)->toHaveCount(0);
});

test('alternar condicao de outro sistema retorna 404', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);

    $outroCriador = User::factory()->create();
    $outroSistema = Sistema::create(['criador_id' => $outroCriador->criador->id, 'nome' => 'Outro', 'publico' => true]);
    $condicaoDeFora = criarCondicaoNoCatalogo($outroSistema);

    $mesa = $sessao->mesa()->create(['nome' => 'M1']);
    $token = $mesa->tokens()->create(['nome' => 'NPC']);

    $this->actingAs($mestreUser);
    $componente = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->call('abrirToken', $token->id);

    expect(fn () => $componente->call('alternarCondicaoToken', $condicaoDeFora->id))
        ->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
});

test('alternar um item de catalogo que nao e condicao retorna 422', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    [$goblin] = criarCriaturaNoCatalogo($campanha->sistema);

    $mesa = $sessao->mesa()->create(['nome' => 'M1']);
    $token = $mesa->tokens()->create(['nome' => 'NPC']);

    $this->actingAs($mestreUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->call('abrirToken', $token->id)
        ->call('alternarCondicaoToken', $goblin->id)
        ->assertStatus(422);
});

test('mestre e jogador mandam mensagem no chat da sessão', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);

    $this->actingAs($mestreUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('novaMensagem', 'Vocês veem um corredor escuro.')
        ->call('enviarMensagem');

    $this->actingAs($jogadorUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->set('novaMensagem', 'Eu acendo uma tocha.')
        ->call('enviarMensagem');

    $mensagens = ChatMensagem::where('sessao_id', $sessao->id)->orderBy('id')->get();
    expect($mensagens)->toHaveCount(2);
    expect($mensagens[0]->autor_nome)->toBe($mestreUser->name);
    expect($mensagens[0]->autor_tipo)->toBe('mestre');
    expect($mensagens[0]->texto)->toBe('Vocês veem um corredor escuro.');
    expect($mensagens[1]->autor_tipo)->toBe('jogador');
    expect($mensagens[1]->tipo)->toBe(ChatMensagem::TIPO_MENSAGEM);
});

test('mensagem vazia (só espaço) não gera registro no chat', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $this->actingAs($mestreUser);

    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('novaMensagem', '    ')
        ->call('enviarMensagem');

    expect(ChatMensagem::where('sessao_id', $sessao->id)->count())->toBe(0);
});

test('mestre rola dados e o resultado vira mensagem de rolagem no chat', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $this->actingAs($mestreUser);

    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('novaRolagem', '2d6+3')
        ->call('rolarDados');

    $mensagem = ChatMensagem::where('sessao_id', $sessao->id)->first();
    expect($mensagem)->not->toBeNull();
    expect($mensagem->tipo)->toBe(ChatMensagem::TIPO_ROLAGEM);
    // 2d6 (2 a 12) + 3 -> total entre 5 e 15.
    expect($mensagem->rolagem_total)->toBeGreaterThanOrEqual(5);
    expect($mensagem->rolagem_total)->toBeLessThanOrEqual(15);
    expect($mensagem->texto)->toContain('2d6');
    expect($mensagem->texto)->toContain((string) $mensagem->rolagem_total);
});

test('rolagem com notação inválida não cria mensagem e mostra erro', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $this->actingAs($mestreUser);

    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('novaRolagem', 'abacate')
        ->call('rolarDados')
        ->assertHasErrors('novaRolagem');

    expect(ChatMensagem::where('sessao_id', $sessao->id)->count())->toBe(0);
});

test('chat só mostra mensagens da própria sessão', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessaoA = $campanha->sessoes()->create(['nome' => 'A', 'status' => Sessao::STATUS_AGUARDANDO]);
    $sessaoB = $campanha->sessoes()->create(['nome' => 'B', 'status' => Sessao::STATUS_AGUARDANDO]);
    $this->actingAs($mestreUser);

    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessaoA, 'papel' => 'mestre'])
        ->set('novaMensagem', 'mensagem da sessão A')
        ->call('enviarMensagem');

    $componenteB = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessaoB, 'papel' => 'mestre']);
    $componenteB->assertDontSee('mensagem da sessão A');
});

test('mestre rola oculto e só ele vê a mensagem no chat', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);

    $this->actingAs($mestreUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('rolagemOculta', true)
        ->set('novaRolagem', '1d20')
        ->call('rolarDados');

    $mensagem = ChatMensagem::where('sessao_id', $sessao->id)->first();
    expect($mensagem->oculta)->toBeTrue();

    // o mestre vê a própria rolagem oculta...
    $this->actingAs($mestreUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->assertSee($mensagem->texto);

    // ...mas o jogador da mesma sessão não vê nada.
    $this->actingAs($jogadorUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->assertDontSee($mensagem->texto);
});

// ── histórico de rolagens ────────────────────────────────────────────────────

test('painel de historico lista rolagens sem misturar mensagem de texto', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $this->actingAs($mestreUser);

    $component = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('novaMensagem', 'oi pessoal')->call('enviarMensagem')
        ->set('novaRolagem', '1d20+5')->call('rolarDados')
        ->call('iniciarHistoricoRolagens');

    $historico = $component->viewData('historicoRolagens');
    expect($historico)->toHaveCount(1);
    expect($historico->first()->tipo)->toBe(ChatMensagem::TIPO_ROLAGEM);
    expect($historico->first()->texto)->toContain('1d20');
});

test('historico respeita o limite de 500 e nao e so as 200 mais recentes do chat geral', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);

    foreach (range(1, 210) as $i) {
        ChatMensagem::create([
            'sessao_id' => $sessao->id,
            'autor_user_id' => $mestreUser->id,
            'autor_nome' => $mestreUser->name,
            'autor_tipo' => 'mestre',
            'tipo' => ChatMensagem::TIPO_ROLAGEM,
            'texto' => "1d20 [{$i}] = {$i}",
            'rolagem_total' => $i,
        ]);
    }

    $this->actingAs($mestreUser);
    $component = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->call('iniciarHistoricoRolagens');

    expect($component->viewData('historicoRolagens'))->toHaveCount(210);
});

test('filtro de autor no historico mostra so as rolagens daquela pessoa', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);

    $this->actingAs($mestreUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('novaRolagem', '1d20')->call('rolarDados');

    $this->actingAs($jogadorUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->set('novaRolagem', '1d6')->call('rolarDados');

    $this->actingAs($mestreUser);
    $component = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->call('iniciarHistoricoRolagens')
        ->set('filtroAutorHistorico', $jogadorUser->name);

    $historico = $component->viewData('historicoRolagens');
    expect($historico)->toHaveCount(1);
    expect($historico->first()->autor_nome)->toBe($jogadorUser->name);
});

test('jogador nao ve no historico a rolagem oculta de outro jogador nem do mestre', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);

    $this->actingAs($mestreUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('rolagemOculta', true)
        ->set('novaRolagem', '1d20')->call('rolarDados');

    $this->actingAs($jogadorUser);
    $component = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->call('iniciarHistoricoRolagens');

    expect($component->viewData('historicoRolagens'))->toHaveCount(0);
});

test('sem o modo oculto ligado a rolagem do mestre aparece pra todo mundo normalmente', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);

    $this->actingAs($mestreUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('novaRolagem', '1d20')
        ->call('rolarDados');

    $mensagem = ChatMensagem::where('sessao_id', $sessao->id)->first();
    expect($mensagem->oculta)->toBeFalse();

    $this->actingAs($jogadorUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->assertSee($mensagem->texto);
});

test('jogador não consegue rolar oculto mesmo forçando a propriedade no componente', function () {
    [, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $this->actingAs($jogadorUser);

    // rolarDados() ignora $rolagemOculta quando quem chama não é mestre --
    // não importa o que o navegador mande, só o papel autenticado decide.
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->set('rolagemOculta', true)
        ->set('novaRolagem', '1d20')
        ->call('rolarDados');

    $mensagem = ChatMensagem::where('sessao_id', $sessao->id)->first();
    expect($mensagem->oculta)->toBeFalse();
});

test('RolagemDados::rolar respeita os limites de quantidade e lados', function () {
    expect(fn () => RolagemDados::rolar('999d6'))->toThrow(InvalidArgumentException::class);
    expect(fn () => RolagemDados::rolar('1d99999'))->toThrow(InvalidArgumentException::class);
    expect(fn () => RolagemDados::rolar('texto qualquer'))->toThrow(InvalidArgumentException::class);

    $resultado = RolagemDados::rolar('1d20+5');
    expect($resultado['total'])->toBeGreaterThanOrEqual(6);
    expect($resultado['total'])->toBeLessThanOrEqual(25);
});

test('mestre define iniciativa e inicia o combate na ordem certa', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesaComponente = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);
    $mesaComponente->set('novoTokenNome', 'Herói')->call('criarToken', 0, 0);
    $mesaComponente->set('novoTokenNome', 'Goblin')->call('criarToken', 0, 0);

    $mesa = $sessao->fresh()->mesa;
    $heroi = $mesa->tokens()->where('nome', 'Herói')->first();
    $goblin = $mesa->tokens()->where('nome', 'Goblin')->first();

    $mesaComponente->call('definirIniciativa', $heroi->id, 10);
    $mesaComponente->call('definirIniciativa', $goblin->id, 18);

    expect($mesa->fresh()->combate_ativo)->toBeFalse();

    $mesaComponente->call('iniciarCombate');

    $mesa->refresh();
    expect($mesa->combate_ativo)->toBeTrue();
    expect($mesa->combate_rodada)->toBe(1);
    expect($mesa->combate_turno_token_id)->toBe($goblin->id); // maior iniciativa começa
});

test('iniciar combate sem ninguém com iniciativa definida não faz nada', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesaComponente = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);
    $mesaComponente->set('novoTokenNome', 'Herói')->call('criarToken', 0, 0);
    $mesaComponente->call('iniciarCombate');

    expect($sessao->fresh()->mesa->combate_ativo)->toBeFalse();
});

test('avançar turno passa pro próximo da ordem e soma rodada ao dar a volta', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesaComponente = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);
    $mesaComponente->set('novoTokenNome', 'Herói')->call('criarToken', 0, 0);
    $mesaComponente->set('novoTokenNome', 'Goblin')->call('criarToken', 0, 0);

    $mesa = $sessao->fresh()->mesa;
    $heroi = $mesa->tokens()->where('nome', 'Herói')->first();
    $goblin = $mesa->tokens()->where('nome', 'Goblin')->first();

    $mesaComponente->call('definirIniciativa', $heroi->id, 10);
    $mesaComponente->call('definirIniciativa', $goblin->id, 18);
    $mesaComponente->call('iniciarCombate'); // começa no goblin (18)

    $mesaComponente->call('avancarTurno');
    $mesa->refresh();
    expect($mesa->combate_turno_token_id)->toBe($heroi->id);
    expect($mesa->combate_rodada)->toBe(1);

    // deu a volta -- soma uma rodada e volta pro primeiro da ordem (goblin).
    $mesaComponente->call('avancarTurno');
    $mesa->refresh();
    expect($mesa->combate_turno_token_id)->toBe($goblin->id);
    expect($mesa->combate_rodada)->toBe(2);
});

test('voltar turno anda pra trás e tira uma rodada ao voltar pro fim da lista', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesaComponente = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);
    $mesaComponente->set('novoTokenNome', 'Herói')->call('criarToken', 0, 0);
    $mesaComponente->set('novoTokenNome', 'Goblin')->call('criarToken', 0, 0);

    $mesa = $sessao->fresh()->mesa;
    $heroi = $mesa->tokens()->where('nome', 'Herói')->first();
    $goblin = $mesa->tokens()->where('nome', 'Goblin')->first();

    $mesaComponente->call('definirIniciativa', $heroi->id, 10);
    $mesaComponente->call('definirIniciativa', $goblin->id, 18);
    $mesaComponente->call('iniciarCombate'); // começa no goblin (18), rodada 1

    $mesaComponente->call('voltarTurno');
    $mesa->refresh();
    expect($mesa->combate_turno_token_id)->toBe($heroi->id); // voltou pro fim da lista
    expect($mesa->combate_rodada)->toBe(1); // nunca fica menor que 1
});

test('apagar a iniciativa de quem está no turno atual passa a vez sozinho', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesaComponente = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);
    $mesaComponente->set('novoTokenNome', 'Herói')->call('criarToken', 0, 0);
    $mesaComponente->set('novoTokenNome', 'Goblin')->call('criarToken', 0, 0);

    $mesa = $sessao->fresh()->mesa;
    $heroi = $mesa->tokens()->where('nome', 'Herói')->first();
    $goblin = $mesa->tokens()->where('nome', 'Goblin')->first();

    $mesaComponente->call('definirIniciativa', $heroi->id, 10);
    $mesaComponente->call('definirIniciativa', $goblin->id, 18);
    $mesaComponente->call('iniciarCombate'); // começa no goblin

    $mesaComponente->call('definirIniciativa', $goblin->id, null);

    $mesa->refresh();
    expect($goblin->fresh()->iniciativa)->toBeNull();
    expect($mesa->combate_turno_token_id)->toBe($heroi->id);
});

test('excluir o token do turno atual passa a vez antes de apagar', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesaComponente = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);
    $mesaComponente->set('novoTokenNome', 'Herói')->call('criarToken', 0, 0);
    $mesaComponente->set('novoTokenNome', 'Goblin')->call('criarToken', 0, 0);

    $mesa = $sessao->fresh()->mesa;
    $heroi = $mesa->tokens()->where('nome', 'Herói')->first();
    $goblin = $mesa->tokens()->where('nome', 'Goblin')->first();

    $mesaComponente->call('definirIniciativa', $heroi->id, 10);
    $mesaComponente->call('definirIniciativa', $goblin->id, 18);
    $mesaComponente->call('iniciarCombate'); // começa no goblin

    $mesaComponente->call('removerToken', $goblin->id);

    $mesa->refresh();
    expect($mesa->combate_turno_token_id)->toBe($heroi->id);
    expect(\App\Models\MesaToken::find($goblin->id))->toBeNull();
});

test('mudar iniciativa no meio do combate não rouba o turno de quem já está jogando', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesaComponente = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);
    $mesaComponente->set('novoTokenNome', 'Herói')->call('criarToken', 0, 0);
    $mesaComponente->set('novoTokenNome', 'Goblin')->call('criarToken', 0, 0);

    $mesa = $sessao->fresh()->mesa;
    $heroi = $mesa->tokens()->where('nome', 'Herói')->first();
    $goblin = $mesa->tokens()->where('nome', 'Goblin')->first();

    $mesaComponente->call('definirIniciativa', $heroi->id, 10);
    $mesaComponente->call('definirIniciativa', $goblin->id, 18);
    $mesaComponente->call('iniciarCombate'); // começa no goblin (18)

    // sobe a iniciativa do herói pra 20 (maior que a do goblin) no meio do
    // combate -- o turno continua sendo do goblin, ele não perde a vez.
    $mesaComponente->call('definirIniciativa', $heroi->id, 20);

    expect($mesa->fresh()->combate_turno_token_id)->toBe($goblin->id);
});

test('mestre liga a névoa e pinta células pra revelar e ocultar', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesaComponente = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);
    $mesa = $sessao->fresh()->mesa;

    expect($mesa->fog_ativo)->toBeFalse();

    $mesaComponente->call('alternarFog');
    expect($mesa->fresh()->fog_ativo)->toBeTrue();

    // pincel padrão é revelar
    $mesaComponente->call('pintarCelulaFog', 2, 3);
    expect(\App\Models\MesaFogCelula::where('mesa_id', $mesa->id)->where('cel_x', 2)->where('cel_y', 3)->exists())->toBeTrue();

    // troca o pincel pra ocultar e pinta a mesma célula -- some do banco
    $mesaComponente->set('fogPincel', 'ocultar')->call('pintarCelulaFog', 2, 3);
    expect(\App\Models\MesaFogCelula::where('mesa_id', $mesa->id)->where('cel_x', 2)->where('cel_y', 3)->exists())->toBeFalse();
});

test('ocultar tudo apaga todas as células reveladas de uma vez', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesaComponente = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);
    $mesa = $sessao->fresh()->mesa;

    $mesaComponente->call('alternarFog');
    $mesaComponente->call('pintarCelulaFog', 0, 0);
    $mesaComponente->call('pintarCelulaFog', 1, 1);
    expect(\App\Models\MesaFogCelula::where('mesa_id', $mesa->id)->count())->toBe(2);

    $mesaComponente->call('ocultarTudoFog');
    expect(\App\Models\MesaFogCelula::where('mesa_id', $mesa->id)->count())->toBe(0);
});

test('aplicarRetanguloFog com pincel revelar revela o retângulo inteiro, mesmo já todo revelado antes (idempotente)', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesaComponente = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);
    $mesa = $sessao->fresh()->mesa;

    // pincel padrão é 'revelar' -- retângulo 3x3 (0,0)-(2,2) começa todo oculto.
    $mesaComponente->call('aplicarRetanguloFog', 0, 0, 2, 2);
    expect(\App\Models\MesaFogCelula::where('mesa_id', $mesa->id)->count())->toBe(9);

    // repetir a mesma área com o mesmo pincel não inverte nem duplica -- continua revelada.
    $mesaComponente->call('aplicarRetanguloFog', 0, 0, 2, 2);
    expect(\App\Models\MesaFogCelula::where('mesa_id', $mesa->id)->count())->toBe(9);
});

test('aplicarRetanguloFog com pincel ocultar esconde o retângulo inteiro, mesmo com mistura de reveladas e ocultas', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesaComponente = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);
    $mesa = $sessao->fresh()->mesa;

    // só a célula (0,0) já revelada de antemão, dentro de um retângulo 2x2 -- mistura de estados.
    $mesaComponente->call('pintarCelulaFog', 0, 0);

    $mesaComponente->set('fogPincel', 'ocultar')->call('aplicarRetanguloFog', 0, 0, 1, 1);

    // com o pincel 'ocultar', a área inteira termina oculta -- não fica um mix
    // dependendo do estado anterior de cada célula (comportamento antigo, de inverter).
    expect(\App\Models\MesaFogCelula::where('mesa_id', $mesa->id)->where('cel_x', 0)->where('cel_y', 0)->exists())->toBeFalse();
    expect(\App\Models\MesaFogCelula::where('mesa_id', $mesa->id)->where('cel_x', 1)->where('cel_y', 0)->exists())->toBeFalse();
    expect(\App\Models\MesaFogCelula::where('mesa_id', $mesa->id)->where('cel_x', 0)->where('cel_y', 1)->exists())->toBeFalse();
    expect(\App\Models\MesaFogCelula::where('mesa_id', $mesa->id)->where('cel_x', 1)->where('cel_y', 1)->exists())->toBeFalse();
});

test('aplicarRetanguloFog recusa retângulo grande demais', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesaComponente = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);
    $mesa = $sessao->fresh()->mesa;

    $mesaComponente->call('aplicarRetanguloFog', 0, 0, 200, 200)->assertStatus(422);

    // abortou antes de mexer no banco -- nenhuma célula foi criada.
    expect(\App\Models\MesaFogCelula::where('mesa_id', $mesa->id)->count())->toBe(0);
});

test('jogador não pode aplicar retângulo de névoa', function () {
    [, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $this->actingAs($jogadorUser);

    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->call('aplicarRetanguloFog', 0, 0, 1, 1)
        ->assertForbidden();
});

test('jogador não vê token numa célula ainda não revelada, mas mestre vê', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $this->actingAs($mestreUser);

    $mesaMestre = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);
    $mesaMestre->set('novoTokenNome', 'Goblin Escondido')->call('criarToken', 5.5, 5.5);
    $mesaMestre->call('alternarFog'); // ninguém revelado ainda -- tudo escondido

    $mesaMestre->assertSee('Goblin Escondido');

    $this->actingAs($jogadorUser);
    $mesaJogador = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador']);
    $mesaJogador->assertDontSee('Goblin Escondido');
});

test('revelar a célula do token faz o jogador passar a vê-lo', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $this->actingAs($mestreUser);

    $mesaMestre = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);
    $mesaMestre->set('novoTokenNome', 'Goblin')->call('criarToken', 5.5, 5.5);
    $mesaMestre->call('alternarFog');
    $mesaMestre->call('pintarCelulaFog', 5, 5); // célula onde o token caiu (floor(5.5)=5)

    $this->actingAs($jogadorUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->assertSee('Goblin');
});

test('jogador sempre vê o próprio token, mesmo numa célula não revelada', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $this->actingAs($mestreUser);

    $mesaMestre = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);
    $mesaMestre->set('novoTokenNome', 'Meu Herói')->call('criarToken', 2.5, 2.5);
    $mesa = $sessao->fresh()->mesa;
    $token = $mesa->tokens()->where('nome', 'Meu Herói')->first();
    $token->update(['controlado_por_jogador_id' => $jogadorUser->jogador->id]);

    $mesaMestre->call('alternarFog'); // nada revelado

    $this->actingAs($jogadorUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->assertSee('Meu Herói');
});

test('com a névoa desligada todo mundo vê tudo normalmente', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $this->actingAs($mestreUser);

    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('novoTokenNome', 'Goblin')->call('criarToken', 5.5, 5.5);

    $this->actingAs($jogadorUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->assertSee('Goblin'); // fog_ativo é false por padrão
});

test('jogador não pode mexer na névoa de guerra', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $this->actingAs($mestreUser);

    $this->actingAs($jogadorUser);

    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->call('alternarFog')->assertForbidden();
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->call('pintarCelulaFog', 0, 0)->assertForbidden();
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->call('ocultarTudoFog')->assertForbidden();
});

test('mestre salva uma seleção como grupo nomeado e revela/oculta tudo de uma vez', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $this->actingAs($mestreUser);

    $mesaComponente = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);
    $mesaComponente->set('novoTokenNome', 'Goblin')->call('criarToken', 2.5, 2.5);
    $mesaComponente->call('alternarFog'); // tudo escondido

    $mesaComponente->call('criarGrupoFog', 'Sala de Estar', [[2, 2], [3, 2], [2, 3], [3, 3]]);

    $mesa = $sessao->fresh()->mesa;
    $grupo = \App\Models\MesaFogGrupo::where('mesa_id', $mesa->id)->where('nome', 'Sala de Estar')->first();
    expect($grupo)->not->toBeNull();
    expect($grupo->celulas()->count())->toBe(4);

    // a criação do grupo não revela nada sozinha
    $this->actingAs($jogadorUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->assertDontSee('Goblin');

    // revelar o grupo inteiro de uma vez revela a célula do token (2,2)
    $this->actingAs($mestreUser);
    $mesaComponente->call('alternarGrupoFog', $grupo->id, true);
    expect(\App\Models\MesaFogCelula::where('mesa_id', $mesa->id)->count())->toBe(4);

    $this->actingAs($jogadorUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->assertSee('Goblin');

    // ocultar o grupo inteiro de novo apaga as 4 células
    $this->actingAs($mestreUser);
    $mesaComponente->call('alternarGrupoFog', $grupo->id, false);
    expect(\App\Models\MesaFogCelula::where('mesa_id', $mesa->id)->count())->toBe(0);
});

test('excluir grupo de névoa apaga só o atalho, não mexe no estado das células', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesaComponente = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);
    $mesaComponente->call('alternarFog');
    $mesaComponente->call('criarGrupoFog', 'Cozinha', [[0, 0]]);

    $mesa = $sessao->fresh()->mesa;
    $grupo = \App\Models\MesaFogGrupo::where('mesa_id', $mesa->id)->first();

    $mesaComponente->call('alternarGrupoFog', $grupo->id, true);
    expect(\App\Models\MesaFogCelula::where('mesa_id', $mesa->id)->count())->toBe(1);

    $mesaComponente->call('excluirGrupoFog', $grupo->id);
    expect(\App\Models\MesaFogGrupo::find($grupo->id))->toBeNull();
    // a célula continua revelada -- excluir o grupo não desfaz a revelação
    expect(\App\Models\MesaFogCelula::where('mesa_id', $mesa->id)->count())->toBe(1);
});

test('criar grupo com nome vazio ou sem células não salva nada', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesaComponente = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);
    $mesaComponente->call('criarGrupoFog', '   ', [[0, 0]]);
    $mesaComponente->call('criarGrupoFog', 'Grupo vazio', []);

    expect(\App\Models\MesaFogGrupo::count())->toBe(0);
});

test('criar grupo de nevoa com mais de 10000 celulas retorna 422 sem salvar nada', function () {
    // mesmo teto de aplicarRetanguloFog() -- criarGrupoFog() recebe as
    // células direto do cliente sem limite nenhum, diferente do retângulo
    // que já validava a área.
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $celulas = [];
    for ($i = 0; $i < 10001; $i++) {
        $celulas[] = [$i, 0];
    }

    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->call('criarGrupoFog', 'Grupo enorme', $celulas)
        ->assertStatus(422);

    expect(\App\Models\MesaFogGrupo::count())->toBe(0);
});

test('jogador não pode gerenciar grupos de névoa', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $this->actingAs($mestreUser);

    $grupo = \App\Models\MesaFogGrupo::create(['mesa_id' => $sessao->mesa()->create(['nome' => 'S1'])->id, 'nome' => 'Grupo']);

    $this->actingAs($jogadorUser);

    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->call('criarGrupoFog', 'Hack', [[0, 0]])->assertForbidden();
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->call('alternarGrupoFog', $grupo->id, true)->assertForbidden();
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->call('excluirGrupoFog', $grupo->id)->assertForbidden();
});

test('mestre desenha uma parede e ela aparece pro jogador só onde a névoa foi revelada', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $this->actingAs($mestreUser);

    $mesaComponente = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);
    $mesaComponente->call('criarParede', 0, 0, 4, 0);

    $mesa = $sessao->fresh()->mesa;
    expect($mesa->paredes()->count())->toBe(1);

    $parede = $mesa->paredes()->first();
    expect((float) $parede->x1)->toBe(0.0);
    expect((float) $parede->x2)->toBe(4.0);
});

test('parede com início e fim iguais (clique sem arrastar) não é criada', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->call('criarParede', 3, 3, 3, 3);

    expect($sessao->fresh()->mesa->paredes()->count())->toBe(0);
});

test('mestre remove uma parede e limpa todas de uma vez', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesaComponente = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);
    $mesaComponente->call('criarParede', 0, 0, 1, 0);
    $mesaComponente->call('criarParede', 1, 0, 1, 1);

    $mesa = $sessao->fresh()->mesa;
    expect($mesa->paredes()->count())->toBe(2);

    $primeira = $mesa->paredes()->first();
    $mesaComponente->call('removerParede', $primeira->id);
    expect($mesa->paredes()->count())->toBe(1);

    $mesaComponente->call('limparParedes');
    expect($mesa->paredes()->count())->toBe(0);
});

test('jogador não pode criar, remover nem limpar paredes', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $this->actingAs($mestreUser);
    $mesa = $sessao->mesa()->create(['nome' => 'S1']);
    $parede = $mesa->paredes()->create(['x1' => 0, 'y1' => 0, 'x2' => 1, 'y2' => 0]);

    $this->actingAs($jogadorUser);

    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->call('criarParede', 0, 0, 1, 0)->assertForbidden();
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->call('removerParede', $parede->id)->assertForbidden();
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->call('limparParedes')->assertForbidden();
});

test('mestre cria uma porta em vez de parede comum ao ligar desenhandoComoPorta', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $this->actingAs($mestreUser);

    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('desenhandoComoPorta', true)
        ->call('criarParede', 0, 0, 1, 0);

    $parede = $sessao->fresh()->mesa->paredes()->first();
    expect($parede->eh_porta)->toBeTrue();
    expect($parede->aberta)->toBeFalse();
});

test('mestre abre e fecha uma porta a qualquer momento, mesmo sem token perto', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $mesa = $sessao->mesa()->create(['nome' => 'S1']);
    $porta = $mesa->paredes()->create(['x1' => 0, 'y1' => 0, 'x2' => 1, 'y2' => 0, 'eh_porta' => true]);

    $this->actingAs($mestreUser);
    $mesaComponente = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);

    $mesaComponente->call('alternarPorta', $porta->id)->assertOk();
    expect($porta->fresh()->aberta)->toBeTrue();

    $mesaComponente->call('alternarPorta', $porta->id)->assertOk();
    expect($porta->fresh()->aberta)->toBeFalse();
});

test('jogador com token perto da porta consegue abrir', function () {
    [, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $mesa = $sessao->mesa()->create(['nome' => 'S1']);
    $porta = $mesa->paredes()->create(['x1' => 0, 'y1' => 0, 'x2' => 1, 'y2' => 0, 'eh_porta' => true]);

    $mesa->tokens()->create([
        'nome' => 'Meu Herói', 'pos_x' => 0.5, 'pos_y' => 1.0, // 1 unidade da porta -- dentro do alcance
        'controlado_por_jogador_id' => $jogadorUser->jogador->id,
    ]);

    $this->actingAs($jogadorUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->call('alternarPorta', $porta->id)
        ->assertOk();

    expect($porta->fresh()->aberta)->toBeTrue();
});

test('jogador abrir a porta já revela na hora o que ficou visível do outro lado, sem precisar mover o token de novo', function () {
    [, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $mesa = $sessao->mesa()->create(['nome' => 'S1', 'fog_ativo' => true]);

    // porta vertical em x=3, token do jogador bem perto dela (x=2.5,
    // dentro do alcance de 1.5) -- uma célula bem além (x=5) só fica
    // visível quando a porta abre.
    $porta = $mesa->paredes()->create(['x1' => 3, 'y1' => -10, 'x2' => 3, 'y2' => 10, 'eh_porta' => true]);
    $mesa->tokens()->create([
        'nome' => 'Meu Herói', 'pos_x' => 2.5, 'pos_y' => 0.5,
        'controlado_por_jogador_id' => $jogadorUser->jogador->id,
    ]);

    $this->actingAs($jogadorUser);
    expect($mesa->fogCelulas()->where('cel_x', 5)->where('cel_y', 0)->exists())->toBeFalse();

    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->call('alternarPorta', $porta->id);

    expect($porta->fresh()->aberta)->toBeTrue();
    // nenhum moverToken() depois de abrir -- a revelação já acontece
    // dentro do próprio alternarPorta().
    expect($mesa->fogCelulas()->where('cel_x', 5)->where('cel_y', 0)->exists())->toBeTrue();
});

test('fechar a porta de novo não esconde o que já foi revelado', function () {
    [, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $mesa = $sessao->mesa()->create(['nome' => 'S1', 'fog_ativo' => true]);

    $porta = $mesa->paredes()->create(['x1' => 3, 'y1' => -10, 'x2' => 3, 'y2' => 10, 'eh_porta' => true]);
    $mesa->tokens()->create([
        'nome' => 'Meu Herói', 'pos_x' => 2.5, 'pos_y' => 0.5,
        'controlado_por_jogador_id' => $jogadorUser->jogador->id,
    ]);

    $this->actingAs($jogadorUser);
    $mesaComponente = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador']);

    $mesaComponente->call('alternarPorta', $porta->id); // abre -- revela
    expect($mesa->fogCelulas()->where('cel_x', 5)->where('cel_y', 0)->exists())->toBeTrue();

    $mesaComponente->call('alternarPorta', $porta->id); // fecha de novo
    expect($porta->fresh()->aberta)->toBeFalse();
    expect($mesa->fogCelulas()->where('cel_x', 5)->where('cel_y', 0)->exists())->toBeTrue();
});

test('mestre abrir a porta não dispara revelarVisaoDoToken (sem token de jogador associado à ação)', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $mesa = $sessao->mesa()->create(['nome' => 'S1', 'fog_ativo' => true]);

    $porta = $mesa->paredes()->create(['x1' => 3, 'y1' => -10, 'x2' => 3, 'y2' => 10, 'eh_porta' => true]);
    $mesa->tokens()->create([
        'nome' => 'Meu Herói', 'pos_x' => 2.5, 'pos_y' => 0.5,
        'controlado_por_jogador_id' => $jogadorUser->jogador->id,
    ]);

    $this->actingAs($mestreUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->call('alternarPorta', $porta->id);

    expect($porta->fresh()->aberta)->toBeTrue();
    // mestre nunca revela automaticamente (mesma regra de moverToken) --
    // só o próprio jogador abrindo dispara a revelação pelo token dele.
    expect($mesa->fogCelulas()->where('cel_x', 5)->where('cel_y', 0)->exists())->toBeFalse();
});

test('jogador com token longe da porta não consegue abrir', function () {
    [, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $mesa = $sessao->mesa()->create(['nome' => 'S1']);
    $porta = $mesa->paredes()->create(['x1' => 0, 'y1' => 0, 'x2' => 1, 'y2' => 0, 'eh_porta' => true]);

    $mesa->tokens()->create([
        'nome' => 'Meu Herói', 'pos_x' => 50.0, 'pos_y' => 50.0, // bem longe
        'controlado_por_jogador_id' => $jogadorUser->jogador->id,
    ]);

    $this->actingAs($jogadorUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->call('alternarPorta', $porta->id);

    expect($porta->fresh()->aberta)->toBeFalse();
});

test('alternarPorta numa parede comum (não porta) é rejeitado', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $mesa = $sessao->mesa()->create(['nome' => 'S1']);
    $parede = $mesa->paredes()->create(['x1' => 0, 'y1' => 0, 'x2' => 1, 'y2' => 0]);

    $this->actingAs($mestreUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->call('alternarPorta', $parede->id)
        ->assertStatus(422);

    expect($parede->fresh()->aberta)->toBeFalse();
});

test('porta aberta não bloqueia a revelação automática de visão, fechada continua bloqueando', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $mesa = $sessao->mesa()->create(['nome' => 'S1', 'fog_ativo' => true]);

    // porta vertical em x=3, separando o token (que vai ficar em x<3) de
    // uma célula bem além dela (x=5).
    $porta = $mesa->paredes()->create(['x1' => 3, 'y1' => -10, 'x2' => 3, 'y2' => 10, 'eh_porta' => true]);
    $token = $mesa->tokens()->create([
        'nome' => 'Meu Herói', 'controlado_por_jogador_id' => $jogadorUser->jogador->id,
    ]);

    $this->actingAs($jogadorUser);
    $mesaJogador = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador']);

    // porta FECHADA (padrão) -- bloqueia, célula do outro lado não é revelada.
    $mesaJogador->call('moverToken', $token->id, 0.2, 0.9);
    expect($mesa->fogCelulas()->where('cel_x', 5)->where('cel_y', 0)->exists())->toBeFalse();

    // mestre abre a porta (sem restrição de distância) -- token do
    // jogador continua longe dela, então usar o próprio jogador aqui só
    // testaria de novo o alcance já coberto acima; o foco deste teste é
    // a integração com a linha de visão.
    $this->actingAs($mestreUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->call('alternarPorta', $porta->id);
    expect($porta->fresh()->aberta)->toBeTrue();

    $this->actingAs($jogadorUser);
    $mesaJogador->call('moverToken', $token->id, 0.2, 0.9);
    expect($mesa->fogCelulas()->where('cel_x', 5)->where('cel_y', 0)->exists())->toBeTrue();
});

test('selecionarTipoDeParede alterna entre parede/porta/janela sem deixar 2 flags ligados juntos', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $this->actingAs($mestreUser);

    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->call('selecionarTipoDeParede', 'janela')
        ->assertSet('desenhandoComoJanela', true)
        ->assertSet('desenhandoComoPorta', false)
        ->call('selecionarTipoDeParede', 'porta')
        ->assertSet('desenhandoComoJanela', false)
        ->assertSet('desenhandoComoPorta', true)
        ->call('selecionarTipoDeParede', 'normal')
        ->assertSet('desenhandoComoJanela', false)
        ->assertSet('desenhandoComoPorta', false);
});

test('mestre cria uma janela em vez de parede comum ao ligar desenhandoComoJanela', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $this->actingAs($mestreUser);

    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('desenhandoComoJanela', true)
        ->call('criarParede', 0, 0, 1, 0);

    $parede = $sessao->fresh()->mesa->paredes()->first();
    expect($parede->eh_janela)->toBeTrue();
    expect($parede->eh_porta)->toBeFalse();
});

test('janela nunca bloqueia a revelação automática de visão -- não precisa de alternarPorta', function () {
    [, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $mesa = $sessao->mesa()->create(['nome' => 'S1', 'fog_ativo' => true]);

    // janela vertical em x=3, separando o token (que vai ficar em x<3) de
    // uma célula bem além dela (x=5) -- diferente da porta, não precisa de
    // nenhuma ação pra "abrir": já nasce transparente pra visão.
    $mesa->paredes()->create(['x1' => 3, 'y1' => -10, 'x2' => 3, 'y2' => 10, 'eh_janela' => true]);
    $token = $mesa->tokens()->create([
        'nome' => 'Meu Herói', 'controlado_por_jogador_id' => $jogadorUser->jogador->id,
    ]);

    $this->actingAs($jogadorUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->call('moverToken', $token->id, 0.2, 0.9);

    expect($mesa->fogCelulas()->where('cel_x', 5)->where('cel_y', 0)->exists())->toBeTrue();
});

test('alternarPorta numa janela é rejeitado -- janela não tem estado aberta/fechada', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $mesa = $sessao->mesa()->create(['nome' => 'S1']);
    $janela = $mesa->paredes()->create(['x1' => 0, 'y1' => 0, 'x2' => 1, 'y2' => 0, 'eh_janela' => true]);

    $this->actingAs($mestreUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->call('alternarPorta', $janela->id)->assertStatus(422);
});

test('mestre carimba a própria estrutura na mesa, deslocando cada segmento pro ponto clicado', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $mesa = $sessao->mesa()->create(['nome' => 'S1']);

    $estrutura = $mestreUser->mestre->estruturas()->create(['nome' => 'Casinha', 'grid_tipo' => 'quadrado']);
    $estrutura->paredes()->create(['x1' => 0, 'y1' => 0, 'x2' => 2, 'y2' => 0]);
    $estrutura->paredes()->create(['x1' => 2, 'y1' => 0, 'x2' => 2, 'y2' => 2, 'eh_porta' => true]);
    $estrutura->paredes()->create(['x1' => 0, 'y1' => 2, 'x2' => 2, 'y2' => 2, 'eh_janela' => true]);

    $this->actingAs($mestreUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->call('posicionarEstrutura', $estrutura->id, 10, 20);

    $paredesNaMesa = $mesa->fresh()->paredes()->orderBy('x1')->get();
    expect($paredesNaMesa)->toHaveCount(3);

    $comum = $paredesNaMesa->firstWhere('x1', 10.0);
    expect($comum)->not->toBeNull();
    expect([$comum->y1, $comum->x2, $comum->y2])->toBe([20.0, 12.0, 20.0]);
    expect($comum->eh_porta)->toBeFalse();
    expect($comum->eh_janela)->toBeFalse();

    $porta = $paredesNaMesa->firstWhere('eh_porta', true);
    expect($porta)->not->toBeNull();
    expect([$porta->x1, $porta->y1, $porta->x2, $porta->y2])->toBe([12.0, 20.0, 12.0, 22.0]);
    // porta recém-carimbada sempre nasce fechada, mesmo que a
    // EstruturaParede de origem não tenha esse campo (aberta é estado de
    // jogo em andamento, não faz parte do molde salvo).
    expect($porta->aberta)->toBeFalse();

    $janela = $paredesNaMesa->firstWhere('eh_janela', true);
    expect($janela)->not->toBeNull();
    expect([$janela->x1, $janela->y1, $janela->x2, $janela->y2])->toBe([10.0, 22.0, 12.0, 22.0]);
});

test('mestre carimba estrutura pública de outro mestre', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $mesa = $sessao->mesa()->create(['nome' => 'S1']);

    $outroMestre = User::factory()->create();
    $estruturaPublica = $outroMestre->mestre->estruturas()->create(['nome' => 'Pública', 'grid_tipo' => 'quadrado', 'publico' => true]);
    $estruturaPublica->paredes()->create(['x1' => 0, 'y1' => 0, 'x2' => 1, 'y2' => 0]);

    $this->actingAs($mestreUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->call('posicionarEstrutura', $estruturaPublica->id, 5, 5);

    expect($mesa->fresh()->paredes()->count())->toBe(1);
});

test('mestre não consegue carimbar estrutura privada de outro mestre', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $mesa = $sessao->mesa()->create(['nome' => 'S1']);

    $outroMestre = User::factory()->create();
    $estruturaPrivada = $outroMestre->mestre->estruturas()->create(['nome' => 'Privada', 'grid_tipo' => 'quadrado', 'publico' => false]);
    $estruturaPrivada->paredes()->create(['x1' => 0, 'y1' => 0, 'x2' => 1, 'y2' => 0]);

    $this->actingAs($mestreUser);
    $mesaComponente = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);

    expect(fn () => $mesaComponente->call('posicionarEstrutura', $estruturaPrivada->id, 5, 5))
        ->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);

    expect($mesa->fresh()->paredes()->count())->toBe(0);
});

test('jogador não pode carimbar estrutura na mesa', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $mesa = $sessao->mesa()->create(['nome' => 'S1']);

    $estrutura = $mestreUser->mestre->estruturas()->create(['nome' => 'Casinha', 'grid_tipo' => 'quadrado']);
    $estrutura->paredes()->create(['x1' => 0, 'y1' => 0, 'x2' => 1, 'y2' => 0]);

    $this->actingAs($jogadorUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->call('posicionarEstrutura', $estrutura->id, 5, 5)->assertForbidden();

    expect($mesa->fresh()->paredes()->count())->toBe(0);
});

test('carimbar a mesma estrutura duas vezes ADICIONA, não substitui as paredes já existentes', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $mesa = $sessao->mesa()->create(['nome' => 'S1']);
    $mesa->paredes()->create(['x1' => 100, 'y1' => 100, 'x2' => 101, 'y2' => 100]);

    $estrutura = $mestreUser->mestre->estruturas()->create(['nome' => 'Casinha', 'grid_tipo' => 'quadrado']);
    $estrutura->paredes()->create(['x1' => 0, 'y1' => 0, 'x2' => 1, 'y2' => 0]);

    $this->actingAs($mestreUser);
    $mesaComponente = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);
    $mesaComponente->call('posicionarEstrutura', $estrutura->id, 0, 0);
    $mesaComponente->call('posicionarEstrutura', $estrutura->id, 10, 10);

    // a parede original (100,100) + 2 carimbos da mesma estrutura = 3.
    expect($mesa->fresh()->paredes()->count())->toBe(3);
});

test('mestre cria uma régua (linha) e ela aparece na mesa', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $this->actingAs($mestreUser);

    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->call('criarDesenho', 'linha', ['x1' => 0, 'y1' => 0, 'x2' => 4, 'y2' => 0, 'largura' => 1], false);

    $mesa = $sessao->fresh()->mesa;
    expect($mesa->desenhos()->count())->toBe(1);

    $desenho = $mesa->desenhos()->first();
    expect($desenho->tipo)->toBe('linha');
    expect($desenho->autor_tipo)->toBe('mestre');
    expect($desenho->autor_user_id)->toBe($mestreUser->id);
});

test('jogador também pode criar régua (círculo) -- diferente de paredes, isso não é exclusivo do mestre', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $this->actingAs($jogadorUser);

    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->call('criarDesenho', 'circulo', ['origemX' => 2, 'origemY' => 2, 'raio' => 3], true)
        ->assertOk();

    $mesa = $sessao->fresh()->mesa;
    expect($mesa->desenhos()->count())->toBe(1);

    $desenho = $mesa->desenhos()->first();
    expect($desenho->tipo)->toBe('circulo');
    expect($desenho->autor_tipo)->toBe('jogador');
    expect($desenho->autor_user_id)->toBe($jogadorUser->id);
    expect($desenho->persistente)->toBeTrue();
});

test('jogador remove a própria régua, mas não a de outro jogador nem a do mestre -- mestre remove qualquer uma', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $mesa = $sessao->mesa()->create(['nome' => 'S1']);

    $outroJogadorUser = User::factory()->create();
    CampanhaJogador::create(['campanha_id' => $campanha->id, 'jogador_id' => $outroJogadorUser->jogador->id]);

    $desenhoDoJogador = $mesa->desenhos()->create([
        'autor_user_id' => $jogadorUser->id, 'autor_nome' => $jogadorUser->name, 'autor_tipo' => 'jogador',
        'tipo' => 'circulo', 'dados' => ['origemX' => 0, 'origemY' => 0, 'raio' => 1], 'persistente' => true,
    ]);
    $desenhoDoMestre = $mesa->desenhos()->create([
        'autor_user_id' => $mestreUser->id, 'autor_nome' => $mestreUser->name, 'autor_tipo' => 'mestre',
        'tipo' => 'circulo', 'dados' => ['origemX' => 0, 'origemY' => 0, 'raio' => 1], 'persistente' => true,
    ]);

    // outro jogador não remove nem a do primeiro jogador, nem a do mestre.
    $this->actingAs($outroJogadorUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->call('removerDesenho', $desenhoDoJogador->id)->assertForbidden();
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->call('removerDesenho', $desenhoDoMestre->id)->assertForbidden();
    expect($mesa->desenhos()->count())->toBe(2);

    // dono remove a própria.
    $this->actingAs($jogadorUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->call('removerDesenho', $desenhoDoJogador->id)->assertOk();
    expect($mesa->desenhos()->count())->toBe(1);

    // mestre remove a de qualquer um (override).
    $this->actingAs($mestreUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->call('removerDesenho', $desenhoDoMestre->id)->assertOk();
    expect($mesa->desenhos()->count())->toBe(0);
});

test('só o mestre pode limpar todos os desenhos de uma vez', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $mesa = $sessao->mesa()->create(['nome' => 'S1']);
    $mesa->desenhos()->create([
        'autor_user_id' => $jogadorUser->id, 'autor_nome' => $jogadorUser->name, 'autor_tipo' => 'jogador',
        'tipo' => 'circulo', 'dados' => ['origemX' => 0, 'origemY' => 0, 'raio' => 1], 'persistente' => true,
    ]);

    $this->actingAs($jogadorUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->call('limparTodosDesenhos')->assertForbidden();
    expect($mesa->desenhos()->count())->toBe(1);

    $this->actingAs($mestreUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->call('limparTodosDesenhos')->assertOk();
    expect($mesa->desenhos()->count())->toBe(0);
});

test('criarDesenho rejeita tipo fora da lista permitida e dados não numéricos/absurdos', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $this->actingAs($mestreUser);

    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->call('criarDesenho', 'triangulo', ['x' => 1], false)
        ->assertStatus(422);

    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->call('criarDesenho', 'circulo', ['origemX' => 0, 'origemY' => 0, 'raio' => 'abacate'], false)
        ->assertStatus(422);

    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->call('criarDesenho', 'circulo', ['origemX' => 0, 'origemY' => 0, 'raio' => 999999], false)
        ->assertStatus(422);

    expect($sessao->fresh()->mesa->desenhos()->count())->toBe(0);
});

test('jogador não pode mexer no rastreador de iniciativa', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $this->actingAs($mestreUser);

    $mesaMestre = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);
    $mesaMestre->set('novoTokenNome', 'Herói')->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();

    $this->actingAs($jogadorUser);

    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->call('definirIniciativa', $token->id, 15)->assertForbidden();
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->call('iniciarCombate')->assertForbidden();
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->call('avancarTurno')->assertForbidden();
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->call('voltarTurno')->assertForbidden();
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->call('encerrarCombate')->assertForbidden();
});

test('mestre carrega um layout salvo na mesa da sessão (fundo, grid, paredes e salas)', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $layout = $mestreUser->mestre->mesaLayouts()->create([
        'nome' => 'Taverna', 'grid_tipo' => 'hexagonal', 'imagem_fundo' => 'layouts-fundos/taverna.png',
    ]);
    $layout->paredes()->create(['x1' => 0, 'y1' => 0, 'x2' => 3, 'y2' => 0]);
    $grupo = $layout->grupos()->create(['nome' => 'Salão']);
    $grupo->celulas()->create(['cel_x' => 1, 'cel_y' => 1]);
    $grupo->celulas()->create(['cel_x' => 2, 'cel_y' => 1]);

    $mesaComponente = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);
    $mesaComponente->call('carregarLayoutSalvo', $layout->id);

    $mesa = $sessao->fresh()->mesa;
    expect($mesa->grid_tipo)->toBe('hexagonal');
    expect($mesa->imagem_fundo)->toBe('layouts-fundos/taverna.png');
    expect($mesa->paredes()->count())->toBe(1);
    expect($mesa->paredes()->first()->x2)->toBe(3.0);

    $grupoNaMesa = $mesa->fogGrupos()->where('nome', 'Salão')->first();
    expect($grupoNaMesa)->not->toBeNull();
    expect($grupoNaMesa->celulas()->count())->toBe(2);
});

test('carregar layout não mexe em token, névoa revelada nem chat -- só o mapa', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesaComponente = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);
    $mesaComponente->set('novoTokenNome', 'Herói')->call('criarToken', 0, 0);
    $mesaComponente->call('alternarFog');
    $mesaComponente->call('pintarCelulaFog', 0, 0);
    $mesaComponente->set('novaMensagem', 'oi pessoal')->call('enviarMensagem');

    $layout = $mestreUser->mestre->mesaLayouts()->create(['nome' => 'Outro Mapa', 'grid_tipo' => 'quadrado']);

    $mesaComponente->call('carregarLayoutSalvo', $layout->id);

    $mesa = $sessao->fresh()->mesa;
    expect($mesa->tokens()->count())->toBe(1); // token continua
    expect($mesa->fog_ativo)->toBeTrue(); // estado de revelação não muda
    expect($mesa->fogCelulas()->count())->toBe(1);
    expect(ChatMensagem::where('sessao_id', $sessao->id)->count())->toBe(1);
});

test('mestre não pode carregar layout privado de outro mestre, mas pode carregar um público', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);

    $outroMestre = User::factory()->create();
    $layoutPrivado = $outroMestre->mestre->mesaLayouts()->create(['nome' => 'Privado', 'grid_tipo' => 'hexagonal', 'publico' => false]);
    $layoutPublico = $outroMestre->mestre->mesaLayouts()->create(['nome' => 'Público', 'grid_tipo' => 'hexagonal', 'publico' => true]);

    $this->actingAs($mestreUser);
    $mesaComponente = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);

    expect(fn () => $mesaComponente->call('carregarLayoutSalvo', $layoutPrivado->id))->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);

    $mesaComponente->call('carregarLayoutSalvo', $layoutPublico->id);
    expect($sessao->fresh()->mesa->grid_tipo)->toBe('hexagonal');
});

test('jogador não pode carregar layout na mesa', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);

    $layout = $mestreUser->mestre->mesaLayouts()->create(['nome' => 'Mapa', 'grid_tipo' => 'quadrado']);

    $this->actingAs($jogadorUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->call('carregarLayoutSalvo', $layout->id)->assertForbidden();
});

// ── token "personagem" (Gap 6 -- Ficha → MesaToken) ─────────────────────────

test('mestre cria token personagem a partir de uma ficha do elenco', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $ficha = criarFichaVinculadaNaCampanha($campanha, $jogadorUser);
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('novoTokenTipo', 'jogador')
        ->set('novoTokenFichaId', $ficha->id)
        ->call('criarToken', 0, 0);

    $token = $sessao->fresh()->mesa->tokens()->first();
    expect($token)->not->toBeNull()
        ->and($token->nome)->toBe('Herói') // sem nome digitado, usa o da ficha
        ->and($token->ficha_id)->toBe($ficha->id)
        ->and($token->ehPersonagem())->toBeTrue()
        ->and($token->controlado_por_jogador_id)->toBe($jogadorUser->jogador->id)
        ->and($token->modulo_conteudo_id)->toBeNull()
        ->and($token->atributos_json)->toBeNull();
});

test('dono da ficha move o token personagem sem precisar de atribuicao manual', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $ficha = criarFichaVinculadaNaCampanha($campanha, $jogadorUser);
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $this->actingAs($mestreUser);

    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('novoTokenTipo', 'jogador')->set('novoTokenFichaId', $ficha->id)->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();

    $this->actingAs($jogadorUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->call('moverToken', $token->id, 5.0, 5.0)
        ->assertOk();
});

test('outro jogador nao move o token personagem de quem nao e dono', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $ficha = criarFichaVinculadaNaCampanha($campanha, $jogadorUser);
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $this->actingAs($mestreUser);

    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('novoTokenTipo', 'jogador')->set('novoTokenFichaId', $ficha->id)->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();

    $outroJogadorUser = User::factory()->create();
    CampanhaJogador::create(['campanha_id' => $campanha->id, 'jogador_id' => $outroJogadorUser->jogador->id]);

    $this->actingAs($outroJogadorUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->call('moverToken', $token->id, 5.0, 5.0)
        ->assertForbidden();
});

test('nao deixa criar token personagem com ficha fora do elenco desta campanha', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $outroJogadorUser = User::factory()->create(); // nunca entrou nesta campanha
    $fichaFora = $outroJogadorUser->jogador->fichas()->create(['sistema_id' => $campanha->sistema_id, 'nome' => 'Estranho']);
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('novoTokenTipo', 'jogador')
        ->set('novoTokenFichaId', $fichaFora->id);

    expect(fn () => $mesa->call('criarToken', 0, 0))
        ->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);

    expect($sessao->fresh()->mesa->tokens()->count())->toBe(0);
});

test('painel do token personagem mostra atributo calculado por formula ao vivo', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $atributos = Modulo::create(['sistema_id' => $campanha->sistema_id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $destreza = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Destreza', 'tipo' => 'numero', 'ordem' => 1]);
    $modificador = Campo::create([
        'modulo_id' => $atributos->id, 'nome' => 'Modificador de Destreza', 'tipo' => 'numero', 'ordem' => 2,
        'modo' => 'formula', 'formula' => 'piso((destreza - 10) / 2)', 'formula_travada' => true,
    ]);
    $ficha = criarFichaVinculadaNaCampanha($campanha, $jogadorUser);
    FichaCampo::create(['ficha_id' => $ficha->id, 'campo_id' => $destreza->id, 'valor' => '16']);
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('novoTokenTipo', 'jogador')->set('novoTokenFichaId', $ficha->id)->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();

    $mesa->call('abrirToken', $token->id);

    expect($mesa->viewData('dadosFichaToken')['valores'][$modificador->id]['maximo'])->toBe(3.0);
});

test('painel do token personagem também mostra os módulos catálogo (habilidades, itens...) que ele já escolheu', function () {
    // usuário: "poderia fazer aparecer os outros modulos tbm como
    // habilidades, itens, etc..." -- até aqui o painel só mostrava
    // Atributos da ficha (papel=ficha), nada de catálogo nenhum.
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $habilidades = Modulo::create(['sistema_id' => $campanha->sistema_id, 'nome' => 'Habilidades', 'papel' => 'catalogo']);
    $campoDano = Campo::create(['modulo_id' => $habilidades->id, 'nome' => 'Dano', 'tipo' => 'texto', 'ordem' => 1]);
    $bolaDeFogo = ModuloConteudo::create([
        'modulo_id' => $habilidades->id, 'criador_id' => $campanha->sistema->criador_id, 'nome' => 'Bola de Fogo',
        'visibilidade' => 'publico', 'descricao' => 'Uma explosão de fogo numa área.', 'data_json' => [$campoDano->id => '8d6'],
    ]);
    $ficha = criarFichaVinculadaNaCampanha($campanha, $jogadorUser);
    $ficha->conteudos()->attach($bolaDeFogo->id);
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('novoTokenTipo', 'jogador')->set('novoTokenFichaId', $ficha->id)->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();

    $mesa->call('abrirToken', $token->id)
        ->assertSee('Habilidades')
        ->assertSee('Bola de Fogo')
        ->assertSee('Uma explosão de fogo numa área.') // painel "ver tudo", já no HTML (só escondido via x-cloak)
        ->assertSee('8d6');
});

test('painel do token personagem não mostra módulo catálogo sem nenhum item escolhido (sem poluir o painel)', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    Modulo::create(['sistema_id' => $campanha->sistema_id, 'nome' => 'Magias', 'papel' => 'catalogo']);
    $ficha = criarFichaVinculadaNaCampanha($campanha, $jogadorUser);
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('novoTokenTipo', 'jogador')->set('novoTokenFichaId', $ficha->id)->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();

    $mesa->call('abrirToken', $token->id)->assertDontSee('Magias');
});

test('painel do token personagem não mostra módulo catálogo marcado "só pro mestre" (mesma regra da ficha de verdade)', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $segredos = Modulo::create(['sistema_id' => $campanha->sistema_id, 'nome' => 'Segredos do Mestre', 'papel' => 'catalogo', 'visivel_para_jogador' => false]);
    $conteudo = ModuloConteudo::create(['modulo_id' => $segredos->id, 'criador_id' => $campanha->sistema->criador_id, 'nome' => 'Pacto Sombrio', 'visibilidade' => 'publico']);
    $ficha = criarFichaVinculadaNaCampanha($campanha, $jogadorUser);
    $ficha->conteudos()->attach($conteudo->id);
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('novoTokenTipo', 'jogador')->set('novoTokenFichaId', $ficha->id)->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();

    $mesa->call('abrirToken', $token->id)->assertDontSee('Segredos do Mestre')->assertDontSee('Pacto Sombrio');
});

test('ajustar recurso pelo token reflete na FichaEditor da mesma ficha', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $atributos = Modulo::create(['sistema_id' => $campanha->sistema_id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $vida = Campo::create([
        'modulo_id' => $atributos->id, 'nome' => 'Vida', 'tipo' => 'numero', 'ordem' => 1, 'rastreia_atual' => true,
    ]);
    $ficha = criarFichaVinculadaNaCampanha($campanha, $jogadorUser);
    FichaCampo::create(['ficha_id' => $ficha->id, 'campo_id' => $vida->id, 'valor' => '20']);
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('novoTokenTipo', 'jogador')->set('novoTokenFichaId', $ficha->id)->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();

    $mesa->call('abrirToken', $token->id)->call('ajustarRecursoTokenFicha', $vida->id, -8.0);

    expect(FichaCampo::where('ficha_id', $ficha->id)->where('campo_id', $vida->id)->first()->valor_atual)->toBe('12');

    // a MESMA ficha, olhada por FichaEditor, enxerga o mesmo valor -- fonte
    // única de verdade, não um fork independente no token.
    $this->actingAs($jogadorUser);
    $editor = Livewire::test(\App\Livewire\Jogador\FichaEditor::class, ['ficha' => $ficha]);
    expect($editor->get('valoresAtuais')[$vida->id])->toBe('12');
});

test('ajustar recurso via token nao grava em atributos_json', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $atributos = Modulo::create(['sistema_id' => $campanha->sistema_id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $vida = Campo::create([
        'modulo_id' => $atributos->id, 'nome' => 'Vida', 'tipo' => 'numero', 'ordem' => 1, 'rastreia_atual' => true,
    ]);
    $ficha = criarFichaVinculadaNaCampanha($campanha, $jogadorUser);
    FichaCampo::create(['ficha_id' => $ficha->id, 'campo_id' => $vida->id, 'valor' => '20']);
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('novoTokenTipo', 'jogador')->set('novoTokenFichaId', $ficha->id)->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();

    $mesa->call('abrirToken', $token->id)->call('ajustarRecursoTokenFicha', $vida->id, -8.0);

    expect($token->fresh()->atributos_json)->toBeNull();
});

test('campo sem rastreia_atual nao pode ser ajustado via token', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $atributos = Modulo::create(['sistema_id' => $campanha->sistema_id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $forca = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Força', 'tipo' => 'numero', 'ordem' => 1]);
    $ficha = criarFichaVinculadaNaCampanha($campanha, $jogadorUser);
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('novoTokenTipo', 'jogador')->set('novoTokenFichaId', $ficha->id)->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();

    $mesa->call('abrirToken', $token->id)
        ->call('ajustarRecursoTokenFicha', $forca->id, -1.0)
        ->assertStatus(422);
});

test('campo de outro sistema nao pode ser ajustado via token mesmo com rastreia_atual', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $ficha = criarFichaVinculadaNaCampanha($campanha, $jogadorUser);
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);

    // campo rastreia_atual de um sistema TOTALMENTE diferente.
    $outroCriadorUser = User::factory()->create();
    $outroSistema = Sistema::create(['criador_id' => $outroCriadorUser->criador->id, 'nome' => 'Outro Sistema', 'publico' => true]);
    $outroModulo = Modulo::create(['sistema_id' => $outroSistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $campoAlheio = Campo::create([
        'modulo_id' => $outroModulo->id, 'nome' => 'Vida', 'tipo' => 'numero', 'ordem' => 1, 'rastreia_atual' => true,
    ]);

    $this->actingAs($mestreUser);
    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('novoTokenTipo', 'jogador')->set('novoTokenFichaId', $ficha->id)->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();

    $mesa->call('abrirToken', $token->id)
        ->call('ajustarRecursoTokenFicha', $campoAlheio->id, -1.0)
        ->assertStatus(422);

    expect(FichaCampo::where('campo_id', $campoAlheio->id)->exists())->toBeFalse();
});

test('ficha excluida depois de virar token nao quebra a mesa', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $ficha = criarFichaVinculadaNaCampanha($campanha, $jogadorUser);
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('novoTokenTipo', 'jogador')->set('novoTokenFichaId', $ficha->id)->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();

    $ficha->delete();

    $token->refresh();
    expect($token->ficha_id)->toBeNull()
        ->and($token->ehPersonagem())->toBeFalse();

    $mesa->call('abrirToken', $token->id)->assertOk();
});

// ── Rolar valor calculado da ficha pelo token "personagem" (Achado 1) ──────

test('rolar valor bruto (nao-formula) da ficha pelo token cria mensagem de rolagem', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $atributos = Modulo::create(['sistema_id' => $campanha->sistema_id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $furtividade = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Furtividade', 'tipo' => 'numero', 'ordem' => 1]);
    $ficha = criarFichaVinculadaNaCampanha($campanha, $jogadorUser);
    FichaCampo::create(['ficha_id' => $ficha->id, 'campo_id' => $furtividade->id, 'valor' => '7']);
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('novoTokenTipo', 'jogador')->set('novoTokenFichaId', $ficha->id)->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();

    $mesa->call('abrirToken', $token->id)->call('rolarValorFichaToken', $furtividade->id);

    $mensagem = ChatMensagem::where('sessao_id', $sessao->id)->where('tipo', ChatMensagem::TIPO_ROLAGEM)->first();
    expect($mensagem)->not->toBeNull();
    // 1d20 (1 a 20) + 7 -> total entre 8 e 27.
    expect($mensagem->rolagem_total)->toBeGreaterThanOrEqual(8);
    expect($mensagem->rolagem_total)->toBeLessThanOrEqual(27);
    expect($mensagem->texto)->toContain($token->nome);
    expect($mensagem->texto)->toContain('Furtividade');
    expect($mensagem->oculta)->toBeFalse();
});

test('rolar valor calculado por formula travada com modificador negativo nao gera notacao invalida', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $atributos = Modulo::create(['sistema_id' => $campanha->sistema_id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $destreza = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Destreza', 'tipo' => 'numero', 'ordem' => 1]);
    $modificador = Campo::create([
        'modulo_id' => $atributos->id, 'nome' => 'Modificador de Destreza', 'tipo' => 'numero', 'ordem' => 2,
        'modo' => 'formula', 'formula' => 'piso((destreza - 10) / 2)', 'formula_travada' => true,
    ]);
    $ficha = criarFichaVinculadaNaCampanha($campanha, $jogadorUser);
    // destreza 6 -> modificador (6-10)/2 = -2.
    FichaCampo::create(['ficha_id' => $ficha->id, 'campo_id' => $destreza->id, 'valor' => '6']);
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('novoTokenTipo', 'jogador')->set('novoTokenFichaId', $ficha->id)->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();

    $mesa->call('abrirToken', $token->id)->call('rolarValorFichaToken', $modificador->id);

    $mensagem = ChatMensagem::where('sessao_id', $sessao->id)->where('tipo', ChatMensagem::TIPO_ROLAGEM)->first();
    expect($mensagem)->not->toBeNull();
    // 1d20 (1 a 20) - 2 -> total entre -1 e 18.
    expect($mensagem->rolagem_total)->toBeGreaterThanOrEqual(-1);
    expect($mensagem->rolagem_total)->toBeLessThanOrEqual(18);
    // RolagemDados::rolar() só aceita "1d20-2" (termo bruto), nunca
    // "1d20+-2" -- se rolarValorFichaToken() tivesse montado a notação
    // errada, a chamada acima já teria lançado InvalidArgumentException
    // em vez de chegar aqui. O formatado usa "- 2" (sinal com espaço).
    expect($mensagem->texto)->toContain('- 2');
    expect($mensagem->texto)->not->toContain('+-2');
    expect($mensagem->texto)->not->toContain('+ -2');
});

// ── Vantagem/desvantagem no botao "Rolar" de atributo (modoRolagemAtributo) ──

test('modoRolagemAtributo=vantagem monta 2d20kh1 ao rolar atributo pelo token', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $atributos = Modulo::create(['sistema_id' => $campanha->sistema_id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $furtividade = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Furtividade', 'tipo' => 'numero', 'ordem' => 1]);
    $ficha = criarFichaVinculadaNaCampanha($campanha, $jogadorUser);
    FichaCampo::create(['ficha_id' => $ficha->id, 'campo_id' => $furtividade->id, 'valor' => '7']);
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('novoTokenTipo', 'jogador')->set('novoTokenFichaId', $ficha->id)->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();

    $mesa->call('abrirToken', $token->id)
        ->set('modoRolagemAtributo', 'vantagem')
        ->call('rolarValorFichaToken', $furtividade->id);

    $mensagem = ChatMensagem::where('sessao_id', $sessao->id)->where('tipo', ChatMensagem::TIPO_ROLAGEM)->first();
    expect($mensagem->texto)->toContain('2d20kh1');
    // 2d20kh1 (1 a 20) + 7 -> total entre 8 e 27, igual ao normal (só muda
    // COMO os 2 dados de d20 são combinados, não o range possível).
    expect($mensagem->rolagem_total)->toBeGreaterThanOrEqual(8);
    expect($mensagem->rolagem_total)->toBeLessThanOrEqual(27);
    // "1 tiro só" -- não fica armado pra próxima rolagem.
    expect($mesa->get('modoRolagemAtributo'))->toBe('normal');
});

test('modoRolagemAtributo=desvantagem monta 2d20kl1 ao rolar atributo pelo token', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $atributos = Modulo::create(['sistema_id' => $campanha->sistema_id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $furtividade = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Furtividade', 'tipo' => 'numero', 'ordem' => 1]);
    $ficha = criarFichaVinculadaNaCampanha($campanha, $jogadorUser);
    FichaCampo::create(['ficha_id' => $ficha->id, 'campo_id' => $furtividade->id, 'valor' => '7']);
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('novoTokenTipo', 'jogador')->set('novoTokenFichaId', $ficha->id)->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();

    $mesa->call('abrirToken', $token->id)
        ->set('modoRolagemAtributo', 'desvantagem')
        ->call('rolarValorFichaToken', $furtividade->id);

    $mensagem = ChatMensagem::where('sessao_id', $sessao->id)->where('tipo', ChatMensagem::TIPO_ROLAGEM)->first();
    expect($mensagem->texto)->toContain('2d20kl1');
});

test('modoRolagemAtributo sem escolha nenhuma continua rolando 1d20 normal', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $atributos = Modulo::create(['sistema_id' => $campanha->sistema_id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $furtividade = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Furtividade', 'tipo' => 'numero', 'ordem' => 1]);
    $ficha = criarFichaVinculadaNaCampanha($campanha, $jogadorUser);
    FichaCampo::create(['ficha_id' => $ficha->id, 'campo_id' => $furtividade->id, 'valor' => '7']);
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('novoTokenTipo', 'jogador')->set('novoTokenFichaId', $ficha->id)->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();

    $mesa->call('abrirToken', $token->id)->call('rolarValorFichaToken', $furtividade->id);

    $mensagem = ChatMensagem::where('sessao_id', $sessao->id)->where('tipo', ChatMensagem::TIPO_ROLAGEM)->first();
    expect($mensagem->texto)->not->toContain('2d20');
});

test('modoRolagemAtributo nao afeta rolagem de campo tipo=dado (dano continua puro)', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $atributos = Modulo::create(['sistema_id' => $campanha->sistema_id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $dano = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Dano da Espada', 'tipo' => 'dado', 'ordem' => 1]);
    $ficha = criarFichaVinculadaNaCampanha($campanha, $jogadorUser);
    FichaCampo::create(['ficha_id' => $ficha->id, 'campo_id' => $dano->id, 'valor' => '1d8+3']);
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('novoTokenTipo', 'jogador')->set('novoTokenFichaId', $ficha->id)->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();

    $mesa->call('abrirToken', $token->id)
        ->set('modoRolagemAtributo', 'vantagem')
        ->call('rolarValorFichaToken', $dano->id);

    $mensagem = ChatMensagem::where('sessao_id', $sessao->id)->where('tipo', ChatMensagem::TIPO_ROLAGEM)->first();
    expect($mensagem->texto)->toContain('1d8');
    expect($mensagem->texto)->not->toContain('2d20');
    expect($mensagem->texto)->not->toContain('kh');
    // ainda consome/reseta o "tiro" mesmo não usando -- rolarValorFichaToken()
    // só lê modoRolagemAtributo no ramo numero, então continua armado (o
    // ramo dado nunca chega no ponto que reseta). Documentado aqui pra não
    // virar surpresa: quem rolar dano com vantagem "armada" e depois um
    // atributo de verdade ainda pega a vantagem no atributo.
    expect($mesa->get('modoRolagemAtributo'))->toBe('vantagem');
});

test('abrirToken reseta modoRolagemAtributo pra normal ao trocar de token', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $atributos = Modulo::create(['sistema_id' => $campanha->sistema_id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Furtividade', 'tipo' => 'numero', 'ordem' => 1]);
    $ficha1 = criarFichaVinculadaNaCampanha($campanha, $jogadorUser);
    $outroJogadorUser = \App\Models\User::factory()->create();
    CampanhaJogador::create(['campanha_id' => $campanha->id, 'jogador_id' => $outroJogadorUser->jogador->id]);
    $ficha2 = criarFichaVinculadaNaCampanha($campanha, $outroJogadorUser);
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('novoTokenTipo', 'jogador')->set('novoTokenFichaId', $ficha1->id)->call('criarToken', 0, 0)
        ->set('novoTokenTipo', 'jogador')->set('novoTokenFichaId', $ficha2->id)->call('criarToken', 1, 0);
    [$token1, $token2] = $sessao->fresh()->mesa->tokens()->orderBy('id')->get();

    $mesa->call('abrirToken', $token1->id)->set('modoRolagemAtributo', 'vantagem');
    expect($mesa->get('modoRolagemAtributo'))->toBe('vantagem');

    $mesa->call('abrirToken', $token2->id);
    expect($mesa->get('modoRolagemAtributo'))->toBe('normal');
});

test('mestre rola atributo da ficha de outro jogador pelo token e o chat mostra o nome do personagem', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $atributos = Modulo::create(['sistema_id' => $campanha->sistema_id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $furtividade = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Furtividade', 'tipo' => 'numero', 'ordem' => 1]);
    $ficha = criarFichaVinculadaNaCampanha($campanha, $jogadorUser);
    FichaCampo::create(['ficha_id' => $ficha->id, 'campo_id' => $furtividade->id, 'valor' => '7']);
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('novoTokenTipo', 'jogador')->set('novoTokenFichaId', $ficha->id)->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();

    $mesa->call('abrirToken', $token->id)->call('rolarValorFichaToken', $furtividade->id);

    $mensagem = ChatMensagem::where('sessao_id', $sessao->id)->where('tipo', ChatMensagem::TIPO_ROLAGEM)->first();
    expect($mensagem->autor_tipo)->toBe('mestre');
    expect($mensagem->texto)->toContain($token->nome);
});

test('mestre com modo oculto ligado rola atributo da ficha pelo token e so ele ve a mensagem', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $atributos = Modulo::create(['sistema_id' => $campanha->sistema_id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $furtividade = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Furtividade', 'tipo' => 'numero', 'ordem' => 1]);
    $ficha = criarFichaVinculadaNaCampanha($campanha, $jogadorUser);
    FichaCampo::create(['ficha_id' => $ficha->id, 'campo_id' => $furtividade->id, 'valor' => '7']);
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('rolagemOculta', true)
        ->set('novoTokenTipo', 'jogador')->set('novoTokenFichaId', $ficha->id)->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();

    $mesa->call('abrirToken', $token->id)->call('rolarValorFichaToken', $furtividade->id);

    $mensagem = ChatMensagem::where('sessao_id', $sessao->id)->where('tipo', ChatMensagem::TIPO_ROLAGEM)->first();
    expect($mensagem->oculta)->toBeTrue();

    $this->actingAs($jogadorUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->assertDontSee($mensagem->texto);
});

test('jogador nao consegue forcar rolagem oculta rolando atributo da propria ficha pelo token', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $atributos = Modulo::create(['sistema_id' => $campanha->sistema_id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $furtividade = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Furtividade', 'tipo' => 'numero', 'ordem' => 1]);
    $ficha = criarFichaVinculadaNaCampanha($campanha, $jogadorUser);
    FichaCampo::create(['ficha_id' => $ficha->id, 'campo_id' => $furtividade->id, 'valor' => '7']);
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('novoTokenTipo', 'jogador')->set('novoTokenFichaId', $ficha->id)->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();

    $this->actingAs($jogadorUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->set('rolagemOculta', true)
        ->call('abrirToken', $token->id)
        ->call('rolarValorFichaToken', $furtividade->id);

    $mensagem = ChatMensagem::where('sessao_id', $sessao->id)->where('tipo', ChatMensagem::TIPO_ROLAGEM)->first();
    expect($mensagem->oculta)->toBeFalse();
});

test('jogador nao rola atributo de ficha de token que nao controla adulterando tokenSelecionadoId', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $atributos = Modulo::create(['sistema_id' => $campanha->sistema_id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $furtividade = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Furtividade', 'tipo' => 'numero', 'ordem' => 1]);
    $ficha = criarFichaVinculadaNaCampanha($campanha, $jogadorUser);
    FichaCampo::create(['ficha_id' => $ficha->id, 'campo_id' => $furtividade->id, 'valor' => '7']);
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('novoTokenTipo', 'jogador')->set('novoTokenFichaId', $ficha->id)->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();

    $outroJogadorUser = User::factory()->create();
    CampanhaJogador::create(['campanha_id' => $campanha->id, 'jogador_id' => $outroJogadorUser->jogador->id]);

    $this->actingAs($outroJogadorUser);
    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'jogador'])
        ->set('tokenSelecionadoId', $token->id)
        ->call('rolarValorFichaToken', $furtividade->id)
        ->assertForbidden();
});

test('rolar campo nao-numero da ficha pelo token retorna 422', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $atributos = Modulo::create(['sistema_id' => $campanha->sistema_id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $historia = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'História', 'tipo' => 'texto', 'ordem' => 1]);
    $ficha = criarFichaVinculadaNaCampanha($campanha, $jogadorUser);
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('novoTokenTipo', 'jogador')->set('novoTokenFichaId', $ficha->id)->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();

    $mesa->call('abrirToken', $token->id)
        ->call('rolarValorFichaToken', $historia->id)
        ->assertStatus(422);
});

test('rolar campo de outro sistema pelo token retorna 422', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $ficha = criarFichaVinculadaNaCampanha($campanha, $jogadorUser);
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);

    $outroCriadorUser = User::factory()->create();
    $outroSistema = Sistema::create(['criador_id' => $outroCriadorUser->criador->id, 'nome' => 'Outro Sistema', 'publico' => true]);
    $outroModulo = Modulo::create(['sistema_id' => $outroSistema->id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $campoAlheio = Campo::create(['modulo_id' => $outroModulo->id, 'nome' => 'Furtividade', 'tipo' => 'numero', 'ordem' => 1]);

    $this->actingAs($mestreUser);
    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('novoTokenTipo', 'jogador')->set('novoTokenFichaId', $ficha->id)->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();

    $mesa->call('abrirToken', $token->id)
        ->call('rolarValorFichaToken', $campoAlheio->id)
        ->assertStatus(422);
});

test('rolar valor de ficha num token criatura retorna 422', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    [$goblin, $campoVida] = criarCriaturaNoCatalogo($campanha->sistema);
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('novoTokenTipo', 'criatura')->set('novoTokenConteudoId', $goblin->id)->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();

    $mesa->call('abrirToken', $token->id)
        ->call('rolarValorFichaToken', $campoVida->id)
        ->assertStatus(422);
});

test('rolar valor de ficha sem token nenhum selecionado retorna 422', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->call('rolarValorFichaToken', 1)
        ->assertStatus(422);
});

// ── Campo::tipo=dado rolável pelo token "personagem" (Achado B) ────────────

test('rolar campo tipo=dado pelo token posta a notacao pura no chat, sem 1d20', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $atributos = Modulo::create(['sistema_id' => $campanha->sistema_id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $dano = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Dano da Espada', 'tipo' => 'dado', 'ordem' => 1]);
    $ficha = criarFichaVinculadaNaCampanha($campanha, $jogadorUser);
    FichaCampo::create(['ficha_id' => $ficha->id, 'campo_id' => $dano->id, 'valor' => '1d8+3']);
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('novoTokenTipo', 'jogador')->set('novoTokenFichaId', $ficha->id)->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();

    $mesa->call('abrirToken', $token->id)->call('rolarValorFichaToken', $dano->id);

    $mensagem = ChatMensagem::where('sessao_id', $sessao->id)->where('tipo', ChatMensagem::TIPO_ROLAGEM)->first();
    expect($mensagem)->not->toBeNull();
    // 1d8 (1 a 8) + 3 -> total entre 4 e 11 -- NUNCA 1d20 somado junto.
    expect($mensagem->rolagem_total)->toBeGreaterThanOrEqual(4);
    expect($mensagem->rolagem_total)->toBeLessThanOrEqual(11);
    expect($mensagem->texto)->toContain('1d8');
    expect($mensagem->texto)->not->toContain('1d20');
});

test('rolar campo tipo=dado vazio pelo token retorna 422 sem criar mensagem', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $atributos = Modulo::create(['sistema_id' => $campanha->sistema_id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $dano = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Dano da Espada', 'tipo' => 'dado', 'ordem' => 1]);
    $ficha = criarFichaVinculadaNaCampanha($campanha, $jogadorUser);
    // nunca preenchido -- sem FichaCampo nenhuma pra esse campo.
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('novoTokenTipo', 'jogador')->set('novoTokenFichaId', $ficha->id)->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();

    $mesa->call('abrirToken', $token->id)
        ->call('rolarValorFichaToken', $dano->id)
        ->assertStatus(422);

    expect(ChatMensagem::where('sessao_id', $sessao->id)->where('tipo', ChatMensagem::TIPO_ROLAGEM)->exists())->toBeFalse();
});

test('rolar campo tipo=dado com notacao invalida pelo token retorna 422 sem criar mensagem', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $atributos = Modulo::create(['sistema_id' => $campanha->sistema_id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $dano = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Dano da Espada', 'tipo' => 'dado', 'ordem' => 1]);
    $ficha = criarFichaVinculadaNaCampanha($campanha, $jogadorUser);
    // tipo=dado nunca é validado ao salvar -- texto livre digitado errado.
    FichaCampo::create(['ficha_id' => $ficha->id, 'campo_id' => $dano->id, 'valor' => 'espada longa']);
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('novoTokenTipo', 'jogador')->set('novoTokenFichaId', $ficha->id)->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();

    $mesa->call('abrirToken', $token->id)
        ->call('rolarValorFichaToken', $dano->id)
        ->assertStatus(422);

    expect(ChatMensagem::where('sessao_id', $sessao->id)->where('tipo', ChatMensagem::TIPO_ROLAGEM)->exists())->toBeFalse();
});

test('painel do token personagem mostra o valor bruto do campo tipo=dado', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $atributos = Modulo::create(['sistema_id' => $campanha->sistema_id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $dano = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Dano da Espada', 'tipo' => 'dado', 'ordem' => 1]);
    $ficha = criarFichaVinculadaNaCampanha($campanha, $jogadorUser);
    FichaCampo::create(['ficha_id' => $ficha->id, 'campo_id' => $dano->id, 'valor' => '1d8+3']);
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('novoTokenTipo', 'jogador')->set('novoTokenFichaId', $ficha->id)->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();

    $mesa->call('abrirToken', $token->id);

    expect($mesa->viewData('dadosFichaToken')['valores'][$dano->id]['maximo'])->toBe('1d8+3');
});

test('painel do token personagem com campo tipo=dado vazio nao mostra valor pra rolar', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $atributos = Modulo::create(['sistema_id' => $campanha->sistema_id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $dano = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Dano da Espada', 'tipo' => 'dado', 'ordem' => 1]);
    $ficha = criarFichaVinculadaNaCampanha($campanha, $jogadorUser);
    // nunca preenchido.
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('novoTokenTipo', 'jogador')->set('novoTokenFichaId', $ficha->id)->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();

    $mesa->call('abrirToken', $token->id);

    // filled(null) é false -- o botão "Rolar" do blade fica escondido.
    expect($mesa->viewData('dadosFichaToken')['valores'][$dano->id]['maximo'])->toBeNull();
});

// ── Campo::dado_combinado_id (dado combinado ao rolar) ──────────────────────

test('rolar campo dado combinado com outro campo dado soma os dois valores', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $atributos = Modulo::create(['sistema_id' => $campanha->sistema_id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $fisico = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Físico', 'tipo' => 'dado', 'ordem' => 1]);
    $furtividade = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Furtividade', 'tipo' => 'dado', 'ordem' => 2, 'dado_combinado_id' => $fisico->id]);
    $ficha = criarFichaVinculadaNaCampanha($campanha, $jogadorUser);
    FichaCampo::create(['ficha_id' => $ficha->id, 'campo_id' => $fisico->id, 'valor' => '1d8']);
    FichaCampo::create(['ficha_id' => $ficha->id, 'campo_id' => $furtividade->id, 'valor' => '1d6']);
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('novoTokenTipo', 'jogador')->set('novoTokenFichaId', $ficha->id)->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();

    $mesa->call('abrirToken', $token->id)->call('rolarValorFichaToken', $furtividade->id);

    $mensagem = ChatMensagem::where('sessao_id', $sessao->id)->where('tipo', ChatMensagem::TIPO_ROLAGEM)->first();
    expect($mensagem)->not->toBeNull();
    // 1d6 (1 a 6) + 1d8 (1 a 8) -> total entre 2 e 14.
    expect($mensagem->rolagem_total)->toBeGreaterThanOrEqual(2);
    expect($mensagem->rolagem_total)->toBeLessThanOrEqual(14);
    expect($mensagem->texto)->toContain('1d6');
    expect($mensagem->texto)->toContain('1d8');
});

test('campo dado combinado vazio na ficha rola so o principal', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $atributos = Modulo::create(['sistema_id' => $campanha->sistema_id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $fisico = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Físico', 'tipo' => 'dado', 'ordem' => 1]);
    $furtividade = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Furtividade', 'tipo' => 'dado', 'ordem' => 2, 'dado_combinado_id' => $fisico->id]);
    $ficha = criarFichaVinculadaNaCampanha($campanha, $jogadorUser);
    // Físico nunca preenchido -- só Furtividade.
    FichaCampo::create(['ficha_id' => $ficha->id, 'campo_id' => $furtividade->id, 'valor' => '1d6']);
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('novoTokenTipo', 'jogador')->set('novoTokenFichaId', $ficha->id)->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();

    $mesa->call('abrirToken', $token->id)->call('rolarValorFichaToken', $furtividade->id);

    $mensagem = ChatMensagem::where('sessao_id', $sessao->id)->where('tipo', ChatMensagem::TIPO_ROLAGEM)->first();
    expect($mensagem)->not->toBeNull();
    expect($mensagem->rolagem_total)->toBeGreaterThanOrEqual(1);
    expect($mensagem->rolagem_total)->toBeLessThanOrEqual(6);
});

test('campo dado combinado com valor negativo concatena com sinal certo, nunca 1d8+-2', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $atributos = Modulo::create(['sistema_id' => $campanha->sistema_id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $penalidade = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Penalidade', 'tipo' => 'dado', 'ordem' => 1]);
    $furtividade = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Furtividade', 'tipo' => 'dado', 'ordem' => 2, 'dado_combinado_id' => $penalidade->id]);
    $ficha = criarFichaVinculadaNaCampanha($campanha, $jogadorUser);
    FichaCampo::create(['ficha_id' => $ficha->id, 'campo_id' => $penalidade->id, 'valor' => '-2']);
    FichaCampo::create(['ficha_id' => $ficha->id, 'campo_id' => $furtividade->id, 'valor' => '1d8']);
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('novoTokenTipo', 'jogador')->set('novoTokenFichaId', $ficha->id)->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();

    $mesa->call('abrirToken', $token->id)->call('rolarValorFichaToken', $furtividade->id);

    $mensagem = ChatMensagem::where('sessao_id', $sessao->id)->where('tipo', ChatMensagem::TIPO_ROLAGEM)->first();
    expect($mensagem)->not->toBeNull();
    // 1d8 (1 a 8) - 2 -> total entre -1 e 6.
    expect($mensagem->rolagem_total)->toBeGreaterThanOrEqual(-1);
    expect($mensagem->rolagem_total)->toBeLessThanOrEqual(6);
    expect($mensagem->texto)->not->toContain('+-2');
});

test('campo dado combinado com texto invalido rola so o principal, nao aborta a rolagem inteira', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $atributos = Modulo::create(['sistema_id' => $campanha->sistema_id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $fisico = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Físico', 'tipo' => 'dado', 'ordem' => 1]);
    $furtividade = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Furtividade', 'tipo' => 'dado', 'ordem' => 2, 'dado_combinado_id' => $fisico->id]);
    $ficha = criarFichaVinculadaNaCampanha($campanha, $jogadorUser);
    // tipo=dado nunca é validado ao salvar -- texto livre digitado errado no campo combinado.
    FichaCampo::create(['ficha_id' => $ficha->id, 'campo_id' => $fisico->id, 'valor' => 'espada longa']);
    FichaCampo::create(['ficha_id' => $ficha->id, 'campo_id' => $furtividade->id, 'valor' => '1d6']);
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('novoTokenTipo', 'jogador')->set('novoTokenFichaId', $ficha->id)->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();

    $mesa->call('abrirToken', $token->id)->call('rolarValorFichaToken', $furtividade->id)->assertOk();

    $mensagem = ChatMensagem::where('sessao_id', $sessao->id)->where('tipo', ChatMensagem::TIPO_ROLAGEM)->first();
    expect($mensagem)->not->toBeNull();
    expect($mensagem->rolagem_total)->toBeGreaterThanOrEqual(1);
    expect($mensagem->rolagem_total)->toBeLessThanOrEqual(6);
});

test('campo dado combinado com o PRINCIPAL em notacao de pool rola so o pool, nao aborta com 422', function () {
    // Bug real: o campo principal em notação de pool ("8d10>=6") + um
    // dado_combinado_id apontando pra um campo aditivo válido ("1d8")
    // montava "8d10>=6+1d8" -- nem pool nem aditiva, RolagemDados::rolar()
    // rejeitava a expressão INTEIRA e abortava com 422, mesmo o pool
    // sozinho sendo perfeitamente válido. rolarValorFichaToken() agora só
    // tenta combinar quando o PRINCIPAL também é notação aditiva-compatível
    // (RolagemDados::ehNotacaoValida($expressao)).
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();
    $atributos = Modulo::create(['sistema_id' => $campanha->sistema_id, 'nome' => 'Atributos', 'papel' => 'ficha']);
    $fisico = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Físico', 'tipo' => 'dado', 'ordem' => 1]);
    $dados = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Dados de Estresse', 'tipo' => 'dado', 'ordem' => 2, 'dado_combinado_id' => $fisico->id]);
    $ficha = criarFichaVinculadaNaCampanha($campanha, $jogadorUser);
    FichaCampo::create(['ficha_id' => $ficha->id, 'campo_id' => $fisico->id, 'valor' => '1d8']);
    FichaCampo::create(['ficha_id' => $ficha->id, 'campo_id' => $dados->id, 'valor' => '8d10>=6']);
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('novoTokenTipo', 'jogador')->set('novoTokenFichaId', $ficha->id)->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();

    $mesa->call('abrirToken', $token->id)->call('rolarValorFichaToken', $dados->id)->assertOk();

    $mensagem = ChatMensagem::where('sessao_id', $sessao->id)->where('tipo', ChatMensagem::TIPO_ROLAGEM)->first();
    expect($mensagem)->not->toBeNull();
    // 8d10>=6 conta sucessos (0 a 8) -- nunca soma com o "1d8" combinado.
    expect($mensagem->rolagem_total)->toBeGreaterThanOrEqual(0);
    expect($mensagem->rolagem_total)->toBeLessThanOrEqual(8);
    expect($mensagem->texto)->toContain('8d10');
    expect($mensagem->texto)->not->toContain('1d8');
});

// ── Pool de dados com contagem de sucessos (RolagemDados::rolar) ────────────

test('pool de dados via rolarDados conta sucessos, nao soma', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);
    $this->actingAs($mestreUser);

    Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre'])
        ->set('novaRolagem', '8d10>=6')
        ->call('rolarDados');

    $mensagem = ChatMensagem::where('sessao_id', $sessao->id)->first();
    expect($mensagem)->not->toBeNull();
    expect($mensagem->tipo)->toBe(ChatMensagem::TIPO_ROLAGEM);
    // total tem que ser uma contagem plausível de sucessos em 8 dados -- entre 0 e 8, nunca uma soma (que chegaria a até 80).
    expect($mensagem->rolagem_total)->toBeGreaterThanOrEqual(0);
    expect($mensagem->rolagem_total)->toBeLessThanOrEqual(8);
    expect($mensagem->texto)->toContain('sucesso');
});

test('pool com operador estrito (>) conta diferente de >=', function () {
    // consistência interna -- não dá pra fixar o resultado (dados de
    // verdade), mas o resultado de RolagemDados::rolar() é auto-verificável:
    // a contagem retornada tem que bater com filtrar os próprios rolagens.
    $resultadoMaiorIgual = \App\Support\RolagemDados::rolar('20d6>=4');
    $rolagens = $resultadoMaiorIgual['detalhes'][0]['rolagens'];
    $esperadoMaiorIgual = count(array_filter($rolagens, fn ($r) => $r >= 4));
    expect($resultadoMaiorIgual['total'])->toBe($esperadoMaiorIgual);

    $resultadoEstrito = \App\Support\RolagemDados::rolar('20d6>4');
    $rolagensEstrito = $resultadoEstrito['detalhes'][0]['rolagens'];
    $esperadoEstrito = count(array_filter($rolagensEstrito, fn ($r) => $r > 4));
    expect($resultadoEstrito['total'])->toBe($esperadoEstrito);
});

test('pool respeita limites de quantidade, lados e limiar', function () {
    expect(fn () => \App\Support\RolagemDados::rolar('101d10>=6'))->toThrow(InvalidArgumentException::class);
    expect(fn () => \App\Support\RolagemDados::rolar('8d1001>=6'))->toThrow(InvalidArgumentException::class);
    expect(fn () => \App\Support\RolagemDados::rolar('8d10>=11'))->toThrow(InvalidArgumentException::class);
    expect(fn () => \App\Support\RolagemDados::rolar('8d10>=0'))->toThrow(InvalidArgumentException::class);
});

test('notacao mista invalida entre pool e termo aditivo e rejeitada', function () {
    expect(fn () => \App\Support\RolagemDados::rolar('8d10>=6+3'))->toThrow(InvalidArgumentException::class);
});

test('notacao aditiva antiga continua funcionando sem regressao depois da extensao de pool', function () {
    $resultado = \App\Support\RolagemDados::rolar('1d20+5');
    expect($resultado['total'])->toBeGreaterThanOrEqual(6);
    expect($resultado['total'])->toBeLessThanOrEqual(25);
});

// ── Vantagem/desvantagem: keep-highest/keep-lowest (RolagemDados::rolar) ────

test('2d20kh1 (vantagem) mantem so o maior dos 2 dados rolados', function () {
    $resultado = \App\Support\RolagemDados::rolar('2d20kh1');
    $rolagens = $resultado['detalhes'][0]['rolagens'];

    expect($resultado['total'])->toBe(max($rolagens));
    expect($resultado['detalhes'][0]['manter'])->toBe('h');
    expect($resultado['detalhes'][0]['manter_quantidade'])->toBe(1);
});

test('2d20kl1 (desvantagem) mantem so o menor dos 2 dados rolados', function () {
    $resultado = \App\Support\RolagemDados::rolar('2d20kl1');
    $rolagens = $resultado['detalhes'][0]['rolagens'];

    expect($resultado['total'])->toBe(min($rolagens));
    expect($resultado['detalhes'][0]['manter'])->toBe('l');
});

test('4d6kh3 soma os 3 maiores de 4 dados, descartando o menor', function () {
    $resultado = \App\Support\RolagemDados::rolar('4d6kh3');
    $rolagens = $resultado['detalhes'][0]['rolagens'];
    $ordenados = $rolagens;
    rsort($ordenados);
    $esperado = array_sum(array_slice($ordenados, 0, 3));

    expect($resultado['total'])->toBe($esperado);
});

test('keep-clause combinada com termo aditivo funciona (2d20kh1+5)', function () {
    $resultado = \App\Support\RolagemDados::rolar('2d20kh1+5');
    $rolagens = $resultado['detalhes'][0]['rolagens'];

    expect($resultado['total'])->toBe(max($rolagens) + 5);
});

test('manter quantidade maior que a quantidade rolada lanca erro', function () {
    expect(fn () => \App\Support\RolagemDados::rolar('2d20kh3'))->toThrow(InvalidArgumentException::class);
});

test('manter quantidade zero lanca erro', function () {
    expect(fn () => \App\Support\RolagemDados::rolar('2d20kh0'))->toThrow(InvalidArgumentException::class);
});

test('formatado da keep-clause mostra o sufixo kh/kl e marca os dados descartados entre parenteses', function () {
    $resultado = \App\Support\RolagemDados::rolar('2d20kh1');
    $rolagens = $resultado['detalhes'][0]['rolagens'];
    $descartado = $rolagens[0] === max($rolagens) ? $rolagens[1] : $rolagens[0];

    expect($resultado['formatado'])->toContain('2d20kh1');
    expect($resultado['formatado'])->toContain("({$descartado})");
});

test('1d20kh1 (keep-clause com 1 dado so) e um no-op', function () {
    $resultado = \App\Support\RolagemDados::rolar('1d20kh1');
    expect($resultado['total'])->toBe($resultado['detalhes'][0]['rolagens'][0]);
});

test('ehNotacaoValida aceita keep-clause e continua rejeitando lixo', function () {
    expect(\App\Support\RolagemDados::ehNotacaoValida('2d20kh1'))->toBeTrue();
    expect(\App\Support\RolagemDados::ehNotacaoValida('2d20kh1+5'))->toBeTrue();
    expect(\App\Support\RolagemDados::ehNotacaoValida('espada longa'))->toBeFalse();
});

// ── Campo::modo=tabela num token "criatura" (Gap 3) ─────────────────────────

test('token criatura com campo modo=tabela nao corrompe o valor ao abrir e salvar', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $modulo = Modulo::create(['sistema_id' => $campanha->sistema_id, 'nome' => 'Classes']);
    $campoVida = Campo::create(['modulo_id' => $modulo->id, 'nome' => 'Vida', 'tipo' => 'numero', 'ordem' => 1]);
    $campoTabela = Campo::create([
        'modulo_id' => $modulo->id, 'nome' => 'Espaços de Magia Nível 1', 'tipo' => 'numero', 'ordem' => 2,
        'modo' => 'tabela',
    ]);
    $tabelaOriginal = [1 => 2.0, 3 => 3.0];
    $goblin = ModuloConteudo::create([
        'modulo_id' => $modulo->id, 'criador_id' => $campanha->sistema->criador_id, 'nome' => 'Mago Goblin',
        'visibilidade' => 'publico', 'data_json' => [$campoVida->id => 7.0, $campoTabela->id => $tabelaOriginal],
    ]);
    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_PREPARANDO]);
    $this->actingAs($mestreUser);

    $mesa = Livewire::test(MesaVirtualBoard::class, ['sessao' => $sessao, 'papel' => 'mestre']);
    $mesa->set('novoTokenTipo', 'criatura')->set('novoTokenConteudoId', $goblin->id)->call('criarToken', 0, 0);
    $token = $sessao->fresh()->mesa->tokens()->first();

    // o campo tabela não deve aparecer no painel editável do token --
    // ver o @continue($campo->ehTabela()) no blade.
    $mesa->call('abrirToken', $token->id)->assertOk()->assertDontSee('Espaços de Magia Nível 1');

    // edita só o campo "Vida" de verdade e salva -- o campo tabela precisa
    // continuar intacto (não virar 1.0, que é o que (float) num array
    // daria silenciosamente sem a exclusão em salvarToken()).
    $mesa->set("tokenEditAtributos.{$campoVida->id}", 3)->call('salvarToken');

    expect((float) $token->fresh()->atributos_json[$campoVida->id])->toBe(3.0)
        ->and($token->fresh()->atributos_json[$campoTabela->id])->toEqual($tabelaOriginal);
});
