<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\VisaoController;
use App\Http\Controllers\Mestre\MestrePainelController;
use App\Http\Controllers\Mestre\CampanhaController;
use App\Http\Controllers\Mestre\NotaController;
use App\Http\Controllers\Jogador\JogadorPainelController;
use App\Http\Controllers\Jogador\NotaController as JogadorNotaController;
use App\Http\Controllers\Jogador\CampanhaController as JogadorCampanhaController;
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
        Route::get('notas', [NotaController::class, 'index'])->name('notas');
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

        // Adicione aqui quando criar o controller (FichaController ainda não existe):
        // Route::resource('personagens', FichaController::class);
    });

    // ── Criador ──────────────────────────────────────────────────────────────
    Route::prefix('criador')->name('criador.')->group(function () {
        Route::get('/', CriadorPainelController::class)->name('painel');
        Route::resource('sistemas', SistemaController::class)->except(['show']);
        Route::get('sistemas-explorar', [SistemaController::class, 'explorar'])->name('sistemas.explorar');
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
