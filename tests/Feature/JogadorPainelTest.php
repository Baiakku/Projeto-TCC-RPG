<?php

use App\Models\Campanha;
use App\Models\CampanhaJogador;
use App\Models\Ficha;
use App\Models\Sistema;
use App\Models\User;

test('cartão de personagem no painel leva pra ficha dele, e não pra um link vazio', function () {
    $jogadorUser = User::factory()->create();
    $mestreUser = User::factory()->create();
    $sistema = Sistema::create(['criador_id' => $mestreUser->criador->id, 'nome' => 'Sistema Teste', 'publico' => true]);
    $ficha = Ficha::create(['jogador_id' => $jogadorUser->jogador->id, 'nome' => 'Aldric', 'sistema_id' => $sistema->id]);

    $response = $this->actingAs($jogadorUser)->get(route('jogador.painel'));

    $response->assertOk();
    $response->assertSee(route('jogador.personagens.edit', $ficha), false);
});

test('cartão de campanha no painel usa a mesma cor de borda de personagem, não a borda cinza padrão do tailwind', function () {
    $jogadorUser = User::factory()->create();
    $mestreUser = User::factory()->create();
    $sistema = Sistema::create(['criador_id' => $mestreUser->criador->id, 'nome' => 'Sistema Teste', 'publico' => true]);
    $campanha = Campanha::create(['mestre_id' => $mestreUser->mestre->id, 'sistema_id' => $sistema->id, 'nome' => 'Campanha Teste', 'status' => 'ativa']);
    CampanhaJogador::create(['campanha_id' => $campanha->id, 'jogador_id' => $jogadorUser->jogador->id]);

    $response = $this->actingAs($jogadorUser)->get(route('jogador.painel'));

    $response->assertOk();
    // border-accent/12 não é um passo válido da escala de opacidade padrão do
    // Tailwind (múltiplos de 5) -- compila pra NADA e sobra o cinza-200 do
    // preflight, que aparece como uma borda branca/acinzentada. Corrigido pra
    // usar o mesmo /15 já usado nos cartões de "Meus Personagens".
    $response->assertDontSee('border-accent/12', false);
    $response->assertSee('border border-accent/15 bg-ink/65', false);
});
