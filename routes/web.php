<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\VisaoController;
use App\Http\Controllers\Mestre\MestrePainelController;
use App\Http\Controllers\Mestre\CampanhaController;
use App\Http\Controllers\Mestre\NotaController;
use App\Http\Controllers\Mestre\MesaController as MestreMesaController;
use App\Http\Controllers\Mestre\LayoutController;
use App\Http\Controllers\Mestre\EstruturaController;
use App\Http\Controllers\Jogador\JogadorPainelController;
use App\Http\Controllers\Jogador\NotaController as JogadorNotaController;
use App\Http\Controllers\Jogador\CampanhaController as JogadorCampanhaController;
use App\Http\Controllers\Jogador\MesaController as JogadorMesaController;
use App\Http\Controllers\Jogador\FichaController;
use App\Http\Controllers\Criador\CriadorPainelController;
use App\Http\Controllers\Criador\SistemaController;
use App\Http\Controllers\Criador\ModuloController;
use App\Http\Controllers\Criador\ConteudoController;
use Illuminate\Support\Facades\Route;

// ─────────────────────────────────────────────────────────────────────────────
//  PÚBLICAS
// ─────────────────────────────────────────────────────────────────────────────

Route::get('/', function () {
    return view('welcome');
})->name('home');

// ─────────────────────────────────────────────────────────────────────────────
//  AUTENTICADAS (auth + verified)
// ─────────────────────────────────────────────────────────────────────────────

Route::middleware(['auth', 'verified'])->group(function () {

    // Escolha de visão — destino do clique no logo da sidebar
    Route::get('/visao', [VisaoController::class, 'escolher'])->name('visao.escolher');
    Route::post('/visao/{papel}', [VisaoController::class, 'entrar'])
        ->whereIn('papel', ['mestre', 'jogador', 'criador'])
        ->name('visao.entrar');

    // ── Mestre ───────────────────────────────────────────────────────────────
    Route::prefix('mestre')->name('mestre.')->group(function () {
        Route::get('/', MestrePainelController::class)->name('painel');
        Route::resource('campanhas', CampanhaController::class);
        Route::get('campanhas/{campanha}/sessoes/{sessao}/mesa', MestreMesaController::class)->name('campanhas.sessoes.mesa');
        Route::get('notas', [NotaController::class, 'index'])->name('notas');

        // Layouts de mesa reutilizáveis -- soltos, sem precisar de campanha
        // nem sessão (o mestre monta e salva pra usar depois, ou pra
        // comunidade usar).
        Route::get('layouts', [LayoutController::class, 'index'])->name('layouts.index');
        Route::get('layouts-explorar', [LayoutController::class, 'explorar'])->name('layouts.explorar');
        Route::get('layouts/novo', [LayoutController::class, 'create'])->name('layouts.create');
        Route::post('layouts', [LayoutController::class, 'store'])->name('layouts.store');
        Route::get('layouts/{layout}/editar', [LayoutController::class, 'edit'])->name('layouts.edit');
        Route::delete('layouts/{layout}', [LayoutController::class, 'destroy'])->name('layouts.destroy');

        // Estruturas -- pedaços de mapa reutilizáveis (paredes/portas/
        // janelas relativas), pra carimbar num ponto da mesa de uma
        // sessão, ADICIONANDO ao que já existe (diferente de Layout, que
        // substitui o mapa inteiro).
        Route::get('estruturas', [EstruturaController::class, 'index'])->name('estruturas.index');
        Route::get('estruturas-explorar', [EstruturaController::class, 'explorar'])->name('estruturas.explorar');
        Route::get('estruturas/nova', [EstruturaController::class, 'create'])->name('estruturas.create');
        Route::post('estruturas', [EstruturaController::class, 'store'])->name('estruturas.store');
        Route::get('estruturas/{estrutura}/editar', [EstruturaController::class, 'edit'])->name('estruturas.edit');
        Route::delete('estruturas/{estrutura}', [EstruturaController::class, 'destroy'])->name('estruturas.destroy');
        // Adicione aqui quando criar o controller:
        // Route::get('bestiario', [BestiarioController::class, 'index'])->name('bestiario');
    });

    // ── Jogador ──────────────────────────────────────────────────────────────
    Route::prefix('jogador')->name('jogador.')->group(function () {
        Route::get('/', JogadorPainelController::class)->name('painel');
        Route::get('notas', [JogadorNotaController::class, 'index'])->name('notas');

        Route::get('campanhas', [JogadorCampanhaController::class, 'index'])->name('campanhas.index');
        Route::get('campanhas/{campanha}', [JogadorCampanhaController::class, 'show'])->name('campanhas.show');
        Route::delete('campanhas/{campanha}/sair', [JogadorCampanhaController::class, 'sair'])->name('campanhas.sair');
        Route::get('campanhas/{campanha}/sessoes/{sessao}/mesa', JogadorMesaController::class)->name('campanhas.sessoes.mesa');

        // ->parameters(...) é necessário porque o singularizador do Laravel
        // não entende português -- "personagens" viraria "{personagen}"
        // (sem o "m"), e a vinculação implícita de modelo só funciona se o
        // nome do parâmetro da rota bater com o nome do parâmetro do
        // controller (Ficha $ficha).
        Route::resource('personagens', FichaController::class)
            ->except(['show', 'update'])
            ->parameters(['personagens' => 'ficha']);
        Route::get('personagens/{ficha}/pdf', [FichaController::class, 'pdf'])->name('personagens.pdf');
    });

    // ── Criador ──────────────────────────────────────────────────────────────
    Route::prefix('criador')->name('criador.')->group(function () {
        Route::get('/', CriadorPainelController::class)->name('painel');
        Route::resource('sistemas', SistemaController::class)->except(['show']);
        Route::get('sistemas-explorar', [SistemaController::class, 'explorar'])->name('sistemas.explorar');
        Route::get('sistemas/{sistema}/colaboradores', [SistemaController::class, 'colaboradores'])->name('sistemas.colaboradores');
        Route::delete('sistemas/{sistema}/colaboradores/{colaborador}', [SistemaController::class, 'removerColaborador'])->name('sistemas.colaboradores.remover');
        Route::get('sistemas/{sistema}/layout-ficha', [SistemaController::class, 'layoutFicha'])->name('sistemas.layout-ficha');
        Route::get('sistemas/{sistema}/exportar', [SistemaController::class, 'exportar'])->name('sistemas.exportar');
        Route::get('sistemas-importar', [SistemaController::class, 'importarForm'])->name('sistemas.importar-form');
        Route::post('sistemas-importar', [SistemaController::class, 'importar'])->name('sistemas.importar');
        Route::resource('sistemas.modulos', ModuloController::class)->except(['show']);
        Route::resource('sistemas.modulos.conteudos', ConteudoController::class);

        // visões globais (cruzam todos os sistemas), usadas pelo menu lateral
        Route::get('modulos', [ModuloController::class, 'todos'])->name('modulos.index');
        Route::get('catalogo', [ConteudoController::class, 'todos'])->name('catalogo.index');
    });

    // ── Perfil (gerado pelo Breeze) ──────────────────────────────────────────
    Route::get('/profile',    [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile',  [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

});

// ─────────────────────────────────────────────────────────────────────────────
//  AUTENTICAÇÃO (login, register, logout…) — gerado pelo Breeze
// ─────────────────────────────────────────────────────────────────────────────

require __DIR__ . '/auth.php';
