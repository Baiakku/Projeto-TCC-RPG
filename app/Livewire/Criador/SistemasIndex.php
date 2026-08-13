<?php

namespace App\Livewire\Criador;

use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class SistemasIndex extends Component
{
    use WithPagination;

    #[Url(as: 'busca', history: true)]
    public string $busca = '';

    #[Url(as: 'status', history: true)]
    public ?string $filtro = null; // null | publico | privado

    public ?int $confirmandoExclusaoId = null;
    public string $confirmandoExclusaoNome = '';

    public function updatingBusca(): void
    {
        $this->resetPage();
    }

    public function filtrar(?string $filtro): void
    {
        $this->filtro = $filtro;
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
        $criador = Auth::user()->criador;
        $sistema = $criador->sistemas()->findOrFail($this->confirmandoExclusaoId);

        // mesma regra do SistemaController::destroy -- não deixa apagar um sistema
        // que já tem módulo ou campanha vinculada (a FK é restrictOnDelete).
        if ($sistema->modulos()->exists() || $sistema->campanhas()->exists()) {
            $this->confirmandoExclusaoId = null;
            session()->flash('erro', 'Não é possível excluir um sistema que já tem módulos ou campanhas vinculadas.');
            return;
        }

        $nome = $sistema->nome;
        $sistema->delete();

        $this->confirmandoExclusaoId = null;
        session()->flash('success', "Sistema \"{$nome}\" excluído.");
    }

    public function render()
    {
        $criador = Auth::user()->criador;

        $query = $criador->sistemas()
            ->withCount(['modulos', 'conteudos'])
            ->with(['sistemaBase:id,nome', 'modulos:id,sistema_id,nome'])
            ->latest();

        if ($this->filtro === 'publico') {
            $query->where('publico', true);
        } elseif ($this->filtro === 'privado') {
            $query->where('publico', false);
        }

        if ($this->busca !== '') {
            $query->where('nome', 'like', '%' . $this->busca . '%');
        }

        return view('livewire.criador.sistemas-index', [
            'sistemas' => $query->paginate(9),
        ]);
    }
}
