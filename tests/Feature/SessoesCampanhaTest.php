<?php

use App\Livewire\Jogador\SessaoPainel;
use App\Livewire\Mestre\SessoesPainel;
use App\Models\Campanha;
use App\Models\CampanhaJogador;
use App\Models\Sessao;
use App\Models\SessaoJogador;
use App\Models\Sistema;
use App\Models\User;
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

test('mestre abre, inicia e encerra uma sessão', function () {
    [$mestreUser, , $campanha] = criarCampanhaComJogador();
    $this->actingAs($mestreUser);

    $component = Livewire::test(SessoesPainel::class, ['campanha' => $campanha]);

    $component->call('abrirSessao');
    $sessao = $campanha->sessoes()->first();
    expect($sessao)->not->toBeNull();
    expect($sessao->status)->toBe(Sessao::STATUS_AGUARDANDO);

    // não deixa abrir uma segunda sessão enquanto já tem uma aberta
    $component->call('abrirSessao');
    expect($campanha->sessoes()->count())->toBe(1);

    $component->call('iniciarSessao', $sessao->id);
    expect($sessao->fresh()->status)->toBe(Sessao::STATUS_EM_ANDAMENTO);
    expect($sessao->fresh()->comecou_em)->not->toBeNull();

    $component->call('encerrarSessao', $sessao->id);
    expect($sessao->fresh()->status)->toBe(Sessao::STATUS_ENCERRADO);

    // com a sessão encerrada, já pode abrir outra
    $component->call('abrirSessao');
    expect($campanha->sessoes()->count())->toBe(2);
});

test('mestre de outra campanha não pode mexer', function () {
    [, , $campanha] = criarCampanhaComJogador();
    $outroMestre = User::factory()->create();
    $this->actingAs($outroMestre);

    Livewire::test(SessoesPainel::class, ['campanha' => $campanha])
        ->assertSee('Forbidden');
});

test('jogador confirma presença numa sessão aberta e não duplica', function () {
    [$mestreUser, $jogadorUser, $campanha] = criarCampanhaComJogador();

    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_AGUARDANDO]);

    $this->actingAs($jogadorUser);
    $component = Livewire::test(SessaoPainel::class, ['campanha' => $campanha]);

    $component->call('entrarNaSessao', $sessao->id);
    expect(SessaoJogador::where('sessao_id', $sessao->id)->where('jogador_id', $jogadorUser->jogador->id)->count())->toBe(1);

    // clicar de novo não cria um segundo registro
    $component->call('entrarNaSessao', $sessao->id);
    expect(SessaoJogador::where('sessao_id', $sessao->id)->where('jogador_id', $jogadorUser->jogador->id)->count())->toBe(1);
});

test('jogador que não participa da campanha não acessa o painel', function () {
    [, , $campanha] = criarCampanhaComJogador();
    $outroJogador = User::factory()->create();
    $this->actingAs($outroJogador);

    Livewire::test(SessaoPainel::class, ['campanha' => $campanha])
        ->assertSee('Forbidden');
});

test('jogador não confirma presença numa sessão já encerrada', function () {
    [, $jogadorUser, $campanha] = criarCampanhaComJogador();

    $sessao = $campanha->sessoes()->create(['nome' => 'S1', 'status' => Sessao::STATUS_ENCERRADO]);

    $this->actingAs($jogadorUser);
    $component = Livewire::test(SessaoPainel::class, ['campanha' => $campanha]);

    expect(fn () => $component->call('entrarNaSessao', $sessao->id))
        ->toThrow(Illuminate\Database\Eloquent\ModelNotFoundException::class);
});
