<?php

namespace App\Http\Controllers\Mestre;

use App\Http\Controllers\Controller;
use App\Models\ModuloConteudo;
use App\Models\Nota;
use Illuminate\Support\Facades\Auth;

class MestrePainelController extends Controller
{
    public function __invoke()
    {
        $mestre = Auth::user()->mestre;

        if (! $mestre) {
            return redirect()->route('visao.escolher')
                             ->with('erro', 'Você não possui perfil de Mestre.');
        }

        $campanhas = $mestre->campanhas()
            ->withCount('jogadores')
            ->with('sistema:id,nome')
            ->latest()
            ->take(5)
            ->get();

        $totalCampanhas = $mestre->campanhas()->count();

        $totalJogadores = $mestre->campanhas()
            ->withCount('jogadores')
            ->get()
            ->sum('jogadores_count');

        // corrigido: era 'criador_id' comparado com Auth::id() (users.id vs criadores.id
        // Antes comparava 'criador_id' (FK pra criadores.id) direto com
        // Auth::id() (users.id) -- comparação sempre errada, já que são
        // sequências de auto-incremento diferentes. Agora compara certo.
        $totalCriaturas = ModuloConteudo::where('criador_id', Auth::user()->criador?->id)
            ->doModulo('criaturas')
            ->count();

        $totalNotas = Nota::where('autor_id', Auth::id())
            ->whereIn('campanha_id', $mestre->campanhas()->pluck('id'))
            ->count();

        return view('mestre.painel', [
            'campanhas'       => $campanhas,
            'totalCampanhas'  => $totalCampanhas,
            'totalJogadores'  => $totalJogadores,
            'totalCriaturas'  => $totalCriaturas,
            'totalNotas'      => $totalNotas,
        ]);
    }
}