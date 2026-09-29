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
            ->withCount(['conteudos', 'campos']);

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

    // Só faz sentido em módulo papel=catalogo (ver ModuloController::update()
    // -- mesma trava lá pro form completo). Aqui nem mostra o botão pra um
    // módulo papel=ficha (ver a view), mas travar de novo no back-end evita
    // uma chamada direta via devtools deixando o módulo num estado sem
    // sentido.
    public function alternarVisivelParaJogador(int $id): void
    {
        $modulo = $this->sistema->modulos()->findOrFail($id);

        if (! $modulo->ehCatalogo()) {
            return;
        }

        $modulo->update(['visivel_para_jogador' => ! $modulo->visivel_para_jogador]);
    }

    // Mesma trava/motivo de alternarVisivelParaJogador() acima -- só
    // módulo catálogo tem "itens que o jogador escolhe" pra limitar a 1.
    public function alternarSelecaoUnica(int $id): void
    {
        $modulo = $this->sistema->modulos()->findOrFail($id);

        if (! $modulo->ehCatalogo()) {
            return;
        }

        $modulo->update(['selecao_unica' => ! $modulo->selecao_unica]);
    }

    /**
     * Sem drag-and-drop por enquanto (mesmo motivo/limitação de
     * CamposManager::mover()) -- subir/descer troca a "ordem" com o
     * vizinho. Opera sempre na lista COMPLETA (sem busca/filtro) do
     * sistema, nunca na lista filtrada exibida em modulosQuery() --
     * trocar com o "vizinho" de uma lista filtrada moveria o módulo pra
     * perto de um item que não é realmente adjacente na ordem de
     * verdade. A view só mostra os botões quando não há busca/filtro
     * ativo, pelo mesmo motivo.
     */
    public function mover(int $id, string $direcao): void
    {
        $modulos = $this->sistema->modulos()->get();
        $index = $modulos->search(fn ($m) => $m->id === $id);

        if ($index === false) {
            return;
        }

        $alvo = $direcao === 'up' ? $index - 1 : $index + 1;

        if ($alvo < 0 || $alvo >= $modulos->count()) {
            return;
        }

        $atual = $modulos[$index];
        $vizinho = $modulos[$alvo];

        $ordemTemp = $atual->ordem;
        $atual->update(['ordem' => $vizinho->ordem]);
        $vizinho->update(['ordem' => $ordemTemp]);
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
