<?php

namespace App\Http\Controllers\Jogador;

use App\Http\Controllers\Controller;
use App\Models\Campanha;
use App\Models\CampanhaJogador;
use App\Models\Nota;
use Illuminate\Support\Facades\Auth;

class CampanhaController extends Controller
{
    public function index()
    {
        return view('jogador.campanhas.index');
    }

    public function show(Campanha $campanha)
    {
        $jogador = Auth::user()->jogador;

        abort_unless(
            $jogador->campanhas()->where('campanhas.id', $campanha->id)->exists(),
            403,
            'Você não participa dessa campanha.'
        );

        $campanha->load([
            'mestre.user:id,name',
            'sistema:id,nome',
            'jogadores.user:id,name',
        ]);

        $notas = Nota::where('campanha_id', $campanha->id)
            ->visivelParaJogador()
            ->latest()
            ->take(5)
            ->get();

        $meuPersonagemId = CampanhaJogador::where('campanha_id', $campanha->id)
            ->where('jogador_id', $jogador->id)
            ->value('ficha_id');

        return view('jogador.campanhas.show', compact('campanha', 'notas', 'meuPersonagemId'));
    }

    public function sair(Campanha $campanha)
    {
        $jogador = Auth::user()->jogador;

        CampanhaJogador::where('campanha_id', $campanha->id)
            ->where('jogador_id', $jogador->id)
            ->delete();

        return redirect()
            ->route('jogador.campanhas.index')
            ->with('success', "Você saiu de \"{$campanha->nome}\".");
    }
}
