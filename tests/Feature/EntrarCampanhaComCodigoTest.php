<?php

use App\Livewire\Jogador\CampanhasIndex;
use App\Models\Campanha;
use App\Models\CampanhaJogador;
use App\Models\Sistema;
use App\Models\User;
use Livewire\Livewire;

function criarMestreESistemaECampanha(): array
{
    $mestreUser = User::factory()->create();
    $sistema = Sistema::create(['criador_id' => $mestreUser->criador->id, 'nome' => 'Sistema Teste', 'publico' => false]);
    $campanha = Campanha::create(['mestre_id' => $mestreUser->mestre->id, 'sistema_id' => $sistema->id, 'nome' => 'Campanha Teste']);

    return [$mestreUser, $campanha];
}

test('jogador entra numa campanha usando o codigo em minusculas', function () {
    [, $campanha] = criarMestreESistemaECampanha();
    $jogadorUser = User::factory()->create();

    $this->actingAs($jogadorUser);
    $component = Livewire::test(CampanhasIndex::class)
        ->set('codigoConvite', strtolower($campanha->codigo))
        ->call('entrar');

    expect($component->get('erroEntrar'))->toBeNull();
    expect(CampanhaJogador::where('campanha_id', $campanha->id)->where('jogador_id', $jogadorUser->jogador->id)->exists())->toBeTrue();
});

test('jogador entra numa campanha usando o codigo com espacos ao redor', function () {
    [, $campanha] = criarMestreESistemaECampanha();
    $jogadorUser = User::factory()->create();

    $this->actingAs($jogadorUser);
    $component = Livewire::test(CampanhasIndex::class)
        ->set('codigoConvite', "  {$campanha->codigo}  ")
        ->call('entrar');

    expect($component->get('erroEntrar'))->toBeNull();
    expect(CampanhaJogador::where('campanha_id', $campanha->id)->where('jogador_id', $jogadorUser->jogador->id)->exists())->toBeTrue();
});

test('codigo de convite invalido nao entra ninguem e mostra erro', function () {
    criarMestreESistemaECampanha();
    $jogadorUser = User::factory()->create();

    $this->actingAs($jogadorUser);
    $component = Livewire::test(CampanhasIndex::class)
        ->set('codigoConvite', 'NAOEXISTE')
        ->call('entrar');

    expect($component->get('erroEntrar'))->not->toBeNull();
});

test('jogador ja participante nao entra de novo e ve mensagem especifica', function () {
    [, $campanha] = criarMestreESistemaECampanha();
    $jogadorUser = User::factory()->create();
    CampanhaJogador::create(['campanha_id' => $campanha->id, 'jogador_id' => $jogadorUser->jogador->id]);

    $this->actingAs($jogadorUser);
    $component = Livewire::test(CampanhasIndex::class)
        ->set('codigoConvite', $campanha->codigo)
        ->call('entrar');

    expect($component->get('erroEntrar'))->toBe('Você já faz parte dessa campanha.');
    expect(CampanhaJogador::where('campanha_id', $campanha->id)->where('jogador_id', $jogadorUser->jogador->id)->count())->toBe(1);
});
