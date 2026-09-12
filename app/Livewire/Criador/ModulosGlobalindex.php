<?php

namespace App\Livewire\Criador;

use App\Models\Modulo;
use App\Models\Sistema;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class ModulosGlobalIndex extends Component
{
    public string $busca = '';
    public ?int $sistemaFiltro = null;
    public ?string $filtro = null; // null | ativos | inativos

    protected function query()
    {
        $criador = Auth::user()->criador;

        $q = Modulo::whereIn('sistema_id', $criador->sistemaIdsEditaveis())
            ->withCount(['conteudos', 'campos'])
            ->with('sistema:id,nome')
            ->orderBy('nome');

        if ($this->sistemaFiltro) {
            $q->where('sistema_id', $this->sistemaFiltro);
        }

        if ($this->filtro === 'ativos') {
            $q->where('ativo', true);
        } elseif ($this->filtro === 'inativos') {
            $q->where('ativo', false);
        }

        if ($this->busca !== '') {
            $q->where('nome', 'like', '%' . $this->busca . '%');
        }

        return $q;
    }

    public function filtrar(?string $filtro): void
    {
        $this->filtro = $filtro;
    }

    public function filtrarSistema(?int $id): void
    {
        $this->sistemaFiltro = $id;
    }

    public function render()
    {
        $criador = Auth::user()->criador;

        return view('livewire.criador.modulos-global-index', [
            'modulos'  => $this->query()->get(),
            'sistemas' => Sistema::whereIn('id', $criador->sistemaIdsEditaveis())->orderBy('nome')->get(['id', 'nome']),
        ]);
    }
}
