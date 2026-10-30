<?php

namespace App\Livewire\Mestre;

use App\Models\MesaLayout;
use App\Models\MesaLayoutGrupo;
use App\Models\MesaLayoutGrupoCelula;
use App\Models\MesaVirtual;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Editor de layout de mesa "solto" (sem sessão, sem campanha, sem
 * jogadores) -- o mestre monta grid/fundo/paredes/salas uma vez e salva
 * pra reaproveitar depois. Bem mais simples que MesaVirtualBoard: sem
 * token, sem chat, sem combate, sem broadcast (é edição solo, não tem
 * ninguém mais olhando essa tela ao mesmo tempo).
 */
class LayoutEditor extends Component
{
    use WithFileUploads;

    public MesaLayout $layout;

    public bool $editandoDetalhes = false;
    public string $nome = '';
    public string $descricao = '';
    public bool $publico = false;

    public string $gridTipo = MesaVirtual::GRID_QUADRADO;

    public $novaImagemFundo = null;

    // 'mover' | 'parede' | 'sala' -- controla o que o clique-e-arraste no
    // tabuleiro faz (ver iniciarAcao() no blade).
    public string $ferramenta = 'mover';

    public function mount(MesaLayout $layout): void
    {
        $this->autorizar($layout);

        $this->layout = $layout;
        $this->nome = $layout->nome;
        $this->descricao = $layout->descricao ?? '';
        $this->publico = $layout->publico;
        $this->gridTipo = $layout->grid_tipo;
    }

    protected function autorizar(MesaLayout $layout): void
    {
        abort_if($layout->mestre_id !== Auth::user()->mestre?->id, 403);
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

        $this->layout->update([
            'nome' => $validated['nome'],
            'descricao' => $validated['descricao'] !== '' ? $validated['descricao'] : null,
            'publico' => $this->publico,
        ]);

        $this->editandoDetalhes = false;
    }

    // ── grid / fundo ─────────────────────────────────────────────────────────

    public function salvarGridTipo(): void
    {
        abort_unless(in_array($this->gridTipo, [
            MesaVirtual::GRID_SEM_GRID, MesaVirtual::GRID_QUADRADO, MesaVirtual::GRID_HEXAGONAL,
        ], true), 422);

        $this->layout->update(['grid_tipo' => $this->gridTipo]);
    }

    /**
     * Retorna a calibração nova pro Alpine sincronizar direto, mesmo
     * motivo de MesaVirtualBoard::salvarImagemFundo() (não repetido
     * aqui).
     *
     * @return array{largura:float,altura:float,offsetX:float,offsetY:float}
     */
    public function salvarImagemFundo(): array
    {
        $this->validate(['novaImagemFundo' => 'required|image|max:5120']);

        if ($this->layout->imagem_fundo) {
            Storage::disk('public')->delete($this->layout->imagem_fundo);
        }

        // chute inicial de tamanho (em células): 10 de largura, altura
        // pela proporção natural do arquivo -- igual MesaVirtualBoard::
        // salvarImagemFundo().
        $dimensoes = @getimagesize($this->novaImagemFundo->getRealPath());
        $largura = 10.0;
        $altura = ($dimensoes && $dimensoes[0] > 0) ? $largura * ($dimensoes[1] / $dimensoes[0]) : 10.0;

        // offsetX/Y negativos centralizam a imagem onde a câmera já
        // está, igual MesaVirtualBoard::salvarImagemFundo() (sem isso,
        // só o canto dela ficaria visível até o mestre mover a câmera
        // ou arrastar).
        $fundo = ['largura' => $largura, 'altura' => $altura, 'offsetX' => -$largura / 2, 'offsetY' => -$altura / 2];

        $config = $this->layout->config_json ?? [];
        // reseta o ajuste de posição/tamanho -- a calibração antiga era
        // pra uma imagem diferente.
        $config['fundo'] = $fundo;

        $this->layout->update([
            'imagem_fundo' => $this->novaImagemFundo->store('layouts-fundos', 'public'),
            'config_json' => $config,
        ]);

        $this->novaImagemFundo = null;

        return $fundo;
    }

    public function removerImagemFundo(): void
    {
        if ($this->layout->imagem_fundo) {
            Storage::disk('public')->delete($this->layout->imagem_fundo);

            $config = $this->layout->config_json ?? [];
            unset($config['fundo']);

            $this->layout->update(['imagem_fundo' => null, 'config_json' => $config]);
        }
    }

    /**
     * Ajuste de posição/tamanho da imagem de fundo -- ver
     * MesaVirtualBoard::salvarCalibracaoFundo() pro mesmo mecanismo
     * (arrastar/alças/rolar no Alpine, só chama isso quando o mestre
     * clica "Salvar ajuste"). largura/altura em células, não pixel.
     */
    public function salvarCalibracaoFundo(float $largura, float $altura, float $offsetX, float $offsetY): void
    {
        abort_if($largura <= 0 || $altura <= 0, 422);

        $config = $this->layout->config_json ?? [];
        $config['fundo'] = compact('largura', 'altura', 'offsetX', 'offsetY');

        $this->layout->update(['config_json' => $config]);
    }

    // ── paredes ───────────────────────────────────────────────────────────────

    /**
     * Retorna a parede recém-criada (formato posicional, igual
     * $paredesJson em render()) pro Alpine inserir direto no array
     * `paredes` que ele mesmo mantém -- ver comentário em
     * layout-editor.blade.php sobre por que a lista de paredes não
     * depende mais do morph do Livewire pra se atualizar.
     *
     * @return array{0:int,1:float,2:float,3:float,4:float}|null
     */
    public function criarParede(float $x1, float $y1, float $x2, float $y2): ?array
    {
        if (abs($x1 - $x2) < 0.01 && abs($y1 - $y2) < 0.01) {
            return null;
        }

        $parede = $this->layout->paredes()->create(compact('x1', 'y1', 'x2', 'y2'));

        return [$parede->id, $parede->x1, $parede->y1, $parede->x2, $parede->y2];
    }

    public function removerParede(int $paredeId): void
    {
        $this->layout->paredes()->where('id', $paredeId)->delete();
    }

    public function limparParedes(): void
    {
        $this->layout->paredes()->delete();
    }

    // ── salas (grupos de célula) ─────────────────────────────────────────────

    /**
     * $celulas chega do JS como uma lista de pares [x, y].
     */
    public function criarGrupo(string $nome, array $celulas): void
    {
        $nome = trim($nome);

        if ($nome === '' || empty($celulas)) {
            return;
        }

        $grupo = $this->layout->grupos()->create(['nome' => mb_substr($nome, 0, 80)]);

        $linhas = [];
        foreach ($celulas as $par) {
            if (! is_array($par) || count($par) !== 2) {
                continue;
            }

            $linhas[] = [
                'grupo_id' => $grupo->id,
                'cel_x' => (int) $par[0],
                'cel_y' => (int) $par[1],
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        if ($linhas !== []) {
            MesaLayoutGrupoCelula::insert($linhas);
        }
    }

    public function excluirGrupo(int $grupoId): void
    {
        MesaLayoutGrupo::where('mesa_layout_id', $this->layout->id)->where('id', $grupoId)->delete();
    }

    public function render()
    {
        $paredesJson = $this->layout->paredes->map(fn ($p) => [$p->id, $p->x1, $p->y1, $p->x2, $p->y2])->values()->all();
        $grupos = $this->layout->grupos()->withCount('celulas')->orderBy('nome')->get();

        return view('livewire.mestre.layout-editor', [
            'paredesJson' => $paredesJson,
            'grupos' => $grupos,
        ]);
    }
}
