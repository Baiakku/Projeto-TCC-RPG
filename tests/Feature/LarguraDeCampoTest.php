<?php

use App\Livewire\Criador\CamposManager;
use App\Livewire\Criador\LayoutFichaEditor;
use App\Livewire\Jogador\FichaEditor;
use App\Models\Campo;
use App\Models\Ficha;
use App\Models\Modulo;
use App\Models\ModuloConteudo;
use App\Models\Sistema;
use App\Models\User;
use Livewire\Livewire;

function criarSistemaComModuloFicha(): array
{
    $criadorUser = User::factory()->create();
    $sistema = Sistema::create(['criador_id' => $criadorUser->criador->id, 'nome' => 'Sistema Teste', 'publico' => true]);
    $modulo = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Atributos', 'papel' => Modulo::PAPEL_FICHA, 'ativo' => true]);

    return [$criadorUser, $sistema, $modulo];
}

// ── Posição/tamanho inicial de um campo novo (CamposManager) ────────────────

test('novo campo nasce com a largura padrão do tipo e é auto-posicionado embaixo de tudo', function () {
    [$criadorUser, , $modulo] = criarSistemaComModuloFicha();
    Campo::create(['modulo_id' => $modulo->id, 'nome' => 'Força', 'tipo' => Campo::TIPO_NUMERO, 'ordem' => 1, 'posicao_x' => 0, 'posicao_y' => 0, 'largura' => Campo::LARGURA_QUARTO, 'altura' => 1]);
    $this->actingAs($criadorUser);

    Livewire::test(CamposManager::class, ['modulo' => $modulo])
        ->set('novoNome', 'Perícias')
        ->set('novoTipo', 'texto')
        ->call('adicionar');

    $campo = Campo::where('modulo_id', $modulo->id)->where('nome', 'Perícias')->first();
    expect($campo->largura)->toBe(Campo::LARGURA_INTEIRA); // texto -> linha inteira
    expect($campo->posicao_x)->toBe(0);
    expect($campo->posicao_y)->toBe(1); // embaixo do campo que já existia (y=0, altura=1)
    expect($campo->altura)->toBe(1);
});

test('campo novo com rastreia_atual nasce com altura=2 (bloco Atual/Máximo precisa de mais espaço)', function () {
    // bug real encontrado testando num browser de verdade: o bloco
    // "Atual/Máximo" de rastreia_atual (ver _campo-input-ficha.blade.php)
    // renderiza ABAIXO do input normal -- com altura=1 ele vazava
    // visualmente por cima da linha seguinte do grid.
    [$criadorUser, , $modulo] = criarSistemaComModuloFicha();
    $this->actingAs($criadorUser);

    Livewire::test(CamposManager::class, ['modulo' => $modulo])
        ->set('novoNome', 'Pontos de Vida')
        ->set('novoTipo', 'numero')
        ->set('novoRastreiaAtual', true)
        ->call('adicionar');

    $campo = Campo::where('modulo_id', $modulo->id)->where('nome', 'Pontos de Vida')->first();
    expect($campo->rastreia_atual)->toBeTrue();
    expect($campo->altura)->toBe(2);
});

test('primeiro campo de um módulo vazio nasce em x=0,y=0', function () {
    [$criadorUser, , $modulo] = criarSistemaComModuloFicha();
    $this->actingAs($criadorUser);

    Livewire::test(CamposManager::class, ['modulo' => $modulo])
        ->set('novoNome', 'Força')
        ->set('novoTipo', 'numero')
        ->call('adicionar');

    $campo = Campo::where('modulo_id', $modulo->id)->where('nome', 'Força')->first();
    expect($campo->posicao_x)->toBe(0);
    expect($campo->posicao_y)->toBe(0);
});

// ── editar nome/tipo NÃO mexe em posição/tamanho (CamposManager) ───────────

test('editar nome/tipo de um campo não altera a posição/tamanho que o grid já tinha salvo', function () {
    [$criadorUser, , $modulo] = criarSistemaComModuloFicha();
    $campo = Campo::create(['modulo_id' => $modulo->id, 'nome' => 'Destreza', 'tipo' => Campo::TIPO_NUMERO, 'ordem' => 1, 'posicao_x' => 6, 'posicao_y' => 2, 'largura' => 6, 'altura' => 2]);
    $this->actingAs($criadorUser);

    Livewire::test(CamposManager::class, ['modulo' => $modulo])
        ->call('editar', $campo->id)
        ->set('editNome', 'Destreza (Agilidade)')
        ->call('salvarEdicao');

    $campo->refresh();
    expect($campo->nome)->toBe('Destreza (Agilidade)');
    expect($campo->posicao_x)->toBe(6);
    expect($campo->posicao_y)->toBe(2);
    expect($campo->largura)->toBe(6);
    expect($campo->altura)->toBe(2);
});

// ── CamposManager não mostra mais o grid, só um link pra tela dedicada ─────

test('editar módulo mostra um link pra "Layout da Ficha" em vez do grid embutido, quando papel=ficha', function () {
    [$criadorUser, $sistema, $modulo] = criarSistemaComModuloFicha();
    Campo::create(['modulo_id' => $modulo->id, 'nome' => 'Força', 'tipo' => Campo::TIPO_NUMERO, 'ordem' => 1]);
    $this->actingAs($criadorUser);

    $html = Livewire::test(CamposManager::class, ['modulo' => $modulo])->html();

    expect($html)->toContain(route('criador.sistemas.layout-ficha', $sistema));
    expect($html)->not->toContain('grid-stack');
});

test('editar módulo não mostra link nenhum de layout pra módulo papel=catalogo', function () {
    $criadorUser = User::factory()->create();
    $sistema = Sistema::create(['criador_id' => $criadorUser->criador->id, 'nome' => 'Sistema Teste', 'publico' => true]);
    $moduloCatalogo = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'magias', 'papel' => Modulo::PAPEL_CATALOGO, 'ativo' => true]);
    Campo::create(['modulo_id' => $moduloCatalogo->id, 'nome' => 'Círculo', 'tipo' => Campo::TIPO_NUMERO, 'ordem' => 1]);
    $this->actingAs($criadorUser);

    $html = Livewire::test(CamposManager::class, ['modulo' => $moduloCatalogo])->html();

    expect($html)->not->toContain(route('criador.sistemas.layout-ficha', $sistema));
    expect($html)->not->toContain('grid-stack');
});

// ── tela dedicada "Layout da Ficha" (LayoutFichaEditor) ─────────────────────

test('layout da ficha mostra um grid por módulo papel=ficha, com os atributos gs-x/gs-y/gs-w/gs-h certos', function () {
    [$criadorUser, $sistema, $modulo] = criarSistemaComModuloFicha();
    Campo::create(['modulo_id' => $modulo->id, 'nome' => 'Força', 'tipo' => Campo::TIPO_NUMERO, 'ordem' => 1, 'posicao_x' => 3, 'posicao_y' => 1, 'largura' => 6, 'altura' => 2]);
    $this->actingAs($criadorUser);

    $html = Livewire::test(LayoutFichaEditor::class, ['sistema' => $sistema])->html();

    expect($html)->toContain('Atributos'); // nome do módulo como título da seção
    expect($html)->toContain('grid-stack ficha-layout-grid');
    expect($html)->toContain('gs-x="3"');
    expect($html)->toContain('gs-y="1"');
    expect($html)->toContain('gs-w="6"');
    expect($html)->toContain('gs-h="2"');
});

test('cada grid de módulo tem wire:ignore, senão mexer num módulo derruba a posição visual dos outros', function () {
    // bug real relatado pelo usuário: sem wire:ignore, salvarLayout() de UM
    // módulo re-renderiza o componente inteiro; o Livewire então entra nos
    // módulos QUE NÃO MUDARAM (mesmo wire:key) pra "corrigir" atributos, e
    // apaga o estilo inline que o GridStack tinha aplicado (transform/
    // posição) -- os campos daquele módulo colapsam uns em cima dos
    // outros NA TELA (o dado salvo no banco nunca mudava, só a posição
    // visual ficava errada até recarregar a página). Só dá pra confirmar
    // o comportamento dinâmico de verdade num browser (Playwright -- ver
    // docs/decisoes-estruturais.md); este teste trava que o atributo
    // continua no HTML.
    [$criadorUser, , $modulo] = criarSistemaComModuloFicha();
    Campo::create(['modulo_id' => $modulo->id, 'nome' => 'Força', 'tipo' => Campo::TIPO_NUMERO, 'ordem' => 1]);
    $this->actingAs($criadorUser);

    $html = Livewire::test(LayoutFichaEditor::class, ['sistema' => $modulo->sistema])->html();

    expect($html)->toContain('wire:ignore');
});

test('layout da ficha mostra um grid pra cada módulo papel=ficha e uma prévia pro módulo de catálogo', function () {
    // usuário pediu (2026-09-28) pra também ver os módulos de catálogo
    // aqui, não só os de ficha -- não têm grid (não são campos soltos, são
    // uma lista de escolha), mas aparecem na mesma sequência da ficha de
    // verdade, com uma prévia de mentirinha (sem select/adicionar
    // funcional -- não existe Ficha nenhuma sendo editada aqui).
    [$criadorUser, $sistema, $atributos] = criarSistemaComModuloFicha();
    Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Força', 'tipo' => Campo::TIPO_NUMERO, 'ordem' => 1]);
    $combate = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Combate', 'papel' => Modulo::PAPEL_FICHA, 'ativo' => true]);
    Campo::create(['modulo_id' => $combate->id, 'nome' => 'Pontos de Vida', 'tipo' => Campo::TIPO_NUMERO, 'ordem' => 1]);
    $magias = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'magias', 'papel' => Modulo::PAPEL_CATALOGO, 'ativo' => true]);
    Campo::create(['modulo_id' => $magias->id, 'nome' => 'Círculo', 'tipo' => Campo::TIPO_NUMERO, 'ordem' => 1]);
    ModuloConteudo::create(['modulo_id' => $magias->id, 'criador_id' => $criadorUser->criador->id, 'nome' => 'Bola de Fogo', 'visibilidade' => 'publico']);
    $this->actingAs($criadorUser);

    $html = Livewire::test(LayoutFichaEditor::class, ['sistema' => $sistema])->html();

    expect($html)->toContain('Atributos')->toContain('Combate')->toContain('magias');
    expect(substr_count($html, 'grid-stack ficha-layout-grid'))->toBe(2); // só os 2 módulos de ficha têm grid
    expect($html)->toContain('1 item público'); // prévia do catálogo, sem grid
});

test('módulo inativo não aparece no layout da ficha, igual o jogador nunca veria', function () {
    [$criadorUser, $sistema, $atributos] = criarSistemaComModuloFicha();
    Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Força', 'tipo' => Campo::TIPO_NUMERO, 'ordem' => 1]);
    $inativo = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Combate Antigo', 'papel' => Modulo::PAPEL_FICHA, 'ativo' => false]);
    $this->actingAs($criadorUser);

    $html = Livewire::test(LayoutFichaEditor::class, ['sistema' => $sistema])->html();

    expect($html)->not->toContain('Combate Antigo');
    expect($html)->toContain('1 módulo inativo ou só pro mestre não aparece aqui');
});

test('módulo de catálogo marcado "só pro mestre" (visivel_para_jogador=false) não aparece no layout da ficha', function () {
    // usuário: "faltou esconder os módulos que é só pro mestre ver" --
    // mesmo flag que ModulosIndex::alternarVisivelParaJogador() já usa pra
    // isso, e que FichaEditor::modulosCatalogo() já respeita na ficha de
    // verdade do jogador.
    [$criadorUser, $sistema, $atributos] = criarSistemaComModuloFicha();
    Campo::create(['modulo_id' => $atributos->id, 'nome' => 'Força', 'tipo' => Campo::TIPO_NUMERO, 'ordem' => 1]);
    $segredos = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Segredos do Mestre', 'papel' => Modulo::PAPEL_CATALOGO, 'ativo' => true, 'visivel_para_jogador' => false]);
    $this->actingAs($criadorUser);

    $html = Livewire::test(LayoutFichaEditor::class, ['sistema' => $sistema])->html();

    expect($html)->not->toContain('Segredos do Mestre');
    expect($html)->toContain('1 módulo inativo ou só pro mestre não aparece aqui');
});

test('mover() pula módulo oculto -- subir um módulo visível troca com o vizinho VISÍVEL, não com um oculto no meio', function () {
    [$criadorUser, $sistema, $atributos] = criarSistemaComModuloFicha();
    $atributos->update(['ordem' => 1]);
    $oculto = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Oculto', 'papel' => Modulo::PAPEL_FICHA, 'ativo' => false, 'ordem' => 2]);
    $combate = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'Combate', 'papel' => Modulo::PAPEL_FICHA, 'ativo' => true, 'ordem' => 3]);
    $this->actingAs($criadorUser);

    Livewire::test(LayoutFichaEditor::class, ['sistema' => $sistema])->call('mover', $combate->id, 'up');

    // combate assume a ordem que Atributos tinha, e vice-versa -- o oculto
    // no meio (ordem=2) nunca entra na troca.
    expect($combate->fresh()->ordem)->toBe(1);
    expect($atributos->fresh()->ordem)->toBe(3);
    expect($oculto->fresh()->ordem)->toBe(2);
});

test('setas de mover reordenam módulo de ficha e de catálogo juntos, na mesma sequência', function () {
    [$criadorUser, $sistema, $atributos] = criarSistemaComModuloFicha();
    $atributos->update(['ordem' => 1]);
    $magias = Modulo::create(['sistema_id' => $sistema->id, 'nome' => 'magias', 'papel' => Modulo::PAPEL_CATALOGO, 'ativo' => true, 'ordem' => 2]);
    $this->actingAs($criadorUser);

    expect($atributos->fresh()->ordem)->toBeLessThan($magias->fresh()->ordem);

    Livewire::test(LayoutFichaEditor::class, ['sistema' => $sistema])->call('mover', $magias->id, 'up');

    expect($magias->fresh()->ordem)->toBeLessThan($atributos->fresh()->ordem);
});

test('sistema sem nenhum módulo mostra aviso em vez de tela vazia', function () {
    $criadorUser = User::factory()->create();
    $sistema = Sistema::create(['criador_id' => $criadorUser->criador->id, 'nome' => 'Sistema Teste', 'publico' => true]);
    $this->actingAs($criadorUser);

    $html = Livewire::test(LayoutFichaEditor::class, ['sistema' => $sistema])->html();

    expect($html)->not->toContain('grid-stack');
    expect($html)->toContain('ainda não tem nenhum módulo');
});

// ── salvarLayout() -- o que o GridStack chama ao soltar/redimensionar ──────

test('salvarLayout atualiza posição e tamanho de vários campos de uma vez', function () {
    [$criadorUser, $sistema, $modulo] = criarSistemaComModuloFicha();
    $forca = Campo::create(['modulo_id' => $modulo->id, 'nome' => 'Força', 'tipo' => Campo::TIPO_NUMERO, 'ordem' => 1, 'posicao_x' => 0, 'posicao_y' => 0, 'largura' => 3, 'altura' => 1]);
    $destreza = Campo::create(['modulo_id' => $modulo->id, 'nome' => 'Destreza', 'tipo' => Campo::TIPO_NUMERO, 'ordem' => 2, 'posicao_x' => 3, 'posicao_y' => 0, 'largura' => 3, 'altura' => 1]);
    $this->actingAs($criadorUser);

    Livewire::test(LayoutFichaEditor::class, ['sistema' => $sistema])->call('salvarLayout', [
        ['id' => $forca->id, 'x' => 6, 'y' => 1, 'w' => 6, 'h' => 2],
        ['id' => $destreza->id, 'x' => 0, 'y' => 1, 'w' => 6, 'h' => 1],
    ]);

    $forca->refresh();
    expect($forca->posicao_x)->toBe(6);
    expect($forca->posicao_y)->toBe(1);
    expect($forca->largura)->toBe(6);
    expect($forca->altura)->toBe(2);

    $destreza->refresh();
    expect($destreza->posicao_x)->toBe(0);
    expect($destreza->posicao_y)->toBe(1);
    expect($destreza->largura)->toBe(6);
});

test('salvarLayout limita x/largura pra nunca ultrapassar as 12 colunas', function () {
    [$criadorUser, $sistema, $modulo] = criarSistemaComModuloFicha();
    $campo = Campo::create(['modulo_id' => $modulo->id, 'nome' => 'Força', 'tipo' => Campo::TIPO_NUMERO, 'ordem' => 1, 'posicao_x' => 0, 'posicao_y' => 0, 'largura' => 3, 'altura' => 1]);
    $this->actingAs($criadorUser);

    Livewire::test(LayoutFichaEditor::class, ['sistema' => $sistema])->call('salvarLayout', [
        ['id' => $campo->id, 'x' => 10, 'y' => 0, 'w' => 8, 'h' => 1], // 10+8=18, estoura 12
    ]);

    $campo->refresh();
    expect($campo->posicao_x)->toBe(10);
    expect($campo->largura)->toBe(2); // truncado pra caber (12 - 10)
});

test('salvarLayout ignora id de campo de outro sistema, mesmo mandado no payload', function () {
    [$criadorUser, $sistema, $modulo] = criarSistemaComModuloFicha();
    [, , $moduloDeOutroSistema] = criarSistemaComModuloFicha();
    $campoDeOutroSistema = Campo::create(['modulo_id' => $moduloDeOutroSistema->id, 'nome' => 'Sabedoria', 'tipo' => Campo::TIPO_NUMERO, 'ordem' => 1, 'posicao_x' => 0, 'posicao_y' => 0, 'largura' => 3, 'altura' => 1]);
    $this->actingAs($criadorUser);

    Livewire::test(LayoutFichaEditor::class, ['sistema' => $sistema])->call('salvarLayout', [
        ['id' => $campoDeOutroSistema->id, 'x' => 9, 'y' => 9, 'w' => 9, 'h' => 9],
    ]);

    $campoDeOutroSistema->refresh();
    expect($campoDeOutroSistema->posicao_x)->toBe(0); // intocado
});

// ── ficha do jogador renderiza a partir de x/y/w/h ──────────────────────────

test('ficha do jogador posiciona cada campo com grid-column/grid-row a partir da posição salva', function () {
    [, $sistema, $modulo] = criarSistemaComModuloFicha();
    Campo::create(['modulo_id' => $modulo->id, 'nome' => 'Nome do Personagem', 'tipo' => Campo::TIPO_TEXTO, 'ordem' => 1, 'posicao_x' => 0, 'posicao_y' => 0, 'largura' => 12, 'altura' => 1]);
    Campo::create(['modulo_id' => $modulo->id, 'nome' => 'Força', 'tipo' => Campo::TIPO_NUMERO, 'ordem' => 2, 'posicao_x' => 3, 'posicao_y' => 1, 'largura' => 3, 'altura' => 2]);

    $jogadorUser = User::factory()->create();
    $ficha = Ficha::create(['jogador_id' => $jogadorUser->jogador->id, 'nome' => 'Herói', 'sistema_id' => $sistema->id]);
    $this->actingAs($jogadorUser);

    $html = Livewire::test(FichaEditor::class, ['ficha' => $ficha])->html();

    expect($html)->toContain('ficha-grid-livre grid grid-cols-12');
    expect($html)->toContain('grid-column: 1 / span 12'); // Nome do Personagem
    expect($html)->toContain('grid-column: 4 / span 3; grid-row: 2 / span 2'); // Força (x=3 -> coluna 4, y=1 -> linha 2)
});

// ── autorização da tela dedicada ─────────────────────────────────────────────

test('dono acessa a tela de layout da ficha', function () {
    [$criadorUser, $sistema] = criarSistemaComModuloFicha();
    $this->actingAs($criadorUser)
        ->get(route('criador.sistemas.layout-ficha', $sistema))
        ->assertOk();
});

test('colaborador acessa a tela de layout da ficha', function () {
    [, $sistema] = criarSistemaComModuloFicha();
    $colaboradorUser = User::factory()->create();
    $sistema->colaboradores()->attach($colaboradorUser->criador->id, ['created_at' => now()]);

    $this->actingAs($colaboradorUser)
        ->get(route('criador.sistemas.layout-ficha', $sistema))
        ->assertOk();
});

test('criador sem relação nenhuma com o sistema não acessa a tela de layout da ficha', function () {
    [, $sistema] = criarSistemaComModuloFicha();
    $outroUser = User::factory()->create();

    $this->actingAs($outroUser)
        ->get(route('criador.sistemas.layout-ficha', $sistema))
        ->assertForbidden();
});
