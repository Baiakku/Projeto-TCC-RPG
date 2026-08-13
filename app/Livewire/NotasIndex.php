<?php

namespace App\Livewire;

use App\Models\Aventura;
use App\Models\Campanha;
use App\Models\Ficha;
use App\Models\ModuloConteudo;
use App\Models\Nota;
use App\Models\Sessao;
use App\Models\Sistema;
use Illuminate\Support\Facades\Auth;
use League\CommonMark\CommonMarkConverter;
use Livewire\Component;

class NotasIndex extends Component
{
    // Qual perfil esta tela representa (mestre|jogador|criador|pessoal) --
    // define o contexto padrão das notas mostradas e das novas notas criadas.
    // Passado pela tag: <livewire:notas-index contexto-pagina="jogador" />
    public string $contextoPagina = 'mestre';

    public string $busca = '';
    public ?string $filtro = null;
    public ?string $tipoFiltro = null;
    public bool $todosPerfis = false;

    public ?int $notaSelecionadaId = null;
    public bool $modoVisualizacao = false;

    public string $titulo = '';
    public string $conteudo = '';
    public string $visibilidade = Nota::VISIBILIDADE_PRIVADA;
    public ?int $campanhaId = null;
    public string $contexto = Nota::CONTEXTO_MESTRE;
    public string $tipo = 'geral';

    public ?string $entidadeTipo = null;
    public ?int $entidadeId = null;

    public ?int $confirmandoExclusaoId = null;
    public string $confirmandoExclusaoTitulo = '';

    public function mount(string $contextoPagina = 'mestre'): void
    {
        $this->contextoPagina = $contextoPagina;
        $this->contexto = $contextoPagina;

        $primeira = $this->notasQuery()->first();

        if ($primeira) {
            $this->selecionar($primeira->id);
        }
    }

    protected function notasQuery()
    {
        $query = Nota::query()
            ->where('autor_id', Auth::id())
            ->ativas()
            ->orderByDesc('fixada')
            ->latest('updated_at');

        if (! $this->todosPerfis) {
            $query->where('contexto', $this->contextoPagina);
        }

        if ($this->filtro === 'favoritas') {
            $query->favoritas();
        } elseif ($this->filtro === 'fixadas') {
            $query->fixadas();
        }

        if ($this->tipoFiltro) {
            $query->where('tipo', $this->tipoFiltro);
        }

        if ($this->busca !== '') {
            $termo = $this->busca;
            $query->where(function ($q) use ($termo) {
                $q->where('titulo', 'like', "%{$termo}%")
                  ->orWhere('conteudo', 'like', "%{$termo}%");
            });
        }

        return $query;
    }

    public function filtrar(?string $filtro): void
    {
        $this->filtro = $filtro;
    }

    public function selecionar(int $id): void
    {
        $nota = Nota::where('autor_id', Auth::id())->findOrFail($id);

        $this->notaSelecionadaId = $nota->id;
        $this->titulo = $nota->titulo;
        $this->conteudo = $nota->conteudo ?? '';
        $this->visibilidade = $nota->visibilidade;
        $this->campanhaId = $nota->campanha_id;
        $this->contexto = $nota->contexto;
        $this->tipo = $nota->tipo ?? 'geral';
        $this->entidadeTipo = $nota->entidade_type;
        $this->entidadeId = $nota->entidade_id;
        $this->modoVisualizacao = false;
    }

    public function nova(): void
    {
        $nota = Nota::create([
            'autor_id'     => Auth::id(),
            'titulo'       => 'Nota sem título',
            'conteudo'     => '',
            'contexto'     => $this->contextoPagina,
            'visibilidade' => Nota::VISIBILIDADE_PRIVADA,
            'tipo'         => 'geral',
        ]);

        $this->busca = '';
        $this->selecionar($nota->id);
    }

    public function updatedTitulo(): void { $this->salvar(); }
    public function updatedConteudo(): void { $this->salvar(); }
    public function updatedVisibilidade(): void { $this->salvar(); }
    public function updatedCampanhaId(): void { $this->salvar(); }
    public function updatedContexto(): void { $this->salvar(); }
    public function updatedTipo(): void { $this->salvar(); }

    public function updatedEntidadeTipo(): void
    {
        $this->entidadeId = null;
        $this->salvar();
    }

    public function updatedEntidadeId(): void
    {
        $this->salvar();
    }

    public function removerReferencia(): void
    {
        $this->entidadeTipo = null;
        $this->entidadeId = null;
        $this->salvar();
    }

    protected function salvar(): void
    {
        if (! $this->notaSelecionadaId) {
            return;
        }

        $nota = Nota::where('autor_id', Auth::id())->findOrFail($this->notaSelecionadaId);

        $nota->update([
            'titulo'        => trim($this->titulo) !== '' ? $this->titulo : 'Nota sem título',
            'conteudo'      => $this->conteudo,
            'visibilidade'  => $this->visibilidade,
            'campanha_id'   => $this->campanhaId,
            'contexto'      => $this->contexto,
            'tipo'          => trim($this->tipo) !== '' ? $this->tipo : 'geral',
            'entidade_type' => $this->entidadeTipo,
            'entidade_id'   => $this->entidadeTipo ? $this->entidadeId : null,
        ]);
    }

    public function alternarFavorita(int $id): void
    {
        $nota = Nota::where('autor_id', Auth::id())->findOrFail($id);
        $nota->update(['favorita' => ! $nota->favorita]);
    }

    public function alternarFixada(int $id): void
    {
        $nota = Nota::where('autor_id', Auth::id())->findOrFail($id);
        $nota->update(['fixada' => ! $nota->fixada]);
    }

    public function confirmarExclusao(int $id, string $titulo): void
    {
        $this->confirmandoExclusaoId = $id;
        $this->confirmandoExclusaoTitulo = $titulo;
    }

    public function cancelarExclusao(): void
    {
        $this->confirmandoExclusaoId = null;
    }

    public function excluir(): void
    {
        $nota = Nota::where('autor_id', Auth::id())->findOrFail($this->confirmandoExclusaoId);
        $eraSelecionada = $nota->id === $this->notaSelecionadaId;
        $nota->delete();

        $this->confirmandoExclusaoId = null;

        if ($eraSelecionada) {
            $this->notaSelecionadaId = null;
            $proxima = $this->notasQuery()->first();

            if ($proxima) {
                $this->selecionar($proxima->id);
            }
        }
    }

    /**
     * Lista curada do que dá pra referenciar, adaptada conforme o perfil da
     * tela: Mestre vê seus próprios recursos de mestria; Jogador vê suas
     * campanhas e fichas. Evita mostrar opções que não fazem sentido pro
     * perfil (ex: Jogador não gerencia Sistemas/Módulos).
     */
    protected function tiposReferenciaveis(): array
    {
        $user = Auth::user();

        if ($this->contextoPagina === 'jogador' && $user->jogador) {
            $jogador = $user->jogador;

            return [
                Campanha::class => [
                    'label'      => 'Campanha',
                    'campoLabel' => 'nome',
                    'registros'  => fn () => $jogador->campanhas()->orderBy('campanhas.nome')->get(['campanhas.id', 'campanhas.nome']),
                ],
                Ficha::class => [
                    'label'      => 'Meu Personagem',
                    'campoLabel' => 'nome',
                    'registros'  => fn () => $jogador->fichas()->orderBy('nome')->get(['id', 'nome']),
                ],
            ];
        }

        $mestre = $user->mestre;
        $campanhaIds = $mestre ? $mestre->campanhas()->pluck('id') : collect();

        return [
            Campanha::class => [
                'label'      => 'Campanha',
                'campoLabel' => 'nome',
                'registros'  => fn () => $mestre ? $mestre->campanhas()->orderBy('nome')->get(['id', 'nome']) : collect(),
            ],
            Ficha::class => [
                'label'      => 'Ficha de Personagem',
                'campoLabel' => 'nome',
                'registros'  => fn () => Ficha::whereHas('campanhas', fn ($q) => $q->whereIn('campanha_id', $campanhaIds))
                    ->orderBy('nome')->get(['id', 'nome']),
            ],
            Sistema::class => [
                'label'      => 'Sistema de RPG',
                'campoLabel' => 'nome',
                'registros'  => fn () => Sistema::where('publico', true)
                    ->orWhereHas('criador', fn ($q) => $q->where('user_id', Auth::id()))
                    ->orderBy('nome')->get(['id', 'nome']),
            ],
            ModuloConteudo::class => [
                'label'      => 'Conteúdo (item, NPC, magia...)',
                'campoLabel' => 'nome',
                'registros'  => fn () => ModuloConteudo::where('visibilidade', 'publico')
                    ->orWhereHas('criador', fn ($q) => $q->where('user_id', Auth::id()))
                    ->orderBy('nome')->limit(200)->get(['id', 'nome']),
            ],
            Aventura::class => [
                'label'      => 'Aventura',
                'campoLabel' => 'titulo',
                'registros'  => fn () => Aventura::where('autor_id', Auth::id())
                    ->orderBy('titulo')->get(['id', 'titulo']),
            ],
            Sessao::class => [
                'label'      => 'Sessão',
                'campoLabel' => 'nome',
                'registros'  => fn () => Sessao::whereIn('campanha_id', $campanhaIds)
                    ->latest()->limit(100)->get(['id', 'nome']),
            ],
        ];
    }

    protected function tiposExistentes()
    {
        return Nota::where('autor_id', Auth::id())
            ->whereNotNull('tipo')
            ->distinct()
            ->orderBy('tipo')
            ->pluck('tipo');
    }

    public function render()
    {
        $user = Auth::user();
        $campanhas = $this->contextoPagina === 'jogador' && $user->jogador
            ? $user->jogador->campanhas()->orderBy('campanhas.nome')->get(['campanhas.id', 'campanhas.nome'])
            : ($user->mestre ? $user->mestre->campanhas()->orderBy('nome')->get(['id', 'nome']) : collect());

        $tiposReferenciaveis = $this->tiposReferenciaveis();

        $registrosDisponiveis = ($this->entidadeTipo && isset($tiposReferenciaveis[$this->entidadeTipo]))
            ? ($tiposReferenciaveis[$this->entidadeTipo]['registros'])()
            : collect();

        $campoLabelRegistro = ($this->entidadeTipo && isset($tiposReferenciaveis[$this->entidadeTipo]))
            ? $tiposReferenciaveis[$this->entidadeTipo]['campoLabel']
            : 'nome';

        return view('livewire.notas-index', [
            'notas' => $this->notasQuery()->get(),
            'notaSelecionada' => $this->notaSelecionadaId
                ? Nota::where('autor_id', Auth::id())->find($this->notaSelecionadaId)
                : null,
            'campanhas'            => $campanhas,
            'previewHtml'          => $this->renderizarMarkdown($this->conteudo),
            'tiposReferenciaveis'  => $tiposReferenciaveis,
            'registrosDisponiveis' => $registrosDisponiveis,
            'campoLabelRegistro'   => $campoLabelRegistro,
            'tiposExistentes'      => $this->tiposExistentes(),
        ]);
    }

    protected function renderizarMarkdown(string $texto): string
    {
        static $converter;
        $converter ??= new CommonMarkConverter();

        return (string) $converter->convert($texto !== '' ? $texto : '*(nota vazia)*');
    }
}
