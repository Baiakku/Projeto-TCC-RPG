<?php

namespace App\Http\Controllers\Criador;

use App\Http\Controllers\Controller;
use App\Models\Modulo;
use App\Models\Sistema;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ModuloController extends Controller
{
    // Visão global: todos os módulos de TODOS os sistemas do criador,
    // diferente de index() que é escopado a 1 sistema só.
    public function todos()
    {
        return view('criador.modulos.todos');
    }

    public function index(Sistema $sistema)
    {
        $this->autorizarCriador($sistema);

        return view('criador.modulos.index', compact('sistema'));
    }

    public function create(Sistema $sistema)
    {
        $this->autorizarCriador($sistema);

        return view('criador.modulos.create', compact('sistema'));
    }

    public function store(Request $request, Sistema $sistema)
    {
        $this->autorizarCriador($sistema);

        $validated = $request->validate([
            'nome' => ['required', 'string', 'min:2', 'max:80'],
        ], [
            'nome.required' => 'O nome do módulo é obrigatório.',
            'nome.min'      => 'O nome deve ter pelo menos 2 caracteres.',
            'nome.max'      => 'O nome não pode ultrapassar 80 caracteres.',
        ]);

        $modulo = $sistema->modulos()->create([
            'nome'  => $validated['nome'],
            'ativo' => true,
        ]);

        return redirect()
            ->route('criador.sistemas.modulos.edit', [$sistema, $modulo])
            ->with('success', "Módulo \"{$modulo->nome}\" criado com sucesso!");
    }

    public function edit(Sistema $sistema, Modulo $modulo)
    {
        $this->autorizarCriador($sistema);
        $this->autorizarModulo($sistema, $modulo);

        return view('criador.modulos.edit', compact('sistema', 'modulo'));
    }

    public function update(Request $request, Sistema $sistema, Modulo $modulo)
    {
        $this->autorizarCriador($sistema);
        $this->autorizarModulo($sistema, $modulo);

        $validated = $request->validate([
            'nome'  => ['required', 'string', 'min:2', 'max:80'],
            'ativo' => ['boolean'],
        ]);

        $modulo->update([
            'nome'  => $validated['nome'],
            'ativo' => $request->boolean('ativo'),
        ]);

        return redirect()
            ->route('criador.sistemas.modulos.edit', [$sistema, $modulo])
            ->with('success', 'Módulo atualizado com sucesso!');
    }

    public function destroy(Sistema $sistema, Modulo $modulo)
    {
        $this->autorizarCriador($sistema);
        $this->autorizarModulo($sistema, $modulo);

        // campos são cascadeOnDelete (somem junto, sem problema -- são só
        // definição de schema). conteudos são restrictOnDelete -- aqui sim
        // precisa barrar antes de virar um erro de FK feio.
        if ($modulo->conteudos()->exists()) {
            return back()->with('erro', 'Não é possível excluir um módulo que já tem conteúdo cadastrado.');
        }

        $nome = $modulo->nome;
        $modulo->delete();

        return redirect()
            ->route('criador.sistemas.modulos.index', $sistema)
            ->with('success', "Módulo \"{$nome}\" excluído.");
    }

    private function autorizarCriador(Sistema $sistema): void
    {
        $criadorId = Auth::user()->criador?->id;

        abort_if($sistema->criador_id !== $criadorId, 403, 'Acesso não autorizado.');
    }

    private function autorizarModulo(Sistema $sistema, Modulo $modulo): void
    {
        abort_if($modulo->sistema_id !== $sistema->id, 404);
    }
}
