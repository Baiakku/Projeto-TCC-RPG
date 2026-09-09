<?php

namespace App\Livewire\Criador;

use App\Models\Modulo;
use Livewire\Component;

class ConteudosIndex extends Component
{
    public Modulo $modulo;

    public string $busca = '';
    public ?string $filtro = null; // null | privado | campanha | publico

    public ?int $confirmandoExclusaoId = null;
    public string $confirmandoExclusaoNome = '';

    protected function conteudosQuery()
    {
        $query = $this->modulo->conteudos()
            ->with('criador.user:id,name')
            ->latest();

        if ($this->filtro) {
            $query->where('visibilidade', $this->filtro);
        }

        if ($this->busca !== '') {
            $query->where('nome', 'like', '%' . $this->busca . '%');
        }

        return $query;
    }

    public function filtrar(?string $filtro): void
    {
        $this->filtro = $filtro;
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
        $conteudo = $this->modulo->conteudos()->findOrFail($this->confirmandoExclusaoId);

        if ($conteudo->usadoComoPrerequisitoEm()->exists()) {
            $this->confirmandoExclusaoId = null;
            session()->flash('erro', 'Não é possível excluir: outro conteúdo tem este como pré-requisito.');
            return;
        }

        $nome = $conteudo->nome;
        $conteudo->delete();

        $this->confirmandoExclusaoId = null;
        session()->flash('success', "\"{$nome}\" excluído.");
    }

    public function render()
    {
        return view('livewire.criador.conteudos-index', [
            'conteudos' => $this->conteudosQuery()->get(),
        ]);
    }
}