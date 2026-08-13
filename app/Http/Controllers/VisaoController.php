<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Auth;

class VisaoController extends Controller
{
    /**
     * Exibe a tela de escolha de visão (mestre / jogador / criador)
     */
    public function escolher()
    {
        $usuario = Auth::user();

        // Verifica quais papéis o usuário já possui
        $papeis = [
            'mestre'  => $usuario->mestre()->exists(),
            'jogador' => $usuario->jogador()->exists(),
            'criador' => $usuario->criador()->exists(),
        ];

        return view('visaoescolher', compact('papeis'));
    }

    /**
     * Processa a escolha e redireciona para o painel correto
     */
    public function entrar(string $papel)
    {
        $usuario = Auth::user();

        // Valida se o papel é permitido
        abort_if(! in_array($papel, ['mestre', 'jogador', 'criador']), 404);

        // Cria o perfil se o usuário ainda não tiver
        match ($papel) {
            'mestre'  => $usuario->mestre  ?? $usuario->mestre()->create(),
            'jogador' => $usuario->jogador ?? $usuario->jogador()->create(),
            'criador' => $usuario->criador ?? $usuario->criador()->create(),
        };

        // Redireciona para o painel correspondente
        return redirect()->route("{$papel}.painel");
    }
}