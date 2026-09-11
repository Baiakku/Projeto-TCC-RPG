<?php

namespace App\Http\Controllers\Mestre;

use App\Http\Controllers\Controller;
use App\Models\Campanha;
use App\Models\Sessao;
use Illuminate\Support\Facades\Auth;

class MesaController extends Controller
{
    public function __invoke(Campanha $campanha, Sessao $sessao)
    {
        abort_if($campanha->mestre_id !== Auth::user()->mestre?->id, 403);
        abort_if($sessao->campanha_id !== $campanha->id, 404);

        return view('mestre.sessoes.mesa', compact('campanha', 'sessao'));
    }
}
