<?php

namespace App\Livewire;

use App\Events\SessaoStatusAtualizado;
use App\Livewire\Concerns\GerenciaChatERolagens;
use App\Livewire\Concerns\GerenciaCombate;
use App\Livewire\Concerns\GerenciaDesenhos;
use App\Livewire\Concerns\GerenciaLayoutDaMesa;
use App\Livewire\Concerns\GerenciaMapasEEstruturas;
use App\Livewire\Concerns\GerenciaNevoaDeGuerra;
use App\Livewire\Concerns\GerenciaParedes;
use App\Livewire\Concerns\GerenciaTokens;
use App\Models\Campo;
use App\Models\CampanhaJogador;
use App\Models\ChatMensagem;
use App\Models\Estrutura;
use App\Models\MesaDesenho;
use App\Models\MesaFogCelula;
use App\Models\MesaLayout;
use App\Models\MesaParede;
use App\Models\MesaToken;
use App\Models\MesaVirtual;
use App\Models\Modulo;
use App\Models\ModuloConteudo;
use App\Models\Sessao;
use App\Models\SessaoJogador;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Componente da Mesa Virtual -- uma sessão de jogo em tempo real
 * (Reverb + Echo, ver `use App\Events\...` dentro de cada trait abaixo).
 * Dividido em traits por assunto (ver docs/decisoes-estruturais.md,
 * 2026-10-09): cada uma mora num arquivo próprio em
 * App\Livewire\Concerns, mas continuam fazendo parte da MESMA
 * classe/instância -- uma trait não é um objeto à parte, é só
 * organização de código (`$this` dentro de qualquer trait é este mesmo
 * MesaVirtualBoard). Essa escolha, em vez de separar em componentes
 * Livewire distintos, preserva 100% do comportamento (reatividade de
 * propriedade, descoberta de `#[On(...)]`, o estado grande do Alpine
 * compartilhado) sem precisar reconectar nada entre as partes.
 *
 * O que fica aqui na classe principal: autorização/ciclo de vida da
 * sessão (não é assunto de nenhuma trait específica) e `render()`
 * (precisa montar dados de TODOS os assuntos de uma vez só).
 */
class MesaVirtualBoard extends Component
{
    use WithFileUploads;
    use GerenciaLayoutDaMesa;
    use GerenciaNevoaDeGuerra;
    use GerenciaParedes;
    use GerenciaTokens;
    use GerenciaDesenhos;
    use GerenciaCombate;
    use GerenciaChatERolagens;
    use GerenciaMapasEEstruturas;

    // raio de visão automática (unidades de mundo == células) revelado
    // quando um jogador move o próprio token -- ver
    // GerenciaTokens::revelarVisaoDoToken().
    protected const RAIO_VISAO_JOGADOR = 8.0;

    // distância máxima (unidades de mundo) pro jogador abrir/fechar uma
    // porta -- cobre adjacência reta e diagonal num grid quadrado
    // (diagonal = sqrt(2)≈1.414) e célula vizinha num hexagonal. Mestre
    // não tem esse limite, ver GerenciaParedes::alternarPorta().
    protected const ALCANCE_PORTA_JOGADOR = 1.5;

    public Sessao $sessao;
    public string $papel; // 'mestre' | 'jogador'

    public function mount(Sessao $sessao, string $papel): void
    {
        $this->autorizar($sessao, $papel);

        $this->sessao = $sessao;
        $this->papel = $papel;

        $mesaAtual = $this->mesa();
        $this->layoutTipo = $mesaAtual->grid_tipo;
        $this->layoutLargura = $mesaAtual->largura;
        $this->layoutAltura = $mesaAtual->altura;

        if ($papel === 'jogador') {
            $this->confirmarPresenca();
        }
    }

    /**
     * Busca a mesa da sessão direto do banco (nunca confia numa relação
     * carregada em mount() e guardada entre requisições -- entre uma ação
     * Livewire e outra é sempre uma requisição HTTP nova, então é mais
     * seguro reconsultar do que assumir que o estado ficou do jeito que foi
     * deixado). Cria a mesa se ainda não existir (firstOrCreate evita duas
     * abas abrindo a sessão ao mesmo tempo criarem duas mesas -- olhe a
     * constraint unique em mesas_virtuais.sessao_id).
     */
    protected function mesa(): MesaVirtual
    {
        return MesaVirtual::firstOrCreate(
            ['sessao_id' => $this->sessao->id],
            ['nome' => $this->sessao->nome, 'grid_tipo' => MesaVirtual::GRID_QUADRADO]
        );
    }

    protected function autorizar(Sessao $sessao, string $papel): void
    {
        $user = Auth::user();

        if ($papel === 'mestre') {
            abort_if($sessao->campanha->mestre_id !== $user->mestre?->id, 403);

            return;
        }

        abort_unless(
            $user->jogador && $user->jogador->campanhas()->where('campanhas.id', $sessao->campanha_id)->exists(),
            403
        );

        // preparando é o modo privado do mestre -- jogador nem deve saber que existe.
        abort_if($sessao->estaPreparando(), 404);
    }

    protected function confirmarPresenca(): void
    {
        $jogador = Auth::user()->jogador;

        $vinculo = CampanhaJogador::where('campanha_id', $this->sessao->campanha_id)
            ->where('jogador_id', $jogador->id)
            ->first();

        SessaoJogador::firstOrCreate(
            ['sessao_id' => $this->sessao->id, 'jogador_id' => $jogador->id],
            ['ficha_id' => $vinculo?->ficha_id, 'presente' => true]
        );
    }

    // ── controle de status (só mestre) ──────────────────────────────────────

    public function abrirParaJogadores(): void
    {
        $this->autorizarMestre();

        if ($this->sessao->status !== Sessao::STATUS_PREPARANDO) {
            return;
        }

        $this->sessao->update(['status' => Sessao::STATUS_AGUARDANDO]);
        $this->avisarSessaoStatusAtualizado();
    }

    public function iniciarSessao(): void
    {
        $this->autorizarMestre();

        if ($this->sessao->status !== Sessao::STATUS_AGUARDANDO) {
            return;
        }

        $this->sessao->update([
            'status'     => Sessao::STATUS_EM_ANDAMENTO,
            'comecou_em' => now(),
        ]);
        $this->avisarSessaoStatusAtualizado();
    }

    public function encerrarSessao(): void
    {
        $this->autorizarMestre();

        $this->sessao->update(['status' => Sessao::STATUS_ENCERRADO]);
        $this->avisarSessaoStatusAtualizado();
    }

    protected function autorizarMestre(): void
    {
        abort_if($this->papel !== 'mestre', 403);
    }

    /**
     * Avisa quem está esperando (painel "Minha Campanha" do jogador, ou já
     * na própria mesa virtual) que o status da sessão mudou -- ver
     * App\Events\SessaoStatusAtualizado. Mesmo cuidado de resiliência de
     * avisarNovaMensagem()/avisarCombateAtualizado(): o broadcast nunca pode
     * derrubar a troca de status que JÁ foi salva no banco se o Reverb
     * estiver fora do ar por qualquer motivo.
     */
    protected function avisarSessaoStatusAtualizado(): void
    {
        try {
            SessaoStatusAtualizado::dispatch($this->sessao->campanha_id, $this->sessao->id);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Mesmo raciocínio de onTokenMovido() (GerenciaTokens) -- vazio de
     * propósito. $this->sessao é uma prop tipada (model binding do
     * Livewire), refeita do banco a cada request; só precisamos FORÇAR um
     * novo request/render pra quem está esperando (jogador vendo
     * "aguardando o mestre iniciar") pegar o status novo sem recarregar a
     * página.
     */
    #[On('echo-private:mesa.{sessao.id},SessaoStatusAtualizado')]
    public function onSessaoStatusAtualizado(): void
    {
        //
    }

    /**
     * Fecha todos os painéis de ferramenta do mestre (Layout, Token,
     * Iniciativa, Névoa, Paredes, Carregar Mapa). Chamado no início de cada
     * iniciarXxx() antes de abrir o painel pedido, pra manter só um aberto
     * por vez -- necessário desde que esses painéis moraram pra barra
     * lateral esquerda (antes, cada um empilhava embaixo do anterior no
     * topo da tela, então dava pra ter mais de um aberto sem problema
     * visual; numa coluna estreita, dois painéis abertos ao mesmo tempo
     * ficam confusos).
     */
    protected function fecharPaineisLaterais(): void
    {
        $this->editandoLayout = false;
        $this->tokensForaDoLimiteIds = [];
        $this->criandoToken = false;
        $this->editandoIniciativa = false;
        $this->editandoFog = false;
        $this->editandoParedes = false;
        $this->carregandoLayoutSalvo = false;
        $this->posicionandoEstruturas = false;
        $this->verHistoricoRolagens = false;
    }

    public function render()
    {
        $mesa = $this->mesa();
        $tokens = $mesa->tokens()->with(['controladoPor.user:id,name', 'moduloConteudo.modulo.campos', 'ficha.jogador.user:id,name', 'condicoes'])->get();

        // módulo "condições" do sistema desta campanha (Modulo::ehCondicao()),
        // se existir -- usado pra montar o checklist de condições no painel
        // do token (qualquer tipo: livre, criatura ou personagem, ver
        // docs/decisoes-estruturais.md). Não é exclusivo de mestre: o
        // jogador também pode ligar/desligar condição no PRÓPRIO token
        // (ver alternarCondicaoToken(), mesma régua de podeSerMovidoPor()).
        $condicoesDisponiveis = $this->sessao->campanha->sistema->conteudos()
            ->whereHas('modulo', fn ($q) => $q->where('papel', Modulo::PAPEL_CATALOGO))
            ->with('modulo')
            ->get()
            ->filter(fn (ModuloConteudo $c) => $c->modulo->ehCondicao())
            ->sortBy('nome')
            ->values();

        // rolagens ocultas (ver rolarDados()) só aparecem pra quem está
        // logado como mestre nessa sessão -- jogador nunca recebe a linha,
        // nem via este SELECT nem pelo broadcast (que só avisa "recarregue",
        // quem decide o que volta é esse filtro, por instância de componente).
        $mensagens = ChatMensagem::where('sessao_id', $this->sessao->id)
            ->when($this->papel !== 'mestre', fn ($q) => $q->where('oculta', false))
            ->orderBy('created_at')
            ->orderBy('id')
            ->limit(200)
            ->get();

        // histórico de rolagens -- query própria (não reaproveita
        // $mensagens acima, que é só as 200 mais recentes de TUDO, texto
        // misturado com rolagem) só calculada quando o painel está
        // aberto, mesmo cuidado de custo de query que $fogGrupos/
        // $minhasEstruturas já tomam. Ordem DESC (mais recente primeiro) --
        // oposto do chat, que é cronológico pra leitura corrida; histórico
        // é consulta, faz mais sentido o resultado mais novo aparecer no
        // topo. Limite de 500 (não paginação de verdade): suficiente pra
        // revisar uma sessão inteira sem precisar de mais complexidade.
        $historicoRolagens = collect();
        $autoresHistorico = collect();
        if ($this->verHistoricoRolagens) {
            $baseHistorico = ChatMensagem::where('sessao_id', $this->sessao->id)
                ->where('tipo', ChatMensagem::TIPO_ROLAGEM)
                ->when($this->papel !== 'mestre', fn ($q) => $q->where('oculta', false));

            $autoresHistorico = (clone $baseHistorico)->distinct()->orderBy('autor_nome')->pluck('autor_nome');

            $historicoRolagens = $baseHistorico
                ->when($this->filtroAutorHistorico !== '', fn ($q) => $q->where('autor_nome', $this->filtroAutorHistorico))
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit(500)
                ->get();
        }

        // só busca as células reveladas se a névoa estiver ligada -- sem
        // isso ativo não tem por que gastar uma query à toa.
        $fogRevelado = $mesa->fog_ativo
            ? $mesa->fogCelulas()->get(['cel_x', 'cel_y'])->map(fn (MesaFogCelula $c) => "{$c->cel_x}_{$c->cel_y}")->all()
            : [];

        // lista de grupos só interessa pro mestre gerenciar -- jogador nem
        // vê esse painel.
        $fogGrupos = $this->papel === 'mestre'
            ? $mesa->fogGrupos()->withCount('celulas')->orderBy('nome')->get()
            : collect();

        // paredes sempre trafegam pros dois papéis -- quem esconde uma
        // parede de jogador da célula ainda não revelada é a ordem das
        // camadas no blade (parede fica debaixo da névoa), não um filtro
        // aqui; ver App\Models\MesaParede. Array associativo (não mais
        // posicional) desde que ganhou eh_porta/aberta -- mais claro com
        // mais campos.
        $paredesJson = $mesa->paredes->map(fn (MesaParede $p) => [
            'id' => $p->id,
            'x1' => $p->x1, 'y1' => $p->y1, 'x2' => $p->x2, 'y2' => $p->y2,
            'ehPorta' => $p->eh_porta,
            'aberta' => $p->aberta,
            'ehJanela' => $p->eh_janela,
        ])->values()->all();

        // réguas/desenhos livres também trafegam pros dois papéis -- cada
        // um só decide se apaga o PRÓPRIO ou (se for mestre) qualquer um,
        // ver removerDesenho()/limparTodosDesenhos().
        $desenhosJson = $mesa->desenhos->map(fn (MesaDesenho $d) => [
            'id' => $d->id,
            'tipo' => $d->tipo,
            'dados' => $d->dados,
            'autorUserId' => $d->autor_user_id,
            'autorNome' => $d->autor_nome,
            'persistente' => $d->persistente,
        ])->values()->all();

        // snapshot leve de posição dos tokens -- só pro Alpine calcular
        // "quantos tokens estão dentro da régua" JÁ durante o arraste, sem
        // esperar round-trip nenhum (ver iniciarDesenhoForma() no blade).
        // Reaproveita $tokens já carregado acima, sem query nova -- MAS
        // filtra pela MESMA regra de visibilidade que a div de cada token
        // usa no blade (visivel + névoa): sem isso, o nome/posição de um
        // token escondido vazaria pro jogador direto no HTML/JS da página,
        // mesmo com a div dele corretamente escondida (bug real, achado
        // pelos testes de névoa desta sessão).
        $meuJogadorId = $this->papel !== 'mestre' ? Auth::user()->jogador?->id : null;
        $tokensPosJson = $tokens->filter(function (MesaToken $t) use ($mesa, $fogRevelado, $meuJogadorId) {
            if (! $t->visivel && $this->papel !== 'mestre') {
                return false;
            }

            if ($mesa->fog_ativo && $this->papel !== 'mestre') {
                $celulaFog = ((int) floor($t->pos_x)).'_'.((int) floor($t->pos_y));

                if (! in_array($celulaFog, $fogRevelado, true) && $t->controlado_por_jogador_id !== $meuJogadorId) {
                    return false;
                }
            }

            return true;
        })->map(fn (MesaToken $t) => [
            'id' => $t->id,
            'x' => (float) $t->pos_x,
            'y' => (float) $t->pos_y,
            'nome' => $t->nome,
            'tamanho' => $t->tamanho,
        ])->values()->all();

        // só busca layouts salvos enquanto o painel "Carregar Mapa" está
        // aberto -- não faz sentido gastar query nenhuma a cada render se o
        // mestre nem abriu esse painel.
        $meusLayouts = collect();
        $layoutsComunidade = collect();

        if ($this->papel === 'mestre' && $this->carregandoLayoutSalvo) {
            $mestreId = Auth::user()->mestre->id;

            $meusLayouts = MesaLayout::where('mestre_id', $mestreId)
                ->withCount(['paredes', 'grupos'])
                ->orderByDesc('updated_at')
                ->get();

            $layoutsComunidade = MesaLayout::publicos()
                ->where('mestre_id', '!=', $mestreId)
                ->with('mestre.user:id,name')
                ->withCount(['paredes', 'grupos'])
                ->orderByDesc('created_at')
                ->get();
        }

        // mesma ideia, só que pro painel "Estruturas" -- eager-load da
        // relação paredes() INTEIRA (não só a contagem): o blade injeta a
        // lista completa de segmentos no botão "Selecionar" de cada uma,
        // pra já ter tudo em mãos no cliente (Alpine) na hora de desenhar
        // a prévia e de carimbar, sem precisar de round-trip nenhum antes
        // do clique final na mesa.
        $minhasEstruturas = collect();
        $estruturasComunidade = collect();

        if ($this->papel === 'mestre' && $this->posicionandoEstruturas) {
            $mestreId = Auth::user()->mestre->id;

            $minhasEstruturas = Estrutura::where('mestre_id', $mestreId)
                ->with('paredes')
                ->withCount('paredes')
                ->orderByDesc('updated_at')
                ->get();

            $estruturasComunidade = Estrutura::publicos()
                ->where('mestre_id', '!=', $mestreId)
                ->with(['mestre.user:id,name', 'paredes'])
                ->withCount('paredes')
                ->orderByDesc('created_at')
                ->get();
        }

        // Só interessa pro jogador decidir se mostra o botão "Adicionar meu
        // token" (ver adicionarMeuToken()) -- calculado em cima de $tokens
        // já carregado acima (sem query nova) + 1 query barata pra saber se
        // ele tem ficha vinculada nesta campanha.
        $jogadorAtual = $this->papel !== 'mestre' ? Auth::user()->jogador : null;
        $meuTokenExiste = $jogadorAtual && $tokens->contains(fn (MesaToken $t) => $t->controlado_por_jogador_id === $jogadorAtual->id);
        $minhaFichaVinculada = $jogadorAtual && CampanhaJogador::where('campanha_id', $this->sessao->campanha_id)
            ->where('jogador_id', $jogadorAtual->id)
            ->whereNotNull('ficha_id')
            ->exists();

        $tokenSelecionado = $this->tokenSelecionadoId ? $tokens->firstWhere('id', $this->tokenSelecionadoId) : null;

        // dados calculados da ficha (fórmula + atual/máximo de cada campo
        // rastreia_atual) só quando o token aberto é "personagem" -- não
        // faz sentido gastar essa query em toda mesa renderizada.
        $dadosFichaToken = null;
        if ($tokenSelecionado?->ehPersonagem()) {
            $ficha = $tokenSelecionado->ficha;
            $modulosFicha = $ficha->modulosFicha();
            $formula = $ficha->valoresFormula();
            $porCampoId = $ficha->campos->keyBy('campo_id');

            $valoresPorCampo = [];
            foreach ($modulosFicha->flatMap(fn ($m) => $m->campos) as $campo) {
                if (! in_array($campo->tipo, [Campo::TIPO_NUMERO, Campo::TIPO_DADO], true)) {
                    continue;
                }

                // tipo=dado (ex: "1d8+3") não é numérico -- mostra o valor
                // bruto direto, sem passar por maximoEfetivo() (que faria
                // is_numeric()+float e devolveria null pra qualquer notação).
                $valoresPorCampo[$campo->id] = [
                    'maximo' => $campo->tipo === Campo::TIPO_DADO ? $ficha->valorBrutoCampo($campo) : $ficha->maximoEfetivo($campo, $formula),
                    'atual' => $porCampoId[$campo->id]->valor_atual ?? null,
                ];
            }

            // módulos papel=catalogo (habilidades, itens, magias, classes,
            // antecedentes...) com os itens que o PERSONAGEM já escolheu --
            // pedido do usuário ("fazer aparecer os outros módulos também")
            // depois de ver que o painel só mostrava Atributos. Só leitura
            // aqui (sem Selecione.../Adicionar) -- escolher/remover item
            // continua sendo coisa da ficha de verdade, este painel é
            // referência rápida durante a sessão. Mesmas 2 regras de
            // visibilidade que FichaEditor::modulosCatalogo() já usa.
            $modulosCatalogo = $ficha->sistema->modulos()
                ->where('papel', Modulo::PAPEL_CATALOGO)
                ->where('ativo', true)
                ->where('visivel_para_jogador', true)
                ->orderBy('ordem')
                ->get();

            $conteudosEscolhidosPorModulo = $ficha->conteudos()
                ->with(['modulo.campos', 'modulo.ordenarConteudoPorCampo'])
                ->get()
                ->groupBy('modulo_id')
                ->map(fn ($grupo) => $grupo->first()->modulo->ordenarConteudos($grupo));

            $dadosFichaToken = [
                'modulosFicha' => $modulosFicha,
                'valores' => $valoresPorCampo,
                'modulosCatalogo' => $modulosCatalogo,
                'conteudosEscolhidosPorModulo' => $conteudosEscolhidosPorModulo,
            ];
        }

        return view('livewire.mesa-virtual-board', [
            'tokens' => $tokens,
            'mesa'   => $mesa,
            'conteudosDisponiveis' => $this->papel === 'mestre' ? $this->conteudosDisponiveis() : collect(),
            'fichasDisponiveis' => $this->papel === 'mestre' ? $this->fichasDisponiveis() : collect(),
            'tokenSelecionado' => $tokenSelecionado,
            'dadosFichaToken' => $dadosFichaToken,
            'condicoesDisponiveis' => $condicoesDisponiveis,
            'mensagens' => $mensagens,
            'historicoRolagens' => $historicoRolagens,
            'autoresHistorico' => $autoresHistorico,
            'ordemIniciativa' => $mesa->ordemIniciativa(),
            'fogRevelado' => $fogRevelado,
            'fogGrupos' => $fogGrupos,
            'paredesJson' => $paredesJson,
            'desenhosJson' => $desenhosJson,
            'tokensPosJson' => $tokensPosJson,
            'meusLayouts' => $meusLayouts,
            'layoutsComunidade' => $layoutsComunidade,
            'minhasEstruturas' => $minhasEstruturas,
            'estruturasComunidade' => $estruturasComunidade,
            'meuTokenExiste' => $meuTokenExiste,
            'minhaFichaVinculada' => $minhaFichaVinculada,
        ]);
    }
}
