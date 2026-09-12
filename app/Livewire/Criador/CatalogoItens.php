<?php

namespace App\Livewire\Criador;

use App\Models\Modulo;
use App\Models\ModuloConteudo;
use App\Models\Sistema;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class CatalogoItens extends Component
{
    use WithPagination;

    #[Url(history: true)]
    public string $busca = '';

    public ?int $sistemaFiltro = null;
    public ?int $moduloFiltro = null;
    public ?string $visibilidadeFiltro = null;

    public function updatingBusca(): void
    {
        $this->resetPage();
    }

    // Ao trocar de sistema, o módulo escolhido antes pode nem pertencer a ele
    // mais -- zera pra evitar filtro incoerente (sistema A + módulo de B).
    public function updatedSistemaFiltro(): void
    {
        $this->moduloFiltro = null;
        $this->resetPage();
    }

    public function updatedModuloFiltro(): void
    {
        $this->resetPage();
    }

    public function filtrarVisibilidade(?string $valor): void
    {
        $this->visibilidadeFiltro = $valor;
        $this->resetPage();
    }

    protected function query()
    {
        $criador = Auth::user()->criador;

        $q = ModuloConteudo::whereHas('modulo', fn ($m) => $m->whereIn('sistema_id', $criador->sistemaIdsEditaveis()))
            ->with(['modulo:id,nome,sistema_id', 'modulo.sistema:id,nome'])
            ->latest();

        if ($this->sistemaFiltro) {
            $q->whereHas('modulo', fn ($m) => $m->where('sistema_id', $this->sistemaFiltro));
        }

        if ($this->moduloFiltro) {
            $q->where('modulo_id', $this->moduloFiltro);
        }

        if ($this->visibilidadeFiltro) {
            $q->where('visibilidade', $this->visibilidadeFiltro);
        }

        if ($this->busca !== '') {
            $q->where('nome', 'like', '%' . $this->busca . '%');
        }

        return $q;
    }

    public function render()
    {
        $criador = Auth::user()->criador;

        $sistemas = Sistema::whereIn('id', $criador->sistemaIdsEditaveis())->orderBy('nome')->get(['id', 'nome']);

        $modulosDisponiveis = $this->sistemaFiltro
            ? Modulo::where('sistema_id', $this->sistemaFiltro)->orderBy('nome')->get(['id', 'nome'])
            : collect();

        return view('livewire.criador.catalogo-itens', [
            'itens'              => $this->query()->paginate(15),
            'sistemas'           => $sistemas,
            'modulosDisponiveis' => $modulosDisponiveis,
        ]);
    }
}
