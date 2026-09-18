<?php

namespace App\Http\Controllers\Mestre;

use App\Http\Controllers\Controller;
use App\Models\Estrutura;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EstruturaController extends Controller
{
    public function index()
    {
        $mestreId = Auth::user()->mestre->id;

        return view('mestre.estruturas.index', [
            'estruturas' => Estrutura::where('mestre_id', $mestreId)
                ->withCount('paredes')
                ->orderByDesc('updated_at')
                ->get(),
        ]);
    }

    // Visão global: estruturas PÚBLICAS de qualquer mestre (não só as
    // suas) -- mesma ideia do LayoutController::explorar.
    public function explorar()
    {
        $mestreId = Auth::user()->mestre->id;

        return view('mestre.estruturas.explorar', [
            'estruturas' => Estrutura::publicos()
                ->where('mestre_id', '!=', $mestreId)
                ->with('mestre.user:id,name')
                ->withCount('paredes')
                ->orderByDesc('created_at')
                ->get(),
        ]);
    }

    public function create()
    {
        return view('mestre.estruturas.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'nome' => ['required', 'string', 'min:3', 'max:100'],
            'descricao' => ['nullable', 'string', 'max:1000'],
        ], [
            'nome.required' => 'O nome da estrutura é obrigatório.',
            'nome.min' => 'O nome deve ter pelo menos 3 caracteres.',
            'nome.max' => 'O nome não pode ultrapassar 100 caracteres.',
            'descricao.max' => 'A descrição não pode ultrapassar 1000 caracteres.',
        ]);

        $estrutura = Auth::user()->mestre->estruturas()->create([
            'nome' => $validated['nome'],
            'descricao' => $validated['descricao'] ?? null,
            'publico' => $request->boolean('publico'),
        ]);

        return redirect()->route('mestre.estruturas.edit', $estrutura);
    }

    public function edit(Estrutura $estrutura)
    {
        $this->autorizar($estrutura);

        return view('mestre.estruturas.edit', compact('estrutura'));
    }

    public function destroy(Estrutura $estrutura)
    {
        $this->autorizar($estrutura);

        $nome = $estrutura->nome;
        $estrutura->delete();

        return redirect()->route('mestre.estruturas.index')->with('success', "Estrutura \"{$nome}\" excluída.");
    }

    private function autorizar(Estrutura $estrutura): void
    {
        abort_if($estrutura->mestre_id !== Auth::user()->mestre?->id, 403);
    }
}
