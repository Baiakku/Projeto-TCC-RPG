<?php

namespace App\Livewire\Criador;

use App\Models\Sistema;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class ExplorarSistemas extends Component
{
    use WithPagination;

    #[Url(history: true)]
    public string $busca = '';

    public string $ordenar = 'populares'; // populares | recentes | nome

    protected function query()
    {
        $q = Sistema::where('publico', true)
            ->withCount(['modulos', 'conteudos', 'campanhas'])
            ->with(['criador.user:id,name', 'sistemaBase:id,nome']);

        if ($this->busca !== '') {
            $q->where('nome', 'like', '%' . $this->busca . '%');
        }

        return match ($this->ordenar) {
            'recentes' => $q->latest(),
            'nome'     => $q->orderBy('nome'),
            default    => $q->orderByDesc('campanhas_count'),
        };
    }

    public function updatingBusca(): void
    {
        $this->resetPage();
    }

    public function ordenarPor(string $criterio): void
    {
        $this->ordenar = $criterio;
        $this->resetPage();
    }

    public function render()
    {
        return view('livewire.criador.explorar-sistemas', [
            'sistemas'     => $this->query()->paginate(9),
            'meuCriadorId' => Auth::user()->criador?->id,
        ]);
    }
}
