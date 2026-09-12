<?php

namespace App\Http\Controllers\Jogador;

use App\Http\Controllers\Controller;
use App\Models\Ficha;
use App\Models\Sistema;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * CRUD "de metadado" da ficha (nome, qual sistema, excluir) -- o preenchimento
 * de verdade (atributos e conteúdos escolhidos) acontece na tela de edição,
 * que é toda o componente Livewire App\Livewire\Jogador\FichaEditor.
 */
class FichaController extends Controller
{
    public function index()
    {
        $fichas = Auth::user()->jogador->fichas()
            ->with('sistema:id,nome')
            ->latest()
            ->get();

        return view('jogador.personagens.index', compact('fichas'));
    }

    public function create()
    {
        return view('jogador.personagens.create', [
            // só sistemas públicos -- mesma regra usada pra "Explorar Layouts":
            // conteúdo de um criador só fica visível pra todo mundo se ele
            // marcou como público.
            'sistemas' => Sistema::publicos()->orderBy('nome')->get(['id', 'nome', 'descricao']),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'nome'       => ['required', 'string', 'min:2', 'max:100'],
            'sistema_id' => ['required', 'exists:sistemas,id'],
        ], [
            'nome.required' => 'Dê um nome ao personagem.',
            'nome.min'      => 'O nome deve ter pelo menos 2 caracteres.',
        ]);

        $sistema = Sistema::publicos()->findOrFail($validated['sistema_id']);

        $ficha = Auth::user()->jogador->fichas()->create([
            'sistema_id' => $sistema->id,
            'nome'       => $validated['nome'],
        ]);

        return redirect()
            ->route('jogador.personagens.edit', $ficha)
            ->with('success', "\"{$ficha->nome}\" criado com sucesso!");
    }

    public function edit(Ficha $ficha)
    {
        $this->autorizar($ficha);

        return view('jogador.personagens.edit', compact('ficha'));
    }

    public function destroy(Ficha $ficha)
    {
        $this->autorizar($ficha);

        $nome = $ficha->nome;
        $ficha->delete();

        return redirect()
            ->route('jogador.personagens.index')
            ->with('success', "\"{$nome}\" excluído.");
    }

    private function autorizar(Ficha $ficha): void
    {
        abort_if($ficha->jogador_id !== Auth::user()->jogador?->id, 403);
    }
}
