<?php

namespace App\Livewire;

use App\Models\Aventura;
use App\Models\Campanha;
use App\Models\Ficha;
use App\Models\ModuloConteudo;
use App\Models\Nota;
use App\Models\NotaPasta;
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
    public ?int $pastaId = null;

    // Filtro de pasta na listagem: null = todas, 'sem_pasta' = só as sem pasta,
    // ou o id da pasta (como string, por vir de wire:click) para filtrar por ela
    // -- nesse caso inclui também as notas das subpastas dela.
    public ?string $pastaFiltro = null;
    public bool $criandoPasta = false;
    public ?int $criandoPastaEmId = null; // null = pasta de topo; id = subpasta dessa pasta
    public string $novaPastaNome = '';

    // ids das pastas com a árvore expandida (id => true), pra manter aberto
    // entre uma interação e outra.
    public array $pastasExpandidas = [];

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
            ->with('pasta')
            ->ativas()
            ->orderByDesc('fixada')
            ->latest('updated_at');

        if (! $this->todosPerfis) {
            $query->where('contexto', $this->contextoPagina);
        }

        if ($this->pastaFiltro === 'sem_pasta') {
            $query->whereNull('pasta_id');
        } elseif ($this->pastaFiltro !== null) {
            $query->whereIn('pasta_id', $this->pastaComDescendentes((int) $this->pastaFiltro));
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

    public function filtrarPorPasta(?string $pastaFiltro): void
    {
        $this->pastaFiltro = $pastaFiltro;
    }

    public function alternarExpandirPasta(int $id): void
    {
        $this->pastasExpandidas[$id] = ! ($this->pastasExpandidas[$id] ?? false);
    }

    protected function pastasQuery()
    {
        return NotaPasta::where('autor_id', Auth::id())->orderBy('nome');
    }

    /**
     * Ids da pasta informada + todos os descendentes dela (subpastas, netas
     * etc), usado pro filtro da listagem também trazer o que está dentro das
     * subpastas -- igual a abrir uma pasta no Obsidian.
     */
    protected function pastaComDescendentes(int $pastaId): array
    {
        $ids = [$pastaId];

        $filhas = NotaPasta::where('autor_id', Auth::id())->where('parent_id', $pastaId)->pluck('id');

        foreach ($filhas as $filhaId) {
            array_push($ids, ...$this->pastaComDescendentes($filhaId));
        }

        return $ids;
    }

    /**
     * Inicia a criação de uma pasta -- de topo (sem argumento) ou subpasta
     * (informando o id da pasta-mãe).
     */
    public function iniciarCriacaoPasta(?int $paiId = null): void
    {
        $this->criandoPasta = true;
        $this->criandoPastaEmId = $paiId;
        $this->novaPastaNome = '';
    }

    public function criarPasta(): void
    {
        $nome = trim($this->novaPastaNome);

        if ($nome === '') {
            return;
        }

        $pasta = NotaPasta::create([
            'autor_id'  => Auth::id(),
            'parent_id' => $this->criandoPastaEmId,
            'nome'      => $nome,
        ]);

        if ($pasta->parent_id) {
            $this->pastasExpandidas[$pasta->parent_id] = true;
        }

        $this->novaPastaNome = '';
        $this->criandoPasta = false;
        $this->criandoPastaEmId = null;
        $this->pastaFiltro = (string) $pasta->id;
    }

    public function excluirPasta(int $id): void
    {
        $pasta = NotaPasta::where('autor_id', Auth::id())->findOrFail($id);
        $pasta->delete();

        // As notas dentro da pasta não são apagadas -- o nullOnDelete da FK
        // já deixa elas sem pasta (pasta_id = null) automaticamente. Da mesma
        // forma, subpastas dela viram pastas de topo em vez de sumirem junto.
        if ($this->pastaFiltro === (string) $id) {
            $this->pastaFiltro = null;
        }

        if ($this->pastaId === $id) {
            $this->pastaId = null;
        }
    }

    /**
     * Move a nota arrastada (drag and drop) pra pasta onde foi soltada.
     * $pastaId nulo joga ela pra "sem pasta".
     */
    public function moverNotaParaPasta($notaId, ?int $pastaId): void
    {
        $notaId = (int) $notaId;

        if (! $notaId) {
            return;
        }

        $nota = Nota::where('autor_id', Auth::id())->find($notaId);

        if (! $nota) {
            return;
        }

        if ($pastaId !== null && ! NotaPasta::where('autor_id', Auth::id())->where('id', $pastaId)->exists()) {
            return;
        }

        $nota->update(['pasta_id' => $pastaId]);

        if ($this->notaSelecionadaId === $nota->id) {
            $this->pastaId = $pastaId;
        }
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
        $this->pastaId = $nota->pasta_id;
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
            'pasta_id'     => $this->pastaIdDoFiltroAtual(),
        ]);

        $this->busca = '';
        $this->selecionar($nota->id);
    }

    protected function pastaIdDoFiltroAtual(): ?int
    {
        return ($this->pastaFiltro !== null && $this->pastaFiltro !== 'sem_pasta')
            ? (int) $this->pastaFiltro
            : null;
    }

    public function updatedTitulo(): void { $this->salvar(); }
    public function updatedConteudo(): void { $this->salvar(); }
    public function updatedVisibilidade(): void { $this->salvar(); }
    public function updatedCampanhaId(): void { $this->salvar(); }
    public function updatedContexto(): void { $this->salvar(); }
    public function updatedTipo(): void { $this->salvar(); }
    public function updatedPastaId(): void { $this->salvar(); }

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
            'pasta_id'      => $this->pastaId,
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

        $pastas = $this->pastasQuery()->withCount('notas')->get();

        return view('livewire.notas-index', [
            'notas' => $this->notasQuery()->get(),
            'notaSelecionada' => $this->notaSelecionadaId
                ? Nota::where('autor_id', Auth::id())->find($this->notaSelecionadaId)
                : null,
            'campanhas'            => $campanhas,
            'pastas'               => $pastas,
            'pastasRaiz'           => $pastas->whereNull('parent_id')->sortBy('nome'),
            'pastasParaSelecao'    => $this->pastasParaSelecao($pastas),
            'notasSemPastaCount'   => Nota::where('autor_id', Auth::id())->ativas()->whereNull('pasta_id')->count(),
            'todosTitulos'         => Nota::where('autor_id', Auth::id())->ativas()->orderBy('titulo')->pluck('titulo'),
            'destaqueInicialHtml'  => $this->destacarTextoBruto($this->conteudo),
            'previewHtml'          => $this->renderizarMarkdown($this->conteudo),
            'tiposReferenciaveis'  => $tiposReferenciaveis,
            'registrosDisponiveis' => $registrosDisponiveis,
            'campoLabelRegistro'   => $campoLabelRegistro,
            'tiposExistentes'      => $this->tiposExistentes(),
        ]);
    }

    /**
     * Achata a árvore de pastas numa lista ordenada (pai antes dos filhos),
     * com um rótulo já indentado por nível -- pro <select> de mover a nota,
     * que não tem como mostrar uma árvore de verdade.
     */
    protected function pastasParaSelecao($pastas): array
    {
        // groupBy transforma a chave null em string vazia num array PHP, então
        // usa um marcador em vez de null pra achar o grupo de pastas de topo.
        $porPai = $pastas->groupBy(fn ($p) => $p->parent_id ?? 'raiz');
        $resultado = [];

        $adicionar = function ($paiId, int $nivel) use (&$adicionar, $porPai, &$resultado) {
            foreach ($porPai->get($paiId, collect())->sortBy('nome') as $pasta) {
                $resultado[] = [
                    'id'    => $pasta->id,
                    'label' => str_repeat('— ', $nivel).$pasta->nome,
                ];
                $adicionar($pasta->id, $nivel + 1);
            }
        };

        $adicionar('raiz', 0);

        return $resultado;
    }

    /**
     * Cache (por request -- reseta a cada novo request Livewire, já que só
     * propriedades PUBLIC são hidratadas entre requests) do título já em
     * minúsculo -> existe, pra não bater 1 query por [[link]] encontrado.
     * render() chama renderizarMarkdown() e destacarTextoBruto() sempre
     * juntos (linhas ~467-468), então os 2 compartilham a mesma consulta.
     *
     * @var array<string, bool>|null
     */
    protected ?array $tituloNotaExisteCache = null;

    protected function existeNotaComTitulo(string $titulo): bool
    {
        if ($this->tituloNotaExisteCache === null) {
            $this->tituloNotaExisteCache = Nota::where('autor_id', Auth::id())
                ->pluck('titulo')
                ->mapWithKeys(fn ($t) => [mb_strtolower($t) => true])
                ->all();
        }

        return $this->tituloNotaExisteCache[mb_strtolower($titulo)] ?? false;
    }

    protected function renderizarMarkdown(string $texto): string
    {
        static $converter;
        $converter ??= new CommonMarkConverter([
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
        ]);

        $html = (string) $converter->convert($texto !== '' ? $texto : '*(nota vazia)*');

        return $this->linkarReferenciasEntreNotas($html);
    }

    /**
     * Troca [[Nome da Nota]] por um link clicável (estilo Obsidian). Se já
     * existe uma nota com esse título (do mesmo autor), o link abre ela; caso
     * contrário, aparece "quebrado" e, ao clicar, cria uma nota nova com esse
     * título -- igual ao comportamento do Obsidian pra links não resolvidos.
     */
    protected function linkarReferenciasEntreNotas(string $html, bool $comPointerEventsAuto = false, bool $comColchetes = false): string
    {
        // pointer-events-auto é usado quando esse HTML entra dentro do backdrop
        // do editor, que tem pointer-events-none no container (pra digitar/
        // clicar em texto normal continuar indo pro textarea por baixo) --
        // sem isso, o próprio link ficaria "atravessável" por clique também.
        //
        // comColchetes mantém os "[[" "]]" no texto exibido -- necessário só
        // no backdrop do editor, pra ele continuar tendo exatamente os mesmos
        // caracteres (e por tanto o mesmo comprimento/posições) do textarea
        // real por baixo. No modo de visualização os colchetes somem, porque
        // ali não existe esse alinhamento caractere a caractere pra manter.
        $extra = $comPointerEventsAuto ? ' pointer-events-auto' : '';

        return preg_replace_callback('/\[\[([^\[\]]+)\]\]/', function (array $m) use ($extra, $comColchetes) {
            $titulo = trim($m[1]);

            if ($titulo === '') {
                return $m[0];
            }

            $existe = $this->existeNotaComTitulo($titulo);

            $tituloTexto = e($titulo);
            $tituloArg = e(addslashes($titulo));
            $textoExibido = $comColchetes ? '[['.$tituloTexto.']]' : $tituloTexto;

            $classes = ($existe
                ? 'text-accent underline decoration-accent/40 underline-offset-2 hover:decoration-accent cursor-pointer'
                : 'text-ember/70 underline decoration-dashed decoration-ember/40 underline-offset-2 hover:decoration-ember cursor-pointer').$extra;

            $titleAttr = $existe ? 'Abrir nota' : 'Nota ainda não existe -- clique para criar';

            return '<a href="#" wire:click.prevent="selecionarPorTitulo(\''.$tituloArg.'\')" class="'.$classes.'" title="'.$titleAttr.'">'.$textoExibido.'</a>';
        }, $html);
    }

    /**
     * Mesmo destaque de [[links]] do modo de visualização, mas aplicado no
     * texto puro (ainda não convertido de Markdown) e mantendo os colchetes
     * -- usado como conteúdo inicial do backdrop no modo de edição, pra já
     * aparecer certo assim que a nota carrega/troca, sem depender do JS do
     * navegador rodar primeiro.
     */
    protected function destacarTextoBruto(string $texto): string
    {
        return $this->linkarReferenciasEntreNotas(e($texto), comPointerEventsAuto: true, comColchetes: true);
    }

    /**
     * Abre a nota com esse título (não sensível a maiúsculas/minúsculas); se
     * não existir nenhuma, cria uma nova já com esse título -- comportamento
     * de link "wiki" estilo Obsidian.
     */
    public function selecionarPorTitulo(string $titulo): void
    {
        $titulo = trim($titulo);

        if ($titulo === '') {
            return;
        }

        $nota = Nota::where('autor_id', Auth::id())
            ->whereRaw('LOWER(titulo) = ?', [mb_strtolower($titulo)])
            ->first();

        if (! $nota) {
            $nota = Nota::create([
                'autor_id'     => Auth::id(),
                'titulo'       => $titulo,
                'conteudo'     => '',
                'contexto'     => $this->contextoPagina,
                'visibilidade' => Nota::VISIBILIDADE_PRIVADA,
                'tipo'         => 'geral',
                'pasta_id'     => $this->pastaIdDoFiltroAtual(),
            ]);
        }

        $this->busca = '';
        $this->selecionar($nota->id);
    }
}
