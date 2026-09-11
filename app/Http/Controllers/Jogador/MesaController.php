<?php

namespace App\Http\Controllers\Jogador;

use App\Http\Controllers\Controller;
use App\Models\Campanha;
use App\Models\Sessao;
use Illuminate\Support\Facades\Auth;

class MesaController extends Controller
{
    public function __invoke(Campanha $campanha, Sessao $sessao)
    {
        $jogador = Auth::user()->jogador;

        abort_unless(
            $jogador && $jogador->campanhas()->where('campanhas.id', $campanha->id)->exists(),
            403
        );
        abort_if($sessao->campanha_id !== $campanha->id, 404);
        // preparando é o modo privado do mestre -- jogador nem deve saber que existe.
        abort_if($sessao->estaPreparando(), 404);

        return view('jogador.sessoes.mesa', compact('campanha', 'sessao'));
    }
}
