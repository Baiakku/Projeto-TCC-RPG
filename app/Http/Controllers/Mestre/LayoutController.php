<?php

namespace App\Http\Controllers\Mestre;

use App\Http\Controllers\Controller;
use App\Models\MesaLayout;
use App\Models\MesaVirtual;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class LayoutController extends Controller
{
    public function index()
    {
        $mestreId = Auth::user()->mestre->id;

        return view('mestre.layouts.index', [
            'layouts' => MesaLayout::where('mestre_id', $mestreId)
                ->withCount(['paredes', 'grupos'])
                ->orderByDesc('updated_at')
                ->get(),
        ]);
    }

    // Visão global: layouts PÚBLICOS de qualquer mestre (não só os seus) --
    // mesma ideia do SistemaController::explorar do Criador.
    public function explorar()
    {
        $mestreId = Auth::user()->mestre->id;

        return view('mestre.layouts.explorar', [
            'layouts' => MesaLayout::publicos()
                ->where('mestre_id', '!=', $mestreId)
                ->with('mestre.user:id,name')
                ->withCount(['paredes', 'grupos'])
                ->orderByDesc('created_at')
                ->get(),
        ]);
    }

    public function create()
    {
        return view('mestre.layouts.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'nome' => ['required', 'string', 'min:3', 'max:100'],
            'descricao' => ['nullable', 'string', 'max:1000'],
            // sem regra de validação pro checkbox -- o navegador manda
            // "on" quando marcado (não "1"/"true", que é o que a regra
            // "boolean" do Laravel aceita) ou nada quando desmarcado;
            // $request->boolean() abaixo já normaliza os dois casos.
        ], [
            'nome.required' => 'O nome do layout é obrigatório.',
            'nome.min' => 'O nome deve ter pelo menos 3 caracteres.',
            'nome.max' => 'O nome não pode ultrapassar 100 caracteres.',
            'descricao.max' => 'A descrição não pode ultrapassar 1000 caracteres.',
        ]);

        $layout = Auth::user()->mestre->mesaLayouts()->create([
            'nome' => $validated['nome'],
            'descricao' => $validated['descricao'] ?? null,
            'publico' => $request->boolean('publico'),
            'grid_tipo' => MesaVirtual::GRID_QUADRADO,
        ]);

        return redirect()->route('mestre.layouts.edit', $layout);
    }

    public function edit(MesaLayout $layout)
    {
        $this->autorizar($layout);

        return view('mestre.layouts.edit', compact('layout'));
    }

    public function destroy(MesaLayout $layout)
    {
        $this->autorizar($layout);

        if ($layout->imagem_fundo) {
            Storage::disk('public')->delete($layout->imagem_fundo);
        }

        $nome = $layout->nome;
        $layout->delete();

        return redirect()->route('mestre.layouts.index')->with('success', "Layout \"{$nome}\" excluído.");
    }

    private function autorizar(MesaLayout $layout): void
    {
        abort_if($layout->mestre_id !== Auth::user()->mestre?->id, 403);
    }
}
