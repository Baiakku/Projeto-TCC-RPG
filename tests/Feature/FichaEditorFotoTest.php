<?php

use App\Livewire\Jogador\FichaEditor;
use App\Models\Ficha;
use App\Models\Sistema;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

function criarFichaParaFoto(): array
{
    $criadorUser = User::factory()->create();
    $sistema = Sistema::create(['criador_id' => $criadorUser->criador->id, 'nome' => 'Sistema Teste', 'publico' => true]);

    $jogadorUser = User::factory()->create();
    $ficha = Ficha::create(['jogador_id' => $jogadorUser->jogador->id, 'sistema_id' => $sistema->id, 'nome' => 'Thalia']);

    return [$jogadorUser, $ficha];
}

test('jogador envia uma foto pro personagem', function () {
    Storage::fake('public');
    [$jogadorUser, $ficha] = criarFichaParaFoto();

    Livewire::actingAs($jogadorUser)
        ->test(FichaEditor::class, ['ficha' => $ficha])
        ->set('novaImagemFicha', UploadedFile::fake()->create('thalia.jpg', 80, 'image/jpeg'))
        ->call('enviarImagemFicha')
        ->assertHasNoErrors();

    $ficha->refresh();
    expect($ficha->imagem)->not->toBeNull();
    Storage::disk('public')->assertExists($ficha->imagem);
});

test('trocar a foto apaga a antiga do disco', function () {
    Storage::fake('public');
    [$jogadorUser, $ficha] = criarFichaParaFoto();

    $component = Livewire::actingAs($jogadorUser)->test(FichaEditor::class, ['ficha' => $ficha]);

    $component->set('novaImagemFicha', UploadedFile::fake()->create('primeira.jpg', 80, 'image/jpeg'))->call('enviarImagemFicha');
    $primeiraImagem = $ficha->refresh()->imagem;

    $component->set('novaImagemFicha', UploadedFile::fake()->create('segunda.jpg', 80, 'image/jpeg'))->call('enviarImagemFicha');

    Storage::disk('public')->assertMissing($primeiraImagem);
    Storage::disk('public')->assertExists($ficha->refresh()->imagem);
});

test('jogador remove a foto do personagem', function () {
    Storage::fake('public');
    [$jogadorUser, $ficha] = criarFichaParaFoto();

    $component = Livewire::actingAs($jogadorUser)->test(FichaEditor::class, ['ficha' => $ficha]);
    $component->set('novaImagemFicha', UploadedFile::fake()->create('foto.jpg', 80, 'image/jpeg'))->call('enviarImagemFicha');
    $imagem = $ficha->refresh()->imagem;

    $component->call('removerImagemFicha');

    expect($ficha->refresh()->imagem)->toBeNull();
    Storage::disk('public')->assertMissing($imagem);
});

test('jogador nao envia foto pra ficha de outro jogador', function () {
    [, $ficha] = criarFichaParaFoto();
    $outroUser = User::factory()->create();

    Livewire::actingAs($outroUser)
        ->test(FichaEditor::class, ['ficha' => $ficha])
        ->assertStatus(403);
});

test('arquivo que nao e imagem e rejeitado', function () {
    Storage::fake('public');
    [$jogadorUser, $ficha] = criarFichaParaFoto();

    Livewire::actingAs($jogadorUser)
        ->test(FichaEditor::class, ['ficha' => $ficha])
        ->set('novaImagemFicha', UploadedFile::fake()->create('ficha.pdf', 100))
        ->call('enviarImagemFicha')
        ->assertHasErrors(['novaImagemFicha']);

    expect($ficha->refresh()->imagem)->toBeNull();
});
