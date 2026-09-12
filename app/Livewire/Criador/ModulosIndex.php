<?php

namespace App\Livewire\Criador;

use App\Models\Sistema;
use Livewire\Component;

class ModulosIndex extends Component
{
    public Sistema $sistema;

    public string $busca = '';
    public ?string $filtro = null; // null | ativos | inativos

    public ?int $confirmandoExclusaoId = null;
    public string $confirmandoExclusaoNome = '';

    protected function modulosQuery()
    {
        $query = $this->sistema->modulos()
            ->withCount(['conteudos', 'campos'])
            ->orderBy('nome');

        if ($this->filtro === 'ativos') {
            $query->where('ativo', true);
        } elseif ($this->filtro === 'inativos') {
            $query->where('ativo', false);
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

    public function alternarAtivo(int $id): void
    {
        $modulo = $this->sistema->modulos()->findOrFail($id);
        $modulo->update(['ativo' => ! $modulo->ativo]);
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
        $modulo = $this->sistema->modulos()->findOrFail($this->confirmandoExclusaoId);

        if ($modulo->conteudos()->exists()) {
            $this->confirmandoExclusaoId = null;
            session()->flash('erro', 'Não é possível excluir um módulo que já tem conteúdo cadastrado.');
            return;
        }

        if ($modulo->referenciadoPorCampos()->exists()) {
            $this->confirmandoExclusaoId = null;
            session()->flash('erro', 'Não é possível excluir: um campo de outro módulo faz referência a este.');
            return;
        }

        $nome = $modulo->nome;
        $modulo->delete();

        $this->confirmandoExclusaoId = null;
        session()->flash('success', "Módulo \"{$nome}\" excluído.");
    }

    public function render()
    {
        return view('livewire.criador.modulos-index', [
            'modulos' => $this->modulosQuery()->get(),
        ]);
    }
}
