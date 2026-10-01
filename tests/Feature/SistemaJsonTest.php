<?php

use App\Models\Campo;
use App\Models\Modulo;
use App\Models\ModuloConteudo;
use App\Models\ModuloConteudoPrerequisito;
use App\Models\Sistema;
use App\Models\User;
use App\Support\ExportadorDeSistema;
use App\Support\ImportadorDeSistema;

function criarSistemaRicoParaExportar(): Sistema
{
    $criadorUser = User::factory()->create();
    $sistema = Sistema::create(['criador_id' => $criadorUser->criador->id, 'nome' => 'D20 de Teste', 'descricao' => 'Um sistema', 'publico' => true]);

    $atributos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => Modulo::PAPEL_FICHA, 'ordem' => 1]);
    $forca = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Força', 'tipo' => Campo::TIPO_NUMERO, 'ordem' => 1]);
    $vida = Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Vida', 'tipo' => Campo::TIPO_NUMERO, 'ordem' => 2, 'modo' => Campo::MODO_FORMULA, 'formula' => 'forca * 2', 'formula_travada' => true]);

    $magias = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Magias', 'papel' => Modulo::PAPEL_CATALOGO, 'ordem' => 2]);
    $campoCirculo = Campo::create(['modulo_id' => $magias->id, 'nome' => 'Círculo', 'tipo' => Campo::TIPO_NUMERO, 'ordem' => 1]);
    $bolaDeFogo = ModuloConteudo::create([
        'modulo_id' => $magias->id, 'criador_id' => $sistema->criador_id, 'nome' => 'Bola de Fogo',
        'descricao' => 'Dano em área.', 'visibilidade' => ModuloConteudo::VISIBILIDADE_PUBLICO,
        'data_json' => [$campoCirculo->id => 3.0],
    ]);

    $classes = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Classes', 'papel' => Modulo::PAPEL_CATALOGO, 'papel_catalogo' => Modulo::PAPEL_CATALOGO_CLASSE, 'ordem' => 3]);
    $campoMagiasIniciais = Campo::create([
        'modulo_id' => $classes->id, 'nome' => 'Magias Iniciais', 'tipo' => Campo::TIPO_REFERENCIA,
        'referencia_modulo_id' => $magias->id, 'multiplo' => true, 'ordem' => 1,
    ]);
    $mago = ModuloConteudo::create([
        'modulo_id' => $classes->id, 'criador_id' => $sistema->criador_id, 'nome' => 'Mago',
        'visibilidade' => ModuloConteudo::VISIBILIDADE_PUBLICO,
        'data_json' => [$campoMagiasIniciais->id => [$bolaDeFogo->id]],
    ]);

    ModuloConteudoPrerequisito::create([
        'conteudo_id' => $bolaDeFogo->id, 'tipo' => ModuloConteudoPrerequisito::TIPO_ITEM,
        'prerequisito_conteudo_id' => $mago->id, 'ordem' => 1,
    ]);

    return $sistema->fresh();
}

test('exporta um sistema completo e reimporta preservando estrutura e relacoes cruzadas', function () {
    $original = criarSistemaRicoParaExportar();
    $json = ExportadorDeSistema::exportar($original);

    // viaja por json_encode/decode de verdade, como um arquivo baixado e reenviado
    $dados = json_decode(json_encode($json), true);

    $outroCriadorUser = User::factory()->create();
    $importado = ImportadorDeSistema::importar($dados, $outroCriadorUser->criador);

    expect($importado->id)->not->toBe($original->id);
    expect($importado->nome)->toBe('D20 de Teste');
    expect($importado->publico)->toBeFalse();
    expect($importado->criador_id)->toBe($outroCriadorUser->criador->id);
    expect($importado->modulos()->count())->toBe(3);

    $vidaImportada = $importado->modulos()->where('nome', 'Atributos')->first()->campos()->where('nome', 'Vida')->first();
    expect($vidaImportada->formula)->toBe('forca * 2');
    expect($vidaImportada->formula_travada)->toBeTrue();

    $classesImportado = $importado->modulos()->where('nome', 'Classes')->first();
    $magiasImportado = $importado->modulos()->where('nome', 'Magias')->first();
    $campoMagiasIniciaisImportado = $classesImportado->campos()->where('nome', 'Magias Iniciais')->first();

    // referencia_modulo_id (Campo -> Modulo) foi remapeado pro módulo NOVO
    expect($campoMagiasIniciaisImportado->referencia_modulo_id)->toBe($magiasImportado->id);

    $magoImportado = $classesImportado->conteudos()->where('nome', 'Mago')->first();
    $bolaDeFogoImportada = $magiasImportado->conteudos()->where('nome', 'Bola de Fogo')->first();

    // data_json de um campo TIPO_REFERENCIA (Mago -> [Bola de Fogo]) foi
    // remapeado tanto a CHAVE (campo_id) quanto o VALOR (conteudo_id)
    expect($magoImportado->data_json[$campoMagiasIniciaisImportado->id])->toBe([$bolaDeFogoImportada->id]);

    // pré-requisito tipo=item (Bola de Fogo exige Mago) remapeado
    $prereq = $bolaDeFogoImportada->prerequisitos()->first();
    expect($prereq->tipo)->toBe(ModuloConteudoPrerequisito::TIPO_ITEM);
    expect($prereq->prerequisito_conteudo_id)->toBe($magoImportado->id);

    // nada do sistema ORIGINAL foi tocado
    expect($original->fresh()->modulos()->count())->toBe(3);
});

test('importar via upload cria o sistema e redireciona pra edicao dele', function () {
    $original = criarSistemaRicoParaExportar();
    $json = json_encode(ExportadorDeSistema::exportar($original));

    $criadorUser = User::factory()->create();
    $this->actingAs($criadorUser);

    $arquivo = \Illuminate\Http\UploadedFile::fake()->createWithContent('sistema.json', $json);

    $response = $this->post(route('criador.sistemas.importar'), ['arquivo' => $arquivo]);

    $novoSistema = Sistema::where('criador_id', $criadorUser->criador->id)->first();
    expect($novoSistema)->not->toBeNull();
    expect($novoSistema->nome)->toBe('D20 de Teste');
    $response->assertRedirect(route('criador.sistemas.edit', $novoSistema));
});

test('importar arquivo nao-json mostra erro sem criar sistema', function () {
    $criadorUser = User::factory()->create();
    $this->actingAs($criadorUser);

    $arquivo = \Illuminate\Http\UploadedFile::fake()->createWithContent('sistema.json', 'isso nao e json {{{');

    $this->post(route('criador.sistemas.importar'), ['arquivo' => $arquivo])
        ->assertSessionHas('erro');

    expect(Sistema::where('criador_id', $criadorUser->criador->id)->count())->toBe(0);
});

test('importar json mal formado (sem modulos) mostra erro sem criar sistema', function () {
    $criadorUser = User::factory()->create();
    $this->actingAs($criadorUser);

    $arquivo = \Illuminate\Http\UploadedFile::fake()->createWithContent('sistema.json', json_encode(['versao' => 1, 'sistema' => ['nome' => 'X']]));

    $this->post(route('criador.sistemas.importar'), ['arquivo' => $arquivo])
        ->assertSessionHas('erro');

    expect(Sistema::where('criador_id', $criadorUser->criador->id)->count())->toBe(0);
});

test('exportar sistema de outro criador que nao e colaborador retorna 403', function () {
    $original = criarSistemaRicoParaExportar();
    $outroUser = User::factory()->create();

    $this->actingAs($outroUser);
    $this->get(route('criador.sistemas.exportar', $original))->assertStatus(403);
});

test('dono consegue exportar e o arquivo tem os 3 modulos', function () {
    $original = criarSistemaRicoParaExportar();
    $dono = $original->criador->user;

    $this->actingAs($dono);
    $response = $this->get(route('criador.sistemas.exportar', $original));

    $response->assertOk();
    $response->assertHeader('content-disposition');
    expect($response->json('modulos'))->toHaveCount(3);
    expect($response->json('versao'))->toBe(1);
});
