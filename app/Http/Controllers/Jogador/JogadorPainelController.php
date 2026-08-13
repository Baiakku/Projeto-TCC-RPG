<?php

namespace App\Http\Controllers\Jogador;

use App\Http\Controllers\Controller;
use App\Models\Nota;
use App\Models\SessaoJogador;
use Illuminate\Support\Facades\Auth;

class JogadorPainelController extends Controller
{
    public function __invoke()
    {
        $jogador = Auth::user()->jogador;

        if (! $jogador) {
            return redirect()->route('visao.escolher')
                             ->with('erro', 'Você não possui perfil de Jogador.');
        }

        // ── Personagens ──────────────────────────────────────────────────────
        // conteudos.modulo é carregado de uma vez só, pra classeAtual()/racaAtual()
        // no model Ficha não precisarem rodar mais uma query por personagem.
        $personagens = $jogador->fichas()
            ->with(['sistema:id,nome', 'conteudos.modulo'])
            ->latest()
            ->take(4)
            ->get();

        // ── Campanhas ────────────────────────────────────────────────────────
        $campanhas = $jogador->campanhas()
            ->with(['mestre.user:id,name', 'sistema:id,nome'])
            ->withCount('sessoes')
            ->latest()
            ->take(5)
            ->get();

        // ── Stats ────────────────────────────────────────────────────────────
        $totalPersonagens = $jogador->fichas()->count();
        $totalCampanhas   = $jogador->campanhas()->count();

        $totalSessoesJogadas = SessaoJogador::where('jogador_id', $jogador->id)
            ->where('presente', true)
            ->count();

        $totalNotas = Nota::where('autor_id', Auth::id())
            ->where('contexto', Nota::CONTEXTO_JOGADOR)
            ->count();

        return view('jogador.painel', [
            'personagens'         => $personagens,
            'campanhas'           => $campanhas,
            'totalPersonagens'    => $totalPersonagens,
            'totalCampanhas'      => $totalCampanhas,
            'totalSessoesJogadas' => $totalSessoesJogadas,
            'totalNotas'          => $totalNotas,
        ]);
    }
}
