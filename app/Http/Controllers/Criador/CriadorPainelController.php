<?php

namespace App\Http\Controllers\Criador;

use App\Http\Controllers\Controller;
use App\Models\Campanha;
use App\Models\Modulo;
use Illuminate\Support\Facades\Auth;

class CriadorPainelController extends Controller
{
    public function __invoke()
    {
        $criador = Auth::user()->criador;

        if (! $criador) {
            return redirect()->route('visao.escolher')
                             ->with('erro', 'Você não possui perfil de Criador.');
        }

        // withCount('modulos') e withCount('conteudos') usam as duas relações
        // que acabamos de adicionar no model Sistema -- conteudos() em especial
        // é o hasManyThrough que soma os itens de TODOS os módulos de uma vez.
        $sistemas = $criador->sistemas()
            ->withCount(['modulos', 'conteudos'])
            ->with([
                'sistemaBase:id,nome',
                'modulos:id,sistema_id,nome',
            ])
            ->latest()
            ->get();

        $sistemaIds = $sistemas->pluck('id');

        $totalSistemas = $sistemas->count();
        $totalModulos  = $sistemas->sum('modulos_count');
        $totalItens    = $sistemas->sum('conteudos_count');

        // "Usos pela comunidade": quantas campanhas de OUTROS mestres (não você
        // mesmo) estão rodando com algum dos seus sistemas.
        $totalUsosComunidade = Campanha::whereIn('sistema_id', $sistemaIds)
            ->whereHas('mestre', fn ($q) => $q->where('user_id', '!=', Auth::id()))
            ->count();

        $modulosRecentes = Modulo::whereIn('sistema_id', $sistemaIds)
            ->withCount(['conteudos', 'campos'])
            ->with('sistema:id,nome')
            ->latest('updated_at')
            ->take(5)
            ->get();

        return view('criador.painel', [
            'sistemas'            => $sistemas,
            'totalSistemas'       => $totalSistemas,
            'totalModulos'        => $totalModulos,
            'totalItens'          => $totalItens,
            'totalUsosComunidade' => $totalUsosComunidade,
            'modulosRecentes'     => $modulosRecentes,
        ]);
    }
}
