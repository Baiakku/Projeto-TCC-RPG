<?php

namespace App\Http\Controllers\Mestre;

use App\Http\Controllers\Controller;
use App\Models\Campanha;
use App\Models\Sistema;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CampanhaController extends Controller
{
    public function index()
    {
        // A busca/filtro/listagem em si agora é responsabilidade do componente
        // Livewire <livewire:mestre.campanhas-index /> embutido nessa view --
        // ele faz sua própria query reativamente. Esse método só entrega a "casca"
        // da página (layout, breadcrumb).
        return view('mestre.campanhas.index');
    }

    public function create()
    {
        $sistemas = Sistema::query()
            ->where('publico', true)
            ->orWhere(function ($q) {
                $q->whereHas('criador', fn ($c) =>
                    $c->where('user_id', Auth::id()) // corrigido: era 'usuario_id'
                );
            })
            ->orderBy('nome')
            ->get(['id', 'nome', 'descricao']);

        return view('mestre.campanhas.create', compact('sistemas'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'nome'      => ['required', 'string', 'min:3', 'max:150'],
            'sistema_id'=> ['required', 'exists:sistemas,id'],
            'descricao' => ['nullable', 'string', 'max:2000'],
        ], [
            'nome.required'       => 'O nome da campanha é obrigatório.',
            'nome.min'            => 'O nome deve ter pelo menos 3 caracteres.',
            'nome.max'            => 'O nome não pode ultrapassar 150 caracteres.',
            'sistema_id.required' => 'Escolha um sistema para a campanha.',
            'sistema_id.exists'   => 'Sistema inválido.',
            'descricao.max'       => 'A descrição não pode ultrapassar 2000 caracteres.',
        ]);

        $mestre = Auth::user()->mestre;

        $campanha = $mestre->campanhas()->create([
            'sistema_id' => $validated['sistema_id'],
            'nome'       => $validated['nome'],
            'descricao'  => $validated['descricao'] ?? null,
            'status'     => Campanha::STATUS_ATIVA,
        ]);

        return redirect()
            ->route('mestre.campanhas.show', $campanha)
            ->with('success', "Campanha \"{$campanha->nome}\" criada com sucesso! Código de convite: {$campanha->codigo}");
    }

    public function show(Campanha $campanha)
    {
        $this->autorizarMestre($campanha);

        $campanha->load([
            'sistema:id,nome',
            'jogadores.user:id,name',
            'sessoes' => fn ($q) => $q->latest()->take(3),
            'notas'   => fn ($q) => $q->latest()->take(4),
        ]);

        $campanha->loadCount('jogadores');

        return view('mestre.campanhas.show', compact('campanha'));
    }

    public function edit(Campanha $campanha)
    {
        $this->autorizarMestre($campanha);

        $sistemas = Sistema::query()
            ->where('publico', true)
            ->orWhere(function ($q) {
                $q->whereHas('criador', fn ($c) =>
                    $c->where('user_id', Auth::id()) // corrigido: era 'usuario_id'
                );
            })
            ->orderBy('nome')
            ->get(['id', 'nome']);

        return view('mestre.campanhas.edit', compact('campanha', 'sistemas'));
    }

    public function update(Request $request, Campanha $campanha)
    {
        $this->autorizarMestre($campanha);

        $validated = $request->validate([
            'nome'      => ['required', 'string', 'min:3', 'max:150'],
            'sistema_id'=> ['required', 'exists:sistemas,id'],
            'descricao' => ['nullable', 'string', 'max:2000'],
            'status'    => ['required', 'in:ativa,pausada,encerrada'],
        ]);

        $campanha->update($validated);

        return redirect()
            ->route('mestre.campanhas.show', $campanha)
            ->with('success', 'Campanha atualizada com sucesso!');
    }

    public function destroy(Campanha $campanha)
    {
        $this->autorizarMestre($campanha);

        $nome = $campanha->nome;
        $campanha->delete();

        return redirect()
            ->route('mestre.campanhas.index')
            ->with('success', "Campanha \"{$nome}\" excluída.");
    }

    private function autorizarMestre(Campanha $campanha): void
    {
        $mestreId = Auth::user()->mestre?->id;

        abort_if($campanha->mestre_id !== $mestreId, 403, 'Acesso não autorizado.');
    }
}