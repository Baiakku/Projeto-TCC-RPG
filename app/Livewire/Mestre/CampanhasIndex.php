<?php

namespace App\Livewire\Mestre;

use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class CampanhasIndex extends Component
{
    use WithPagination;

    // #[Url] espelha essas propriedades na query string (?busca=...&status=...).
    // Isso é opcional, mas é bom pro usuário poder recarregar/compartilhar o link
    // já filtrado, do jeito que a versão antiga com GET fazia.
    #[Url(as: 'busca', history: true)]
    public string $busca = '';

    #[Url(as: 'status', history: true)]
    public ?string $status = null;

    public ?int $confirmandoExclusaoId = null;
    public string $confirmandoExclusaoNome = '';

    // Sempre que a busca ou o filtro mudam, volta pra página 1 -- senão o usuário
    // pode ficar "preso" numa página 4 que não existe mais depois de filtrar.
    public function updatingBusca(): void
    {
        $this->resetPage();
    }

    public function filtrarStatus(?string $status): void
    {
        $this->status = $status;
        $this->resetPage();
    }

    public function confirmarExclusao(int $id, string $nome): void
    {
        $this->confirmandoExclusaoId = $id;
        $this->confirmandoExclusaoNome = $nome;
    }

    public function cancelarExclusao(): void
    {
        $this->confirmandoExclusaoId = null;
    }

    public function excluir(): void
    {
        $campanha = Auth::user()->mestre->campanhas()->findOrFail($this->confirmandoExclusaoId);
        $nome = $campanha->nome;
        $campanha->delete();

        $this->confirmandoExclusaoId = null;
        session()->flash('success', "Campanha \"{$nome}\" excluída.");
    }

    public function render()
    {
        $query = Auth::user()->mestre->campanhas()
            ->withCount('jogadores')
            ->with('sistema:id,nome')
            ->latest();

        if ($this->status) {
            $query->where('status', $this->status);
        }

        if ($this->busca !== '') {
            $query->where('nome', 'like', '%' . $this->busca . '%');
        }

        return view('livewire.mestre.campanhas-index', [
            'campanhas' => $query->paginate(10),
        ]);
    }
}