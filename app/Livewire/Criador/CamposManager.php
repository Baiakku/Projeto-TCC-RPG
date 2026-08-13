<?php

namespace App\Livewire\Criador;

use App\Models\Campo;
use App\Models\Modulo;
use Livewire\Component;

class CamposManager extends Component
{
    public Modulo $modulo;

    // form de "novo campo"
    public string $novoNome = '';
    public string $novoTipo = 'texto';
    public bool $novoNecessario = false;
    public string $novoOpcoes = ''; // só usado quando novoTipo === 'lista', separado por vírgula

    // edição inline de um campo já existente
    public ?int $editandoId = null;
    public string $editNome = '';
    public string $editTipo = 'texto';
    public bool $editNecessario = false;
    public string $editOpcoes = '';

    protected function camposQuery()
    {
        return $this->modulo->campos()->orderBy('ordem')->get();
    }

    public function adicionar(): void
    {
        $this->validate([
            'novoNome' => ['required', 'string', 'min:2', 'max:80'],
            'novoTipo' => ['required', 'in:texto,numero,lista,booleano,dado'],
        ], [
            'novoNome.required' => 'Dê um nome ao campo.',
            'novoNome.min'      => 'O nome deve ter pelo menos 2 caracteres.',
        ]);

        $proximaOrdem = ($this->modulo->campos()->max('ordem') ?? 0) + 1;

        Campo::create([
            'modulo_id'   => $this->modulo->id,
            'nome'        => $this->novoNome,
            'tipo'        => $this->novoTipo,
            'opcoes_json' => $this->novoTipo === 'lista' ? $this->parseOpcoes($this->novoOpcoes) : null,
            'necessario'  => $this->novoNecessario,
            'ordem'       => $proximaOrdem,
        ]);

        $this->reset(['novoNome', 'novoNecessario', 'novoOpcoes']);
        $this->novoTipo = 'texto';
    }

    protected function parseOpcoes(string $texto): array
    {
        return collect(explode(',', $texto))
            ->map(fn ($v) => trim($v))
            ->filter()
            ->values()
            ->all();
    }

    public function editar(int $id): void
    {
        $campo = $this->modulo->campos()->findOrFail($id);

        $this->editandoId     = $campo->id;
        $this->editNome       = $campo->nome;
        $this->editTipo       = $campo->tipo;
        $this->editNecessario = $campo->necessario;
        $this->editOpcoes     = $campo->opcoes_json ? implode(', ', $campo->opcoes_json) : '';
    }

    public function cancelarEdicao(): void
    {
        $this->editandoId = null;
    }

    public function salvarEdicao(): void
    {
        $this->validate([
            'editNome' => ['required', 'string', 'min:2', 'max:80'],
            'editTipo' => ['required', 'in:texto,numero,lista,booleano,dado'],
        ]);

        $campo = $this->modulo->campos()->findOrFail($this->editandoId);

        $campo->update([
            'nome'        => $this->editNome,
            'tipo'        => $this->editTipo,
            'opcoes_json' => $this->editTipo === 'lista' ? $this->parseOpcoes($this->editOpcoes) : null,
            'necessario'  => $this->editNecessario,
        ]);

        $this->editandoId = null;
    }

    public function excluir(int $id): void
    {
        $this->modulo->campos()->where('id', $id)->delete();
    }

    // Sem drag-and-drop por enquanto (exigiria uma lib JS tipo SortableJS) --
    // subir/descer troca a "ordem" com o vizinho, suficiente pra reorganizar.
    public function mover(int $id, string $direcao): void
    {
        $campos = $this->camposQuery();
        $index = $campos->search(fn ($c) => $c->id === $id);

        if ($index === false) {
            return;
        }

        $alvo = $direcao === 'up' ? $index - 1 : $index + 1;

        if ($alvo < 0 || $alvo >= $campos->count()) {
            return;
        }

        $atual = $campos[$index];
        $vizinho = $campos[$alvo];

        $ordemTemp = $atual->ordem;
        $atual->update(['ordem' => $vizinho->ordem]);
        $vizinho->update(['ordem' => $ordemTemp]);
    }

    public function render()
    {
        return view('livewire.criador.campos-manager', [
            'campos' => $this->camposQuery(),
        ]);
    }
}
