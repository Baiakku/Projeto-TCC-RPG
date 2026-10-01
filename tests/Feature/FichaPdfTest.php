<?php

use App\Models\Campo;
use App\Models\Ficha;
use App\Models\FichaCampo;
use App\Models\Modulo;
use App\Models\ModuloConteudo;
use App\Models\Sistema;
use App\Models\User;

function criarFichaRicaParaPdf(): array
{
    $criadorUser = User::factory()->create();
    $sistema = Sistema::create(['criador_id' => $criadorUser->criador->id, 'nome' => 'Sistema Teste', 'publico' => true]);

    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => Modulo::PAPEL_FICHA, 'ordem' => 1]);
    $forca = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Força', 'tipo' => Campo::TIPO_NUMERO, 'ordem' => 1]);
    $vida = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Vida', 'tipo' => Campo::TIPO_NUMERO, 'ordem' => 2, 'modo' => Campo::MODO_FORMULA, 'formula' => 'forca * 2', 'formula_travada' => true, 'rastreia_atual' => true]);
    $treinado = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Treinado em Furtividade', 'tipo' => Campo::TIPO_BOOLEANO, 'ordem' => 3]);
    $dano = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Dano da Adaga', 'tipo' => Campo::TIPO_DADO, 'ordem' => 4]);

    $jogadorUser = User::factory()->create();
    $ficha = Ficha::create(['jogador_id' => $jogadorUser->jogador->id, 'sistema_id' => $sistema->id, 'nome' => 'Thalia']);

    FichaCampo::create(['ficha_id' => $ficha->id, 'campo_id' => $forca->id, 'valor' => '5']);
    FichaCampo::create(['ficha_id' => $ficha->id, 'campo_id' => $treinado->id, 'valor' => '1']);
    FichaCampo::create(['ficha_id' => $ficha->id, 'campo_id' => $dano->id, 'valor' => '1d4+1']);
    FichaCampo::create(['ficha_id' => $ficha->id, 'campo_id' => $vida->id, 'valor' => '', 'valor_atual' => '7']);

    $magias = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Magias', 'papel' => Modulo::PAPEL_CATALOGO, 'ordem' => 2]);
    $bolaDeFogo = ModuloConteudo::create([
        'modulo_id' => $magias->id, 'criador_id' => $sistema->criador_id, 'nome' => 'Bola de Fogo',
        'descricao' => 'Dano em área.', 'visibilidade' => ModuloConteudo::VISIBILIDADE_PUBLICO, 'data_json' => [],
    ]);
    $ficha->conteudos()->attach($bolaDeFogo->id);

    return [$jogadorUser, $ficha];
}

test('jogador baixa o pdf da propria ficha', function () {
    [$jogadorUser, $ficha] = criarFichaRicaParaPdf();

    $this->actingAs($jogadorUser);
    $response = $this->get(route('jogador.personagens.pdf', $ficha));

    $response->assertOk();
    $response->assertHeader('content-type', 'application/pdf');
    $response->assertHeader('content-disposition');
    expect($response->headers->get('content-disposition'))->toContain('thalia.pdf');
    expect(substr($response->getContent(), 0, 4))->toBe('%PDF');
});

test('jogador nao baixa pdf de ficha de outro jogador', function () {
    [, $ficha] = criarFichaRicaParaPdf();
    $outroUser = User::factory()->create();

    $this->actingAs($outroUser);
    $this->get(route('jogador.personagens.pdf', $ficha))->assertStatus(403);
});

test('view do pdf formata item de catalogo com campo booleano e referencia', function () {
    [, $ficha] = criarFichaRicaParaPdf();
    $ficha->load('sistema');

    $moduloItens = Modulo::create(['sistema_id' => $ficha->sistema_id, 'nome' => 'Itens', 'papel' => Modulo::PAPEL_CATALOGO, 'ordem' => 3]);
    $magico = Campo::create(['modulo_id' => $moduloItens->id, 'nome' => 'Mágico', 'tipo' => Campo::TIPO_BOOLEANO, 'ordem' => 1]);

    $moduloMagias = Modulo::where('sistema_id', $ficha->sistema_id)->where('nome', 'Magias')->first();
    $referencia = Campo::create(['modulo_id' => $moduloItens->id, 'nome' => 'Encantado com', 'tipo' => Campo::TIPO_REFERENCIA, 'referencia_modulo_id' => $moduloMagias->id, 'ordem' => 2]);
    $bolaDeFogo = ModuloConteudo::where('modulo_id', $moduloMagias->id)->first();

    $anel = ModuloConteudo::create([
        'modulo_id' => $moduloItens->id, 'criador_id' => $ficha->sistema->criador_id, 'nome' => 'Anel Flamejante',
        'visibilidade' => ModuloConteudo::VISIBILIDADE_PUBLICO,
        'data_json' => [$magico->id => true, $referencia->id => [$bolaDeFogo->id]],
    ]);

    $html = view('jogador.personagens.pdf', [
        'ficha' => $ficha,
        'modulosFicha' => collect(),
        'valores' => [],
        'modulosCatalogo' => collect([$moduloItens->load('campos')]),
        'conteudosEscolhidosPorModulo' => collect([$moduloItens->id => collect([$anel])]),
    ])->render();

    expect($html)->toContain('Anel Flamejante');
    expect($html)->toContain('Sim');
    expect($html)->toContain('Bola de Fogo');
});
