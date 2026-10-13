<?php

namespace App\Livewire\Mestre;

use App\Models\Estrutura;
use App\Models\MesaVirtual;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * Editor de estrutura "solta" (sem sessão, sem campanha, sem
 * jogadores) -- o mestre monta um pedacinho de mapa (paredes/portas/
 * janelas relativas a uma origem) num tabuleiro em branco, uma vez, e
 * salva pra carimbar depois em qualquer mesa (ver MesaVirtualBoard::
 * posicionarEstrutura()). Bem mais simples que LayoutEditor: sem fundo
 * de imagem nem salas de névoa -- uma estrutura é só o punhado de
 * segmentos em si, nada de "mapa completo".
 */
class EstruturaEditor extends Component
{
    public Estrutura $estrutura;

    public bool $editandoDetalhes = false;
    public string $nome = '';
    public string $descricao = '';
    public bool $publico = false;

    public string $gridTipo = MesaVirtual::GRID_QUADRADO;

    // 'mover' | 'parede' -- controla o que o clique-e-arraste no
    // tabuleiro faz (ver iniciarAcao() no blade).
    public string $ferramenta = 'mover';

    // decidem o que o próximo arraste desenha -- segmento comum (as duas
    // false, padrão), porta ou janela (mesmo padrão de MesaVirtualBoard).
    public bool $desenhandoComoPorta = false;
    public bool $desenhandoComoJanela = false;

    public function mount(Estrutura $estrutura): void
    {
        $this->autorizar($estrutura);

        $this->estrutura = $estrutura;
        $this->nome = $estrutura->nome;
        $this->descricao = $estrutura->descricao ?? '';
        $this->publico = $estrutura->publico;
        $this->gridTipo = $estrutura->grid_tipo;
    }

    protected function autorizar(Estrutura $estrutura): void
    {
        abort_if($estrutura->mestre_id !== Auth::user()->mestre?->id, 403);
    }

    // ── detalhes (nome/descrição/visibilidade) ──────────────────────────────

    /**
     * Clicar no botão de novo com o painel já aberto FECHA ele (toggle) --
     * mesmo padrão de App\Livewire\Concerns\GerenciaLayoutDaMesa::
     * iniciarEdicaoLayout() (a mesa virtual de sessão).
     */
    public function iniciarEdicaoDetalhes(): void
    {
        $this->editandoDetalhes = ! $this->editandoDetalhes;
    }

    public function salvarDetalhes(): void
    {
        $validated = $this->validate([
            'nome' => ['required', 'string', 'min:3', 'max:100'],
            'descricao' => ['nullable', 'string', 'max:1000'],
        ]);

        $this->estrutura->update([
            'nome' => $validated['nome'],
            'descricao' => $validated['descricao'] !== '' ? $validated['descricao'] : null,
            'publico' => $this->publico,
        ]);

        $this->editandoDetalhes = false;
    }

    // ── grid ─────────────────────────────────────────────────────────────────

    public function salvarGridTipo(): void
    {
        abort_unless(in_array($this->gridTipo, [
            MesaVirtual::GRID_SEM_GRID, MesaVirtual::GRID_QUADRADO, MesaVirtual::GRID_HEXAGONAL,
        ], true), 422);

        $this->estrutura->update(['grid_tipo' => $this->gridTipo]);
    }

    // ── segmentos (parede/porta/janela) ──────────────────────────────────────

    /**
     * Troca o que o próximo arraste vai criar -- 1 método só, não 3
     * botões mexendo direto em 2 props com `$set()` encadeado (essa
     * cadeia se mostrou não-confiável testando a mesma feature em
     * MesaVirtualBoard::selecionarTipoDeParede() -- ver docs/
     * decisoes-estruturais.md).
     */
    public function selecionarTipoDeParede(string $tipo): void
    {
        $this->desenhandoComoPorta = $tipo === 'porta';
        $this->desenhandoComoJanela = $tipo === 'janela';
    }

    /**
     * Retorna a parede recém-criada (formato associativo, igual
     * $paredesJson em render()) pro Alpine inserir direto no array
     * `paredes` que ele mesmo mantém -- ver comentário em
     * estrutura-editor.blade.php sobre por que a lista de paredes não
     * depende mais do morph do Livewire pra se atualizar.
     *
     * @return array{id:int,x1:float,y1:float,x2:float,y2:float,ehPorta:bool,ehJanela:bool}|null
     */
    public function criarParede(float $x1, float $y1, float $x2, float $y2): ?array
    {
        if (abs($x1 - $x2) < 0.01 && abs($y1 - $y2) < 0.01) {
            return null;
        }

        $parede = $this->estrutura->paredes()->create([
            ...compact('x1', 'y1', 'x2', 'y2'),
            'eh_porta' => $this->desenhandoComoPorta,
            'eh_janela' => $this->desenhandoComoJanela,
        ]);

        return [
            'id' => $parede->id,
            'x1' => $parede->x1, 'y1' => $parede->y1, 'x2' => $parede->x2, 'y2' => $parede->y2,
            'ehPorta' => $parede->eh_porta,
            'ehJanela' => $parede->eh_janela,
        ];
    }

    public function removerParede(int $paredeId): void
    {
        $this->estrutura->paredes()->where('id', $paredeId)->delete();
    }

    public function limparParedes(): void
    {
        $this->estrutura->paredes()->delete();
    }

    public function render()
    {
        $paredesJson = $this->estrutura->paredes->map(fn ($p) => [
            'id' => $p->id,
            'x1' => $p->x1, 'y1' => $p->y1, 'x2' => $p->x2, 'y2' => $p->y2,
            'ehPorta' => $p->eh_porta,
            'ehJanela' => $p->eh_janela,
        ])->values()->all();

        return view('livewire.mestre.estrutura-editor', [
            'paredesJson' => $paredesJson,
        ]);
    }
}
