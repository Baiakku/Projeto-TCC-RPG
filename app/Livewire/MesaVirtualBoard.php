<?php

namespace App\Livewire;

use App\Events\CombateAtualizado;
use App\Events\DesenhoAtualizado;
use App\Events\FogAtualizada;
use App\Events\MensagemEnviada;
use App\Events\ParedeAtualizada;
use App\Events\SessaoStatusAtualizado;
use App\Events\TokenMovido;
use App\Models\Campo;
use App\Models\ChatMensagem;
use App\Models\CampanhaJogador;
use App\Models\Estrutura;
use App\Models\Ficha;
use App\Models\MesaDesenho;
use App\Models\MesaFogCelula;
use App\Models\MesaFogGrupo;
use App\Models\MesaFogGrupoCelula;
use App\Models\MesaLayout;
use App\Models\MesaParede;
use App\Models\MesaToken;
use App\Models\MesaVirtual;
use App\Models\Modulo;
use App\Models\ModuloConteudo;
use App\Models\Sessao;
use App\Models\SessaoJogador;
use App\Support\LinhaDeVisao;
use App\Support\RolagemDados;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithFileUploads;

class MesaVirtualBoard extends Component
{
    use WithFileUploads;

    // raio de visão automática (unidades de mundo == células) revelado
    // quando um jogador move o próprio token -- ver revelarVisaoDoToken().
    protected const RAIO_VISAO_JOGADOR = 8.0;

    // distância máxima (unidades de mundo) pro jogador abrir/fechar uma
    // porta -- cobre adjacência reta e diagonal num grid quadrado
    // (diagonal = sqrt(2)≈1.414) e célula vizinha num hexagonal. Mestre
    // não tem esse limite, ver alternarPorta().
    protected const ALCANCE_PORTA_JOGADOR = 1.5;

    public Sessao $sessao;
    public string $papel; // 'mestre' | 'jogador'

    public bool $criandoToken = false;
    public string $novoTokenNome = '';
    public string $novoTokenCor = '#C9A84C';
    public string $novoTokenTipo = 'livre'; // 'livre' | 'criatura' | 'jogador'
    public ?int $novoTokenConteudoId = null;
    public ?int $novoTokenFichaId = null; // só usado quando novoTokenTipo === 'jogador'

    public ?int $tokenSelecionadoId = null;
    public string $tokenEditNome = '';
    public string $tokenEditCor = '#C9A84C';
    public int $tokenEditTamanho = 1;
    public array $tokenEditAtributos = [];
    public $tokenEditImagem = null;

    public bool $editandoLayout = false;
    public string $layoutTipo = MesaVirtual::GRID_SEM_GRID;
    // referência visual opcional de tamanho do mapa (em células) -- null
    // = sem limite (padrão), não trava token nem câmera, ver
    // docs/decisoes-estruturais.md.
    public ?int $layoutLargura = null;
    public ?int $layoutAltura = null;

    public bool $editandoIniciativa = false;

    public bool $editandoFog = false;
    public string $fogPincel = 'revelar'; // 'revelar' | 'ocultar' | 'selecionar'

    public bool $editandoParedes = false;
    // decidem o que o próximo arraste no painel Paredes cria -- parede
    // comum (as duas false, padrão), porta ou janela (ver criarParede()).
    // Mutuamente exclusivas -- a UI (3 botões Parede/Porta/Janela) sempre
    // liga uma e desliga a outra, nunca as duas juntas.
    public bool $desenhandoComoPorta = false;
    public bool $desenhandoComoJanela = false;

    // "Layout" (acima) já significa a config de grid/fundo desta mesa;
    // "layout salvo" é um App\Models\MesaLayout -- um mapa pronto guardado
    // fora de qualquer sessão que pode ser carregado aqui.
    public bool $carregandoLayoutSalvo = false;

    // Painel "Histórico" -- lista TODAS as rolagens da sessão (tipo=rolagem
    // de ChatMensagem), diferente do chat normal que mostra só as últimas
    // 200 mensagens (mistura texto e rolagem). Disponível pra mestre E
    // jogador -- rolar dado não é privilégio de ninguém, ver render().
    public bool $verHistoricoRolagens = false;
    public string $filtroAutorHistorico = ''; // '' = todo mundo

    // Painel "Estruturas" -- diferente de "layout salvo" acima (que
    // SUBSTITUI o mapa inteiro), uma Estrutura é um pedacinho (paredes/
    // portas/janelas relativas) que é ADICIONADO à mesa num ponto
    // escolhido (ver posicionarEstrutura()); pode ser usado várias vezes.
    public bool $posicionandoEstruturas = false;

    public $novaImagemFundo = null;

    public string $novaMensagem = '';
    public string $novaRolagem = '';
    // "modo oculto" do mestre -- enquanto ligado, toda rolagem feita fica
    // visível só pra ele (ver rolarDados()/render()). Só tem efeito quando
    // $this->papel === 'mestre'; jogador nem vê essa opção.
    public bool $rolagemOculta = false;

    // Vantagem/desvantagem pro PRÓXIMO clique em "Rolar" de um atributo
    // (rolarValorFichaToken(), ramo tipo=numero) -- "normal"|"vantagem"|
    // "desvantagem". Semântica de "1 tiro só": lido e resetado pra
    // "normal" no MOMENTO em que a rolagem é montada, nunca fica "armado"
    // sem querer pra rolagem seguinte de outro campo/token (ver
    // docs/decisoes-estruturais.md) -- também resetado ao trocar de token
    // em abrirToken(). Disponível pra jogador E mestre (diferente de
    // rolagemOculta): quem decide vantagem/desvantagem é quem está
    // rolando, não é uma ferramenta exclusiva do mestre.
    public string $modoRolagemAtributo = 'normal';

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
        $this->criandoToken = false;
        $this->editandoIniciativa = false;
        $this->editandoFog = false;
        $this->editandoParedes = false;
        $this->carregandoLayoutSalvo = false;
        $this->posicionandoEstruturas = false;
        $this->verHistoricoRolagens = false;
    }

    // ── layout da mesa (grade quadrada, hexagonal ou livre) ─────────────────

    public function iniciarEdicaoLayout(): void
    {
        $this->autorizarMestre();
        $this->fecharPaineisLaterais();
        $this->editandoLayout = true;
    }

    public function salvarLayout(): void
    {
        $this->autorizarMestre();

        abort_unless(in_array($this->layoutTipo, [
            MesaVirtual::GRID_SEM_GRID, MesaVirtual::GRID_QUADRADO, MesaVirtual::GRID_HEXAGONAL,
        ], true), 422);

        $mesa = $this->mesa();

        // largura/altura são só uma referência VISUAL (contorno marcando
        // onde o mapa "deveria" acabar) -- nunca trava token nem câmera,
        // que continuam podendo ir além; vazio/0 = sem limite (null).
        $mesa->update([
            'grid_tipo' => $this->layoutTipo,
            'largura' => $this->layoutLargura && $this->layoutLargura > 0 ? $this->layoutLargura : null,
            'altura' => $this->layoutAltura && $this->layoutAltura > 0 ? $this->layoutAltura : null,
        ]);

        // reencaixa os tokens que já existem na grade nova, senão eles
        // ficam soltos numa posição que não corresponde a nenhuma célula.
        $mesa->refresh();

        foreach ($mesa->tokens as $token) {
            $celula = $mesa->celulaMaisProxima((float) $token->pos_x, (float) $token->pos_y, $token->tamanho);
            $token->update(['pos_x' => $celula['x'], 'pos_y' => $celula['y']]);
        }

        $this->editandoLayout = false;
    }

    public function salvarImagemFundo(): void
    {
        $this->autorizarMestre();

        $this->validate([
            'novaImagemFundo' => 'required|image|max:5120',
        ]);

        $mesa = $this->mesa();

        // apaga a imagem antiga do disco pra não acumular arquivo órfão
        // toda vez que o mestre troca o mapa da mesa.
        if ($mesa->imagem_fundo) {
            Storage::disk('public')->delete($mesa->imagem_fundo);
        }

        $mesa->update([
            'imagem_fundo' => $this->novaImagemFundo->store('mesas-fundos', 'public'),
        ]);

        $this->novaImagemFundo = null;
    }

    public function removerImagemFundo(): void
    {
        $this->autorizarMestre();

        $mesa = $this->mesa();

        if ($mesa->imagem_fundo) {
            Storage::disk('public')->delete($mesa->imagem_fundo);
            $mesa->update(['imagem_fundo' => null]);
        }
    }

    // ── tokens ───────────────────────────────────────────────────────────────

    public function iniciarCriacaoToken(): void
    {
        $this->autorizarMestre();
        $this->fecharPaineisLaterais();
        $this->criandoToken = true;
    }

    /**
     * Conteúdos do catálogo do sistema da campanha que podem virar token
     * "criatura" -- só público/campanha (não expõe rascunhos privados de
     * outros criadores). Usado só pra montar o seletor do mestre.
     */
    protected function conteudosDisponiveis()
    {
        $sistema = $this->sessao->campanha->sistema;

        return $sistema->conteudos()
            ->whereIn('visibilidade', [ModuloConteudo::VISIBILIDADE_PUBLICO, ModuloConteudo::VISIBILIDADE_CAMPANHA])
            ->with('modulo.ordenarConteudoPorCampo')
            ->get()
            ->groupBy(fn (ModuloConteudo $c) => $c->modulo->nome)
            // ordem por nome é só o padrão -- Modulo::ordenarConteudos() usa
            // o campo que o criador escolheu pra esse módulo, se tiver
            // (ver CamposManager, mesmo mecanismo usado no FichaEditor).
            ->map(fn ($grupo) => $grupo->first()->modulo->ordenarConteudos($grupo));
    }

    /**
     * Elenco desta campanha que já tem ficha vinculada (CampanhaJogador.
     * ficha_id) -- candidatos a virar token "personagem". Usado só pra
     * montar o seletor do mestre.
     */
    protected function fichasDisponiveis()
    {
        return CampanhaJogador::where('campanha_id', $this->sessao->campanha_id)
            ->whereNotNull('ficha_id')
            ->with(['ficha:id,nome', 'jogador.user:id,name'])
            ->get();
    }

    /**
     * $x/$y vêm do centro da câmera do navegador de quem está criando --
     * assim o token novo aparece bem no meio do que a pessoa está vendo, em
     * vez de sempre no mesmo ponto fixo do mundo (que podia estar longe da
     * área que ela está olhando numa mesa sem limite).
     *
     * Quando novoTokenTipo é "criatura", o token guarda uma CÓPIA do
     * data_json do item do catálogo (atributos_json) -- editar essa cópia
     * depois (ex: tirar vida na luta) nunca muda o item original. Quando é
     * "jogador", NÃO copia nada -- o token lê/escreve direto na Ficha (ver
     * App\Models\MesaToken::ehPersonagem() e docs/decisoes-estruturais.md).
     */
    public function criarToken(float $x = 0, float $y = 0): void
    {
        $this->autorizarMestre();

        $nome = trim($this->novoTokenNome);
        $moduloConteudo = null;
        $jogadorId = null;

        if ($this->novoTokenTipo === 'criatura') {
            abort_unless($this->novoTokenConteudoId, 422);

            $sistema = $this->sessao->campanha->sistema;
            $moduloConteudo = ModuloConteudo::whereIn('visibilidade', [
                ModuloConteudo::VISIBILIDADE_PUBLICO, ModuloConteudo::VISIBILIDADE_CAMPANHA,
            ])
                ->whereHas('modulo', fn ($q) => $q->where('sistema_id', $sistema->id))
                ->findOrFail($this->novoTokenConteudoId);

            if ($nome === '') {
                $nome = $moduloConteudo->nome;
            }
        }

        if ($this->novoTokenTipo === 'jogador') {
            abort_unless($this->novoTokenFichaId, 422);

            // 404 se a ficha não é do elenco desta campanha -- nunca deixa
            // criar um token "personagem" a partir de uma ficha qualquer.
            $vinculo = CampanhaJogador::where('campanha_id', $this->sessao->campanha_id)
                ->whereNotNull('ficha_id')
                ->where('ficha_id', $this->novoTokenFichaId)
                ->firstOrFail();

            $jogadorId = $vinculo->jogador_id;

            if ($nome === '') {
                $nome = $vinculo->ficha->nome;
            }
        }

        if ($nome === '') {
            return;
        }

        $mesa = $this->mesa();
        $celula = $mesa->celulaMaisProxima($x, $y);

        $mesa->tokens()->create([
            'nome' => $nome,
            'cor'  => $this->novoTokenCor,
            'pos_x' => $celula['x'],
            'pos_y' => $celula['y'],
            'modulo_conteudo_id' => $moduloConteudo?->id,
            'atributos_json' => $moduloConteudo?->data_json,
            'ficha_id' => $this->novoTokenTipo === 'jogador' ? $this->novoTokenFichaId : null,
            // token "personagem" já nasce com a FOTO DA FICHA, se ela
            // tiver uma -- só o ponto de partida, continua editável
            // (imagem do token é uma cópia independente, ver
            // MesaToken::enviarImagemToken() e docs/decisoes-estruturais.md).
            'imagem' => $this->novoTokenTipo === 'jogador' ? $vinculo->ficha->imagem : null,
            // o próprio jogador já pode mover o token assim que ele é
            // criado, reusando MesaToken::podeSerMovidoPor() -- sem
            // atribuição manual extra do mestre.
            'controlado_por_jogador_id' => $jogadorId,
        ]);

        $this->novoTokenNome = '';
        $this->novoTokenTipo = 'livre';
        $this->novoTokenConteudoId = null;
        $this->novoTokenFichaId = null;
        $this->criandoToken = false;
    }

    /**
     * Self-service: o PRÓPRIO jogador coloca um token dele na mesa, sem
     * depender do mestre fazer isso por ele. Se ele já tem ficha vinculada
     * nesta campanha (CampanhaJogador.ficha_id -- a mesma que FichaEditor
     * edita), o token nasce "personagem" (ficha_id preenchido, mesma regra
     * de sempre -- nunca uma ficha escolhida livremente). Se ainda NÃO tem
     * ficha nenhuma, degrada graciosamente pra um token "livre" (sem
     * ficha_id) com o nome da própria conta -- pelo menos ele já consegue
     * mover alguma coisa na mesa em vez de ficar sem token nenhum enquanto
     * não cria um personagem. Idempotente: não duplica se ele já tem
     * QUALQUER token nesta mesa (chamar de novo por engano não cria um
     * segundo, nem troca o "livre" por um "personagem" depois que ele criar
     * a ficha -- isso o jogador faz manualmente removendo o antigo, se
     * quiser).
     */
    public function adicionarMeuToken(): void
    {
        abort_if($this->papel === 'mestre', 403);

        $jogador = Auth::user()->jogador;
        abort_unless($jogador, 403);

        $mesa = $this->mesa();

        if ($mesa->tokens()->where('controlado_por_jogador_id', $jogador->id)->exists()) {
            return;
        }

        $vinculo = CampanhaJogador::where('campanha_id', $this->sessao->campanha_id)
            ->where('jogador_id', $jogador->id)
            ->whereNotNull('ficha_id')
            ->first();

        $celula = $mesa->celulaMaisProxima(0, 0);

        $mesa->tokens()->create([
            'nome' => $vinculo?->ficha->nome ?? Auth::user()->name,
            'cor' => '#C9A84C',
            'pos_x' => $celula['x'],
            'pos_y' => $celula['y'],
            'ficha_id' => $vinculo?->ficha_id,
            'imagem' => $vinculo?->ficha->imagem,
            'controlado_por_jogador_id' => $jogador->id,
        ]);
    }

    public function removerToken(int $tokenId): void
    {
        $this->autorizarMestre();

        $mesa = $this->mesa();
        $token = $mesa->tokens()->where('id', $tokenId)->first();

        if ($token) {
            // se for quem está no turno agora, passa a vez antes de apagar
            // (senão o turno simplesmente sumiria no meio do combate).
            if ($mesa->combate_ativo && $mesa->combate_turno_token_id === $token->id) {
                $this->moverTurno($mesa, 1);
            }

            if ($token->imagem) {
                Storage::disk('public')->delete($token->imagem);
            }

            $token->delete();
        }

        if ($this->tokenSelecionadoId === $tokenId) {
            $this->fecharToken();
        }
    }

    /**
     * Abre o painel de detalhes/edição -- o mestre pode abrir qualquer
     * token, o jogador só os que ele controla (mesma regra de quem pode
     * mover). Clicar (sem arrastar) num token chama isso a partir do blade.
     */
    public function abrirToken(int $tokenId): void
    {
        $mesa = $this->mesa();
        $token = MesaToken::where('mesa_id', $mesa->id)->findOrFail($tokenId);

        abort_unless($token->podeSerMovidoPor(Auth::user()), 403);

        $this->tokenSelecionadoId = $token->id;
        $this->tokenEditNome = $token->nome;
        $this->tokenEditCor = $token->cor;
        $this->tokenEditTamanho = $token->tamanho;
        $this->tokenEditAtributos = $token->atributos_json ?? [];
        $this->tokenEditImagem = null;
        $this->modoRolagemAtributo = 'normal';
    }

    public function fecharToken(): void
    {
        $this->tokenSelecionadoId = null;
        $this->tokenEditAtributos = [];
        $this->tokenEditImagem = null;
    }

    /**
     * Salva nome/cor/tamanho sempre; se for token "criatura", também salva
     * os atributos (coagindo o tipo de cada um pelo Campo do módulo, igual
     * o Criador faz ao editar um item do catálogo).
     */
    public function salvarToken(): void
    {
        abort_unless($this->tokenSelecionadoId, 422);

        $mesa = $this->mesa();
        $token = MesaToken::where('mesa_id', $mesa->id)->findOrFail($this->tokenSelecionadoId);

        abort_unless($token->podeSerMovidoPor(Auth::user()), 403);

        $nome = trim($this->tokenEditNome);
        $tamanho = max(1, min(4, $this->tokenEditTamanho));
        $dados = [
            'nome'    => $nome !== '' ? $nome : $token->nome,
            'cor'     => $this->tokenEditCor,
            'tamanho' => $tamanho,
        ];

        // ímpar (1x1, 3x3) encaixa no centro de uma célula; par (2x2, 4x4)
        // encaixa numa interseção da grade -- se o tamanho mudou de um pro
        // outro, reencaixa a posição, senão o token fica meio quadro
        // deslocado da grade.
        if ($tamanho !== $token->tamanho) {
            $celula = $mesa->celulaMaisProxima((float) $token->pos_x, (float) $token->pos_y, $tamanho);
            $dados['pos_x'] = $celula['x'];
            $dados['pos_y'] = $celula['y'];
        }

        if ($token->ehCriatura()) {
            $campos = $token->moduloConteudo?->modulo?->campos ?? collect();
            $atributos = [];

            foreach ($campos as $campo) {
                // modo=tabela guarda um MAPA nível=>valor, não um escalar --
                // um token não tem "nível" pra resolver a tabela, e
                // (float) num array vira 1.0 sem erro nenhum no PHP,
                // corrompendo o dado. Preserva o valor original em vez de
                // tentar mostrar/editar (ver docs/decisoes-estruturais.md).
                if ($campo->ehTabela()) {
                    $atributos[$campo->id] = $token->atributos_json[$campo->id] ?? ($token->moduloConteudo->data_json[$campo->id] ?? null);
                    continue;
                }

                $valor = $this->tokenEditAtributos[$campo->id] ?? null;

                $atributos[$campo->id] = match ($campo->tipo) {
                    'booleano' => (bool) $valor,
                    'numero'   => ($valor !== null && $valor !== '') ? (float) $valor : null,
                    default    => $valor !== null ? (string) $valor : null,
                };
            }

            $dados['atributos_json'] = $atributos;
        }

        $token->update($dados);

        $this->fecharToken();
    }

    /**
     * Descarta os valores editados (ainda não salvos) e volta a mostrar os
     * atributos originais do item do catálogo -- útil se a ficha bagunçou
     * durante o combate e o mestre quer recomeçar do padrão.
     */
    public function resetarAtributosToken(): void
    {
        abort_unless($this->tokenSelecionadoId, 422);

        $mesa = $this->mesa();
        $token = MesaToken::where('mesa_id', $mesa->id)->findOrFail($this->tokenSelecionadoId);

        abort_unless($token->podeSerMovidoPor(Auth::user()), 403);
        abort_unless($token->ehCriatura(), 422);

        $this->tokenEditAtributos = $token->moduloConteudo?->data_json ?? [];
    }

    // ── token "personagem" -- recursos rastreia_atual da Ficha ──────────────

    /**
     * Três ações finas, mesmo formato de App\Livewire\Jogador\FichaEditor::
     * ajustarAtual()/definirAtual()/restaurarAtualParaMaximo(), mas por
     * token: escrevem DIRETO nas FichaCampo da ficha do jogador (nunca em
     * atributos_json -- ver App\Models\MesaToken::ehPersonagem() e
     * docs/decisoes-estruturais.md pelo motivo). Isso é o que deixa
     * "tomar dano em combate" refletir na ficha de verdade, e vice-versa.
     */
    public function ajustarRecursoTokenFicha(int $campoId, float $delta): void
    {
        $token = $this->tokenPersonagemAutorizado();
        $campo = $this->campoRastreavelDaFicha($token->ficha, $campoId);

        $token->ficha->ajustarValorAtual($campo, $delta);
    }

    public function definirRecursoTokenFicha(int $campoId, float $valor): void
    {
        $token = $this->tokenPersonagemAutorizado();
        $campo = $this->campoRastreavelDaFicha($token->ficha, $campoId);

        $token->ficha->definirValorAtual($campo, $valor);
    }

    public function restaurarRecursoTokenFicha(int $campoId): void
    {
        $token = $this->tokenPersonagemAutorizado();
        $campo = $this->campoRastreavelDaFicha($token->ficha, $campoId);

        $token->ficha->restaurarValorAtualParaMaximo($campo);
    }

    protected function tokenPersonagemAutorizado(): MesaToken
    {
        abort_unless($this->tokenSelecionadoId, 422);

        $mesa = $this->mesa();
        $token = MesaToken::where('mesa_id', $mesa->id)->findOrFail($this->tokenSelecionadoId);

        abort_unless($token->podeSerMovidoPor(Auth::user()), 403);
        abort_unless($token->ehPersonagem(), 422);

        return $token;
    }

    /**
     * NUNCA confia num campo_id solto vindo do cliente -- tem que
     * pertencer de fato aos módulos papel=ficha do SISTEMA desta ficha,
     * senão um campo de OUTRO sistema poderia poluir esta ficha com uma
     * linha FichaCampo fantasma (ou, no caso de rolarValorFichaToken(),
     * vazar se um campo daquele outro sistema tem fórmula calculável).
     *
     * ATENÇÃO: não exige rastreia_atual de propósito -- também é usado
     * pra rolar valores calculados (Furtividade, etc.), que nunca têm
     * rastreia_atual. O blade não tem botão de rolar pra campo
     * rastreia_atual, mas o backend não distingue -- rolar o "máximo" de
     * um recurso não corrompe nada, só produz uma rolagem sem sentido se
     * alguém forçar via wire:click manual.
     */
    protected function campoDaFicha(Ficha $ficha, int $campoId): Campo
    {
        $campo = $ficha->modulosFicha()->flatMap(fn ($m) => $m->campos)->firstWhere('id', $campoId);

        // tipo=dado (ex: "Dano da Espada: 1d8+3") também é rolável --
        // ver rolarValorFichaToken() -- mas nunca rastreável (rastreia_atual
        // só existe em tipo=numero, ver CamposManager::validarRastreiaAtual()),
        // então campoRastreavelDaFicha() abaixo continua rejeitando ele.
        abort_if(! $campo || ! in_array($campo->tipo, [Campo::TIPO_NUMERO, Campo::TIPO_DADO], true), 422);

        return $campo;
    }

    protected function campoRastreavelDaFicha(Ficha $ficha, int $campoId): Campo
    {
        $campo = $this->campoDaFicha($ficha, $campoId);

        abort_if(! $campo->rastreia_atual, 422);

        return $campo;
    }

    /**
     * Rola 1d20 + o valor calculado/digitado de um campo numero QUALQUER
     * da ficha do token "personagem" aberto (não só rastreia_atual) e
     * posta no chat da sessão -- mesmo formato de rolarDados(), só que a
     * notação é montada aqui em vez de vir digitada. "1d20" é a convenção
     * de teste de d20 (não configurável por sistema nesta rodada -- ver
     * docs/decisoes-estruturais.md).
     */
    public function rolarValorFichaToken(int $campoId): void
    {
        $token = $this->tokenPersonagemAutorizado();
        $campo = $this->campoDaFicha($token->ficha, $campoId);

        if ($campo->tipo === Campo::TIPO_DADO) {
            // dano de arma é rolado PURO (nunca 1d20+dado) -- convenção
            // universal de d20: ataque é 1d20+mod, dano é a própria
            // notação do dado.
            $expressao = trim((string) $token->ficha->valorBrutoCampo($campo));
            abort_if($expressao === '', 422);

            // dado_combinado_id -- ex: um "teste" que sempre soma 1 dado
            // de Atributo + 1 dado de Perícia (sistemas step-dice tipo
            // Ordem Paranormal 2), ver docs/decisoes-estruturais.md.
            // Degrada graciosamente (rola só o principal) se o campo
            // vinculado estiver vazio, com tipo trocado depois de já
            // linkado, ou com texto que não é notação de dado válida --
            // tipo=dado é texto livre NUNCA validado ao salvar, então
            // NUNCA concatena sem checar antes (senão um lixo no campo
            // vinculado derrubaria até a rolagem do principal, que
            // sozinho era perfeitamente válido).
            //
            // ehNotacaoValida($expressao) aqui (o PRINCIPAL, não só o
            // combinado) -- só a gramática ADITIVA aceita concatenação de
            // "+termo" no final; pool ("8d10>=6") e notação inválida não
            // aceitam. Sem essa checagem, um campo principal em pool com
            // dado_combinado_id configurado montaria "8d10>=6+1d8" --
            // nem pool nem aditiva, RolagemDados::rolar() rejeitaria a
            // expressão INTEIRA, abortando até a rolagem do pool que,
            // sozinho, era perfeitamente válido (mesma classe de bug que
            // o cuidado com texto lixo no campo vinculado já evita, só
            // que do lado do principal em vez do combinado).
            if ($campo->dado_combinado_id && RolagemDados::ehNotacaoValida($expressao)) {
                $campoCombinado = $token->ficha->modulosFicha()->flatMap(fn ($m) => $m->campos)->firstWhere('id', $campo->dado_combinado_id);
                $valorCombinado = ($campoCombinado && $campoCombinado->tipo === Campo::TIPO_DADO)
                    ? trim((string) $token->ficha->valorBrutoCampo($campoCombinado))
                    : '';

                if ($valorCombinado !== '' && RolagemDados::ehNotacaoValida($valorCombinado)) {
                    // mesmo cuidado de sinal do ramo numero logo abaixo --
                    // "1d8" + "-2" precisa virar "1d8-2", nunca "1d8+-2".
                    $sinal = str_starts_with($valorCombinado, '+') || str_starts_with($valorCombinado, '-') ? '' : '+';
                    $expressao .= "{$sinal}{$valorCombinado}";
                }
            }
        } else {
            $valor = $token->ficha->maximoEfetivo($campo);
            abort_if($valor === null, 422);
            $valor = (int) round($valor);

            // "1 tiro só": consome e já reseta modoRolagemAtributo aqui, antes
            // de qualquer coisa que possa abortar mais abaixo -- nunca fica
            // "armado" pra próxima rolagem de outro campo/token sem querer
            // (ver comentário da prop). match() com default explícito porque
            // é uma prop public -- um request Livewire forjado poderia setar
            // qualquer string, não só as 3 do <select>.
            $modo = $this->modoRolagemAtributo;
            $this->modoRolagemAtributo = 'normal';

            // "-3" é um termo bruto válido pro regex de RolagemDados; "+-3"
            // NÃO é -- por isso o sinal só é escrito quando $valor >= 0.
            $sinalValor = $valor >= 0 ? '+' : '';

            $expressao = match ($modo) {
                'vantagem' => "2d20kh1{$sinalValor}{$valor}",
                'desvantagem' => "2d20kl1{$sinalValor}{$valor}",
                default => "1d20{$sinalValor}{$valor}",
            };
        }

        // tipo=dado é texto livre NUNCA validado ao salvar (nenhuma regra
        // em FichaEditor/CamposManager) -- um jogador pode ter digitado
        // "espada longa" em vez de "1d8+3". RolagemDados::rolar() lança
        // InvalidArgumentException pra notação inválida (ou vazia) -- vira
        // 422 controlado, nunca um erro 500 nem uma rolagem inventada.
        try {
            $resultado = RolagemDados::rolar($expressao);
        } catch (\InvalidArgumentException) {
            abort(422);
        }

        $oculta = $this->papel === 'mestre' && $this->rolagemOculta;

        // Inclui o nome do TOKEN (não só do campo) -- sem isso, o mestre
        // rolando o atributo da ficha de OUTRO jogador apareceria no chat
        // só como "Mestre: Furtividade: ..." sem dizer de qual personagem.
        $mensagem = ChatMensagem::create([
            ...$this->autorAtual(),
            'sessao_id' => $this->sessao->id,
            'tipo' => ChatMensagem::TIPO_ROLAGEM,
            'texto' => "{$token->nome} — {$campo->nome}: {$resultado['formatado']}",
            'rolagem_total' => $resultado['total'],
            'oculta' => $oculta,
        ]);

        $this->avisarNovaMensagem($mensagem);
    }

    public function enviarImagemToken(): void
    {
        abort_unless($this->tokenSelecionadoId, 422);

        $mesa = $this->mesa();
        $token = MesaToken::where('mesa_id', $mesa->id)->findOrFail($this->tokenSelecionadoId);

        abort_unless($token->podeSerMovidoPor(Auth::user()), 403);

        $this->validate(['tokenEditImagem' => 'required|image|max:5120']);

        // apaga a imagem antiga do disco pra não acumular arquivo órfão
        // toda vez que troca a imagem do token.
        if ($token->imagem) {
            Storage::disk('public')->delete($token->imagem);
        }

        $token->update(['imagem' => $this->tokenEditImagem->store('mesas-tokens', 'public')]);

        $this->tokenEditImagem = null;
    }

    public function removerImagemToken(): void
    {
        abort_unless($this->tokenSelecionadoId, 422);

        $mesa = $this->mesa();
        $token = MesaToken::where('mesa_id', $mesa->id)->findOrFail($this->tokenSelecionadoId);

        abort_unless($token->podeSerMovidoPor(Auth::user()), 403);

        if ($token->imagem) {
            Storage::disk('public')->delete($token->imagem);
            $token->update(['imagem' => null]);
        }
    }

    /**
     * Liga ou desliga uma condição (Envenenado, Atordoado...) num token --
     * mesma régua de autorização de enviarImagemToken() (mestre OU o
     * jogador que controla aquele token especificamente, nunca um item
     * qualquer do catálogo fora do sistema desta campanha).
     */
    public function alternarCondicaoToken(int $conteudoId): void
    {
        abort_unless($this->tokenSelecionadoId, 422);

        $mesa = $this->mesa();
        $token = MesaToken::where('mesa_id', $mesa->id)->findOrFail($this->tokenSelecionadoId);

        abort_unless($token->podeSerMovidoPor(Auth::user()), 403);

        $sistema = $this->sessao->campanha->sistema;
        $conteudo = ModuloConteudo::whereHas('modulo', fn ($q) => $q->where('sistema_id', $sistema->id))
            ->findOrFail($conteudoId);

        abort_unless($conteudo->modulo->ehCondicao(), 422);

        $token->condicoes()->toggle($conteudo->id);
    }

    // ── névoa de guerra (fog of war) ─────────────────────────────────────────

    public function iniciarEdicaoFog(): void
    {
        $this->autorizarMestre();
        $this->fecharPaineisLaterais();
        $this->editandoFog = true;
    }

    /**
     * Liga/desliga a névoa pra essa mesa. Desligada, todo mundo vê tudo
     * normalmente (comportamento de sempre); ligada, os jogadores só veem o
     * que já foi revelado -- o mestre continua vendo tudo, só que com a
     * névoa esmaecida por cima pra saber o que ainda tá escondido.
     */
    public function alternarFog(): void
    {
        $this->autorizarMestre();

        $mesa = $this->mesa();
        $mesa->update(['fog_ativo' => ! $mesa->fog_ativo]);

        $this->avisarFogAtualizada();
    }

    /**
     * Revela ou oculta 1 célula (1 unidade de mundo -- sempre um quadrado
     * desse tamanho, independente do grid_tipo escolhido pro tabuleiro).
     * Qual das duas coisas faz depende do pincel atual ($fogPincel) -- o
     * terceiro modo ("selecionar") nunca chama isso, ele só acumula células
     * do lado do cliente (ver iniciarPinturaFog()/pintarFogNaPosicao() no
     * blade) até o mestre salvar como grupo.
     */
    public function pintarCelulaFog(int $celX, int $celY): void
    {
        $this->autorizarMestre();

        $mesa = $this->mesa();

        if ($this->fogPincel === 'ocultar') {
            MesaFogCelula::where('mesa_id', $mesa->id)
                ->where('cel_x', $celX)
                ->where('cel_y', $celY)
                ->delete();
        } else {
            MesaFogCelula::firstOrCreate(['mesa_id' => $mesa->id, 'cel_x' => $celX, 'cel_y' => $celY]);
        }

        $this->avisarFogAtualizada();
    }

    /**
     * Pincéis "ocultar" e "revelar" com arraste-retângulo: o mestre arrasta
     * um retângulo do ponto inicial até o ponto atual (ver
     * iniciarRetanguloFog()/atualizarRetanguloFog() no blade) e cada célula
     * ali dentro passa a refletir o pincel ATUAL ao soltar -- 'ocultar'
     * esconde todas, qualquer outro pincel ('revelar') revela todas.
     *
     * Antes, este método sempre INVERTIA cada célula (já revelada virava
     * oculta e vice-versa) não importa qual pincel estivesse ativo. Isso
     * confundia o mestre: com um retângulo cobrindo uma mistura de células
     * já reveladas e já ocultas, o resultado do "Ocultar" dependia do estado
     * anterior de cada célula individual, não do botão escolhido -- parte da
     * área que devia sumir continuava visível, e vice-versa. Como a tela só
     * tem duas opções (Revelar / Ocultar), o esperado é que a área
     * selecionada sempre termine no estado do pincel escolhido, sem exceção.
     */
    public function aplicarRetanguloFog(int $x1, int $y1, int $x2, int $y2): void
    {
        $this->autorizarMestre();

        $mesa = $this->mesa();

        $minX = min($x1, $x2);
        $maxX = max($x1, $x2);
        $minY = min($y1, $y2);
        $maxY = max($y1, $y2);

        // limite de segurança -- um retângulo gigantesco não pode virar
        // milhares de queries numa única requisição.
        abort_if(($maxX - $minX + 1) * ($maxY - $minY + 1) > 10000, 422, 'Área selecionada grande demais.');

        if ($this->fogPincel === 'ocultar') {
            MesaFogCelula::where('mesa_id', $mesa->id)
                ->whereBetween('cel_x', [$minX, $maxX])
                ->whereBetween('cel_y', [$minY, $maxY])
                ->delete();

            $this->avisarFogAtualizada();

            return;
        }

        // 'revelar' -- só insere as células que ainda não existem (a coluna
        // tem unique(mesa_id, cel_x, cel_y); inserir de novo uma célula já
        // revelada estouraria a constraint).
        $existentes = MesaFogCelula::where('mesa_id', $mesa->id)
            ->whereBetween('cel_x', [$minX, $maxX])
            ->whereBetween('cel_y', [$minY, $maxY])
            ->get(['cel_x', 'cel_y'])
            ->map(fn ($c) => $c->cel_x.'_'.$c->cel_y)
            ->flip();

        $novasLinhas = [];

        for ($x = $minX; $x <= $maxX; $x++) {
            for ($y = $minY; $y <= $maxY; $y++) {
                if (! $existentes->has($x.'_'.$y)) {
                    $novasLinhas[] = ['mesa_id' => $mesa->id, 'cel_x' => $x, 'cel_y' => $y];
                }
            }
        }

        if ($novasLinhas !== []) {
            MesaFogCelula::insert($novasLinhas);
        }

        $this->avisarFogAtualizada();
    }

    /**
     * Apaga todas as áreas já reveladas de uma vez -- a mesa é infinita, não
     * tem como "revelar tudo" (não existe um "tudo" numa grade sem fim), mas
     * "esconder tudo de novo" é só apagar as células já reveladas.
     */
    public function ocultarTudoFog(): void
    {
        $this->autorizarMestre();

        MesaFogCelula::where('mesa_id', $this->mesa()->id)->delete();

        $this->avisarFogAtualizada();
    }

    /**
     * Salva a seleção atual (montada do lado do cliente, célula por célula,
     * enquanto o pincel "selecionar" está ativo) como um grupo nomeado --
     * ex: "Casa", "Sala de estar". Não mexe no estado revelado/oculto de
     * nenhuma célula, só guarda a FORMA pra poder revelar/ocultar tudo de
     * uma vez depois (ver alternarGrupoFog()).
     *
     * $celulas chega do JS como uma lista de pares [x, y].
     */
    public function criarGrupoFog(string $nome, array $celulas): void
    {
        $this->autorizarMestre();

        $nome = trim($nome);

        if ($nome === '' || empty($celulas)) {
            return;
        }

        // mesmo teto de aplicarRetanguloFog() -- $celulas vem do cliente sem
        // limite nenhum; sem essa trava, uma seleção grande demais (bug no
        // JS ou requisição adulterada) faria um insert em massa desnecessário.
        abort_if(count($celulas) > 10000, 422, 'Grupo grande demais.');

        $grupo = MesaFogGrupo::create([
            'mesa_id' => $this->mesa()->id,
            'nome' => mb_substr($nome, 0, 80),
        ]);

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
            MesaFogGrupoCelula::insert($linhas);
        }
    }

    /**
     * Revela ($revelar = true) ou oculta ($revelar = false) TODAS as
     * células de um grupo salvo de uma vez -- é o "revelar o cômodo inteiro
     * com um clique" que o mestre pediu, em vez de pintar célula por
     * célula toda sessão.
     */
    public function alternarGrupoFog(int $grupoId, bool $revelar): void
    {
        $this->autorizarMestre();

        $mesa = $this->mesa();
        $grupo = MesaFogGrupo::where('mesa_id', $mesa->id)->findOrFail($grupoId);

        // 1 transação só pro grupo inteiro -- em vez de 1 lock de escrita
        // por célula (grupo grande = muitas idas e vindas disputando o
        // mesmo arquivo SQLite com outros jogadores conectados na mesma
        // mesa), o SQLite só precisa segurar o lock uma vez.
        DB::transaction(function () use ($grupo, $mesa, $revelar) {
            foreach ($grupo->celulas as $celula) {
                if ($revelar) {
                    MesaFogCelula::firstOrCreate([
                        'mesa_id' => $mesa->id, 'cel_x' => $celula->cel_x, 'cel_y' => $celula->cel_y,
                    ]);
                } else {
                    MesaFogCelula::where('mesa_id', $mesa->id)
                        ->where('cel_x', $celula->cel_x)
                        ->where('cel_y', $celula->cel_y)
                        ->delete();
                }
            }
        });

        $this->avisarFogAtualizada();
    }

    /**
     * Apaga só o atalho nomeado -- as células continuam com o estado atual
     * (reveladas ou não), isso aqui não esconde nem revela nada, só some
     * com o grupo da lista.
     */
    public function excluirGrupoFog(int $grupoId): void
    {
        $this->autorizarMestre();

        MesaFogGrupo::where('mesa_id', $this->mesa()->id)->where('id', $grupoId)->delete();
    }

    protected function avisarFogAtualizada(): void
    {
        try {
            FogAtualizada::dispatch($this->sessao->id);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    #[On('echo-private:mesa.{sessao.id},FogAtualizada')]
    public function onFogAtualizada(): void
    {
        // mesma ideia do onTokenMovido() -- só precisa disparar um novo
        // render(), que busca o estado da névoa de novo direto do banco.
    }

    // ── paredes ───────────────────────────────────────────────────────────────

    public function iniciarEdicaoParedes(): void
    {
        $this->autorizarMestre();
        $this->fecharPaineisLaterais();
        $this->editandoParedes = true;
    }

    /**
     * Troca o que o próximo arraste no painel Paredes vai criar -- 1 método
     * só em vez dos 3 botões mexerem direto em 2 props com `$set()`
     * encadeado: um `wire:click="$set(a, x); $set(b, y)"` com 2 chamadas
     * não garante as DUAS de fato rodando (achado testando esta feature --
     * o segundo `$set()` da cadeia às vezes não tinha efeito, deixando
     * `desenhandoComoJanela` "grudado" em true depois de voltar pra
     * "Parede"). Um método único sempre deixa exatamente 1 dos 2 flags
     * ligado, nunca os dois.
     */
    public function selecionarTipoDeParede(string $tipo): void
    {
        $this->autorizarMestre();
        $this->desenhandoComoPorta = $tipo === 'porta';
        $this->desenhandoComoJanela = $tipo === 'janela';
    }

    /**
     * Cria 1 segmento de parede (x1,y1)-(x2,y2), em unidades de mundo -- o
     * blade já encaixa as duas pontas no canto da grade mais próximo antes
     * de mandar pra cá (ver iniciarDesenhoParede()/finalizarDesenhoParede()
     * no Alpine). Ignora clique sem arrastar (as duas pontas iguais viram
     * uma "parede" de comprimento zero, inútil).
     */
    public function criarParede(float $x1, float $y1, float $x2, float $y2): void
    {
        $this->autorizarMestre();

        if (abs($x1 - $x2) < 0.01 && abs($y1 - $y2) < 0.01) {
            return;
        }

        $this->mesa()->paredes()->create([
            ...compact('x1', 'y1', 'x2', 'y2'),
            'eh_porta' => $this->desenhandoComoPorta,
            'eh_janela' => $this->desenhandoComoJanela,
        ]);

        $this->avisarParedeAtualizada();
    }

    public function removerParede(int $paredeId): void
    {
        $this->autorizarMestre();

        $this->mesa()->paredes()->where('id', $paredeId)->delete();

        $this->avisarParedeAtualizada();
    }

    public function limparParedes(): void
    {
        $this->autorizarMestre();

        $this->mesa()->paredes()->delete();

        $this->avisarParedeAtualizada();
    }

    /**
     * Abre/fecha uma porta -- mestre pode a qualquer momento; jogador só
     * se algum token que ele controla estiver perto o bastante (ver
     * jogadorPertoDaPorta()). Portas fechadas bloqueiam linha de visão
     * igual parede comum; abertas, param de bloquear (ver
     * revelarVisaoDoToken()).
     */
    public function alternarPorta(int $paredeId): void
    {
        $mesa = $this->mesa();
        $parede = $mesa->paredes()->findOrFail($paredeId);

        abort_unless($parede->eh_porta, 422);

        if ($this->papel !== 'mestre') {
            abort_unless($this->jogadorPertoDaPorta($mesa, $parede), 403);
        }

        $abrindo = ! $parede->aberta;
        $parede->update(['aberta' => $abrindo]);

        // Abrir a porta remove um bloqueio de visão -- sem isso, o
        // jogador só via o que ficou visível do outro lado depois de
        // mover o token de novo (revelarVisaoDoToken() só rodava em
        // moverToken()). Recalcula a partir da posição ATUAL de cada
        // token que ele controla, igual já acontece ao mover -- mesmo
        // guard de fog_ativo/grid_tipo, e mesmo método (só ADICIONA
        // célula revelada, nunca esconde: fechar a porta de novo não tira
        // nada que já foi visto).
        if ($abrindo && $this->papel !== 'mestre' && $mesa->fog_ativo && $mesa->grid_tipo !== 'sem_grid') {
            $jogador = Auth::user()->jogador;

            if ($jogador) {
                foreach ($mesa->tokens()->where('controlado_por_jogador_id', $jogador->id)->get() as $token) {
                    $this->revelarVisaoDoToken($mesa, (float) $token->pos_x, (float) $token->pos_y);
                }
            }
        }

        $this->avisarParedeAtualizada();
    }

    protected function jogadorPertoDaPorta(MesaVirtual $mesa, MesaParede $parede): bool
    {
        $jogador = Auth::user()->jogador;

        if (! $jogador) {
            return false;
        }

        return $mesa->tokens()
            ->where('controlado_por_jogador_id', $jogador->id)
            ->get()
            ->contains(fn (MesaToken $t) => LinhaDeVisao::distanciaPontoSegmento(
                (float) $t->pos_x, (float) $t->pos_y, $parede->x1, $parede->y1, $parede->x2, $parede->y2
            ) <= self::ALCANCE_PORTA_JOGADOR);
    }

    protected function avisarParedeAtualizada(): void
    {
        try {
            ParedeAtualizada::dispatch($this->sessao->id);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    #[On('echo-private:mesa.{sessao.id},ParedeAtualizada')]
    public function onParedeAtualizada(): void
    {
        // mesma ideia do onTokenMovido() -- só precisa disparar um novo
        // render(), que busca as paredes de novo direto do banco.
    }

    // ── régua de medição (linha/cone/círculo) e desenho livre ───────────────
    // Ao contrário de paredes/névoa/layout, ESTAS ações NÃO são exclusivas do
    // mestre -- tanto mestre quanto jogador podem desenhar a própria régua
    // pra conferir alcance de magia/habilidade (ver docs/decisoes-
    // estruturais.md). A geometria de "quantos tokens estão dentro da área"
    // roda inteiramente no cliente (Alpine); aqui só guarda/retransmite a
    // forma em unidades de mundo.

    /**
     * @return int id do desenho criado -- o Alpine usa esse retorno (via
     *             $wire.call(), que devolve uma Promise) pra saber qual
     *             registro apagar depois do timeout, no modo "some sozinho"
     *             (ver finalizarDesenhoForma() no blade).
     */
    public function criarDesenho(string $tipo, array $dados, bool $persistente): int
    {
        abort_unless(in_array($tipo, ['linha', 'cone', 'circulo', 'livre'], true), 422);

        $desenho = $this->mesa()->desenhos()->create([
            ...$this->autorAtual(),
            'tipo' => $tipo,
            'dados' => $this->validarDadosDesenho($tipo, $dados),
            'persistente' => $persistente,
        ]);

        $this->avisarDesenhoAtualizado();

        return $desenho->id;
    }

    /**
     * Só quem desenhou (comparando o usuário autenticado, não o papel --
     * um jogador não apaga o desenho de OUTRO jogador) ou o mestre da
     * campanha pode remover -- mesmo espírito de MesaToken::
     * podeSerMovidoPor(), só que comparando o user_id bruto em vez de um id
     * de jogador/mestre, porque autor_user_id é simétrico pros dois papéis
     * (ver App\Models\ChatMensagem, mesmo padrão de autoria).
     */
    public function removerDesenho(int $desenhoId): void
    {
        $desenho = $this->mesa()->desenhos()->findOrFail($desenhoId);

        abort_unless($desenho->autor_user_id === Auth::id() || $this->papel === 'mestre', 403);

        $desenho->delete();

        $this->avisarDesenhoAtualizado();
    }

    public function limparTodosDesenhos(): void
    {
        $this->autorizarMestre();

        $this->mesa()->desenhos()->delete();

        $this->avisarDesenhoAtualizado();
    }

    /**
     * Validação defensiva e leve -- este método é chamado por QUALQUER
     * jogador autenticado (não só mestre, ver criarDesenho() acima), então
     * não dá pra confiar cegamente no array vindo do cliente. Não precisa
     * ser exaustiva, só evitar NaN/infinito ou valores absurdos quebrando o
     * desenho pra todo mundo na mesa.
     */
    protected function validarDadosDesenho(string $tipo, array $dados): array
    {
        $numero = function (string $chave) use ($dados) {
            $valor = $dados[$chave] ?? null;

            abort_unless(is_numeric($valor), 422);

            $valor = (float) $valor;

            abort_unless(is_finite($valor) && abs($valor) <= 10000, 422);

            return $valor;
        };

        return match ($tipo) {
            'linha' => [
                'x1' => $numero('x1'), 'y1' => $numero('y1'),
                'x2' => $numero('x2'), 'y2' => $numero('y2'),
                'largura' => max(0.1, min(10, $numero('largura'))),
            ],
            'cone' => [
                'origemX' => $numero('origemX'), 'origemY' => $numero('origemY'),
                'alvoX' => $numero('alvoX'), 'alvoY' => $numero('alvoY'),
            ],
            'circulo' => [
                'origemX' => $numero('origemX'), 'origemY' => $numero('origemY'),
                'raio' => max(0.1, $numero('raio')),
            ],
            'livre' => [
                'pontos' => collect($dados['pontos'] ?? [])
                    ->take(300)
                    ->map(function ($ponto) {
                        abort_unless(is_array($ponto) && is_numeric($ponto['x'] ?? null) && is_numeric($ponto['y'] ?? null), 422);

                        return ['x' => (float) $ponto['x'], 'y' => (float) $ponto['y']];
                    })
                    ->values()
                    ->all(),
            ],
            default => abort(422),
        };
    }

    protected function avisarDesenhoAtualizado(): void
    {
        try {
            DesenhoAtualizado::dispatch($this->sessao->id);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    #[On('echo-private:mesa.{sessao.id},DesenhoAtualizado')]
    public function onDesenhoAtualizado(): void
    {
        // vazio de propósito -- mesma ideia do onParedeAtualizada().
    }

    // ── rastreador de iniciativa / rodadas ──────────────────────────────────

    public function iniciarEdicaoIniciativa(): void
    {
        $this->autorizarMestre();
        $this->fecharPaineisLaterais();
        $this->editandoIniciativa = true;
    }

    /**
     * Abre o painel de histórico de rolagens -- sem autorizarMestre()
     * de propósito, qualquer um na mesa (mestre ou jogador) pode ver o
     * histórico (o jogador só enxerga as próprias rolagens ocultas, as de
     * outro continuam escondidas -- mesmo filtro que render() já aplica
     * pro chat normal).
     */
    public function iniciarHistoricoRolagens(): void
    {
        $this->fecharPaineisLaterais();
        $this->verHistoricoRolagens = true;
        $this->filtroAutorHistorico = '';
    }

    /**
     * Define (ou apaga, passando null/vazio) a iniciativa de um token --
     * quem não tem iniciativa definida fica de fora do rastreador. Se for
     * a iniciativa de quem está no turno agora e ela for apagada, passa a
     * vez sozinho pro próximo, pra não deixar o combate "travado" nele.
     */
    public function definirIniciativa(int $tokenId, $valor): void
    {
        $this->autorizarMestre();

        $mesa = $this->mesa();
        $token = MesaToken::where('mesa_id', $mesa->id)->findOrFail($tokenId);

        $iniciativa = ($valor === null || $valor === '') ? null : max(-999, min(999, (int) $valor));
        $token->update(['iniciativa' => $iniciativa]);

        if ($iniciativa === null && $mesa->combate_ativo && $mesa->combate_turno_token_id === $token->id) {
            $this->moverTurno($mesa, 1);
        }

        $this->avisarCombateAtualizado();
    }

    public function iniciarCombate(): void
    {
        $this->autorizarMestre();

        $mesa = $this->mesa();
        $ordem = $mesa->ordemIniciativa();

        if ($ordem->isEmpty()) {
            return;
        }

        $mesa->update([
            'combate_ativo' => true,
            'combate_rodada' => 1,
            'combate_turno_token_id' => $ordem->first()->id,
        ]);

        $this->avisarCombateAtualizado();
    }

    public function encerrarCombate(): void
    {
        $this->autorizarMestre();

        $this->mesa()->update([
            'combate_ativo' => false,
            'combate_rodada' => 1,
            'combate_turno_token_id' => null,
        ]);

        $this->avisarCombateAtualizado();
    }

    public function avancarTurno(): void
    {
        $this->autorizarMestre();

        $mesa = $this->mesa();
        abort_unless($mesa->combate_ativo, 422);

        $this->moverTurno($mesa, 1);
        $this->avisarCombateAtualizado();
    }

    public function voltarTurno(): void
    {
        $this->autorizarMestre();

        $mesa = $this->mesa();
        abort_unless($mesa->combate_ativo, 422);

        $this->moverTurno($mesa, -1);
        $this->avisarCombateAtualizado();
    }

    /**
     * Anda $direcao posições (1 = próximo, -1 = anterior) na ordem de
     * iniciativa atual. Passar do fim pro começo soma uma rodada; voltar do
     * começo pro fim tira uma (nunca deixa a rodada ficar menor que 1). A
     * ordem é sempre reconsultada na hora -- se o mestre mudar uma
     * iniciativa no meio do combate, o "quem está no turno" continua sendo
     * o mesmo token (âncora por id, não por posição na lista).
     */
    protected function moverTurno(MesaVirtual $mesa, int $direcao): void
    {
        $ordem = $mesa->ordemIniciativa();

        if ($ordem->isEmpty()) {
            $mesa->update(['combate_turno_token_id' => null]);

            return;
        }

        $indiceAtual = $ordem->search(fn (MesaToken $t) => $t->id === $mesa->combate_turno_token_id);
        $indiceAtual = $indiceAtual === false ? 0 : $indiceAtual;

        $total = $ordem->count();
        $novoIndice = $indiceAtual + $direcao;
        $rodada = $mesa->combate_rodada;

        if ($novoIndice >= $total) {
            $novoIndice = 0;
            $rodada++;
        } elseif ($novoIndice < 0) {
            $novoIndice = $total - 1;
            $rodada = max(1, $rodada - 1);
        }

        $mesa->update([
            'combate_turno_token_id' => $ordem[$novoIndice]->id,
            'combate_rodada' => $rodada,
        ]);
    }

    protected function avisarCombateAtualizado(): void
    {
        try {
            CombateAtualizado::dispatch($this->sessao->id);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    #[On('echo-private:mesa.{sessao.id},CombateAtualizado')]
    public function onCombateAtualizado(): void
    {
        // mesma ideia do onTokenMovido() -- só precisa disparar um novo
        // render(), que busca o estado do combate de novo direto do banco.
    }

    /**
     * Move um token e avisa todo mundo conectado na mesa via WebSocket. Quem
     * está arrastando já vê o token na posição nova localmente (otimista, via
     * Alpine) antes desse round-trip terminar -- esse broadcast é pra
     * atualizar os OUTROS navegadores conectados na mesma sessão.
     *
     * $x/$y são coordenadas de mundo (não há limite -- a mesa é infinita);
     * a posição final é travada na célula mais próxima quando o layout é
     * quadrado ou hexagonal, e fica exatamente onde soltou no layout livre.
     */
    public function moverToken(int $tokenId, float $x, float $y): void
    {
        $mesa = $this->mesa();
        $token = MesaToken::where('mesa_id', $mesa->id)->findOrFail($tokenId);

        abort_unless($token->podeSerMovidoPor(Auth::user()), 403);

        $celula = $mesa->celulaMaisProxima($x, $y, $token->tamanho);

        $token->update(['pos_x' => $celula['x'], 'pos_y' => $celula['y']]);

        // jogador move o PRÓPRIO token (podeSerMovidoPor() acima já
        // garante isso -- um jogador só move o token dele mesmo) ->
        // revela a área que ele enxergaria dali, respeitando paredes.
        // Mestre movendo qualquer token (o dele ou um NPC) nunca aciona
        // isso -- ele já vê tudo e revela manualmente quando quiser. Só
        // faz sentido com névoa ligada e num grid de verdade (sem_grid
        // não tem célula de névoa pra revelar).
        if ($this->papel === 'jogador' && $mesa->fog_ativo && $mesa->grid_tipo !== 'sem_grid') {
            $this->revelarVisaoDoToken($mesa, $celula['x'], $celula['y']);
        }

        // O broadcast é só pra atualizar os OUTROS navegadores em tempo real --
        // se o Reverb estiver fora do ar (ou a conexão falhar por qualquer
        // motivo), isso não pode derrubar a requisição inteira e fazer o
        // token voltar pra posição antiga na tela de quem acabou de arrastar
        // (a posição já foi salva no banco pela linha acima).
        try {
            TokenMovido::dispatch($this->sessao->id, $token->id, $celula['x'], $celula['y']);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Revela em mesa_fog_celulas tudo que é visível a partir de
     * (origemX, origemY) -- ver App\Support\LinhaDeVisao. Permanente
     * (mesmo modelo da névoa hoje): uma vez revelada, a célula continua
     * revelada pra todo mundo mesmo que o token saia dali depois -- não
     * é "visão dinâmica" que esconde de novo.
     */
    protected function revelarVisaoDoToken(MesaVirtual $mesa, float $origemX, float $origemY): void
    {
        // porta ABERTA e janela NUNCA bloqueiam visão -- só parede comum e
        // porta FECHADA entram na lista de bloqueios (ver alternarPorta()).
        $paredes = $mesa->paredes
            ->reject(fn (MesaParede $p) => ($p->eh_porta && $p->aberta) || $p->eh_janela)
            ->map(fn (MesaParede $p) => [
                'x1' => $p->x1, 'y1' => $p->y1, 'x2' => $p->x2, 'y2' => $p->y2,
            ])->all();

        $celulas = LinhaDeVisao::celulasVisiveis($origemX, $origemY, self::RAIO_VISAO_JOGADOR, $paredes, $mesa->grid_tipo);

        if ($celulas === []) {
            return;
        }

        // mesmo padrão de aplicarRetanguloFog() -- só insere o que ainda
        // não existe, pra não estourar a unique(mesa_id, cel_x, cel_y)
        // de mesa_fog_celulas.
        $existentes = MesaFogCelula::where('mesa_id', $mesa->id)
            ->whereBetween('cel_x', [min(array_column($celulas, 'x')), max(array_column($celulas, 'x'))])
            ->whereBetween('cel_y', [min(array_column($celulas, 'y')), max(array_column($celulas, 'y'))])
            ->get(['cel_x', 'cel_y'])
            ->map(fn ($c) => $c->cel_x.'_'.$c->cel_y)
            ->flip();

        $novas = collect($celulas)
            ->reject(fn ($c) => $existentes->has($c['x'].'_'.$c['y']))
            ->map(fn ($c) => ['mesa_id' => $mesa->id, 'cel_x' => $c['x'], 'cel_y' => $c['y']])
            ->values()->all();

        if ($novas === []) {
            return;
        }

        MesaFogCelula::insert($novas);

        $this->avisarFogAtualizada();
    }

    #[On('echo-private:mesa.{sessao.id},TokenMovido')]
    public function onTokenMovido(): void
    {
        // não precisa fazer nada aqui -- qualquer método público sendo
        // chamado já dispara um novo render(), que busca os tokens de novo
        // direto do banco (já com a posição que o outro usuário salvou).
    }

    /**
     * Mesmo raciocínio de onTokenMovido() -- vazio de propósito. $this->sessao
     * é uma prop tipada (model binding do Livewire), refeita do banco a
     * cada request; só precisamos FORÇAR um novo request/render pra quem
     * está esperando (jogador vendo "aguardando o mestre iniciar") pegar o
     * status novo sem recarregar a página.
     */
    #[On('echo-private:mesa.{sessao.id},SessaoStatusAtualizado')]
    public function onSessaoStatusAtualizado(): void
    {
        //
    }

    // ── chat e rolagem de dados ─────────────────────────────────────────────

    protected function autorAtual(): array
    {
        $user = Auth::user();

        return [
            'autor_user_id' => $user->id,
            'autor_nome' => $user->name,
            'autor_tipo' => $this->papel,
        ];
    }

    public function enviarMensagem(): void
    {
        $texto = trim($this->novaMensagem);

        if ($texto === '') {
            return;
        }

        $mensagem = ChatMensagem::create([
            ...$this->autorAtual(),
            'sessao_id' => $this->sessao->id,
            'tipo' => ChatMensagem::TIPO_MENSAGEM,
            'texto' => mb_substr($texto, 0, 1000),
        ]);

        $this->novaMensagem = '';

        $this->avisarNovaMensagem($mensagem);
    }

    /**
     * Interpreta a notação (ex: "1d20+5") e rola de verdade no servidor --
     * nunca confia num resultado calculado no navegador, senão dava pra
     * forjar rolagem só editando o JS.
     */
    public function rolarDados(): void
    {
        $expressao = trim($this->novaRolagem);

        if ($expressao === '') {
            return;
        }

        try {
            $resultado = RolagemDados::rolar($expressao);
        } catch (\InvalidArgumentException $e) {
            $this->addError('novaRolagem', $e->getMessage());

            return;
        }

        // só o mestre pode rolar oculto -- se um jogador de alguma forma
        // mandar essa flag como true (ex: adulterando o payload do
        // Livewire), ela é ignorada aqui.
        $oculta = $this->papel === 'mestre' && $this->rolagemOculta;

        $mensagem = ChatMensagem::create([
            ...$this->autorAtual(),
            'sessao_id' => $this->sessao->id,
            'tipo' => ChatMensagem::TIPO_ROLAGEM,
            'texto' => $resultado['formatado'],
            'rolagem_total' => $resultado['total'],
            'oculta' => $oculta,
        ]);

        $this->novaRolagem = '';
        $this->resetErrorBag('novaRolagem');

        $this->avisarNovaMensagem($mensagem);
    }

    protected function avisarNovaMensagem(ChatMensagem $mensagem): void
    {
        try {
            MensagemEnviada::dispatch($this->sessao->id, $mensagem->id);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    #[On('echo-private:mesa.{sessao.id},MensagemEnviada')]
    public function onMensagemEnviada(): void
    {
        // mesma ideia do onTokenMovido() -- só precisa disparar um novo
        // render(), que busca as mensagens de novo direto do banco.
    }

    // ── carregar layout salvo (App\Models\MesaLayout) ────────────────────────

    public function iniciarCarregarLayoutSalvo(): void
    {
        $this->autorizarMestre();
        $this->fecharPaineisLaterais();
        $this->carregandoLayoutSalvo = true;
    }

    /**
     * Aplica um MesaLayout (mapa salvo fora de qualquer sessão, do próprio
     * mestre ou público da comunidade) na mesa desta sessão: troca
     * grid/fundo, e SUBSTITUI paredes e grupos de névoa pelos do layout.
     * Nunca mexe em token, fog_ativo/fog_celulas (o que já foi revelado
     * pros jogadores), combate ou chat -- isso é estado de jogo em
     * andamento, não faz parte do "mapa" que o layout representa.
     */
    public function carregarLayoutSalvo(int $layoutId): void
    {
        $this->autorizarMestre();

        $mestreId = Auth::user()->mestre->id;

        $layout = MesaLayout::where(function ($query) use ($mestreId) {
            $query->where('mestre_id', $mestreId)->orWhere('publico', true);
        })->findOrFail($layoutId);

        $mesa = $this->mesa();

        $mesa->update([
            'grid_tipo' => $layout->grid_tipo,
            'imagem_fundo' => $layout->imagem_fundo,
            'config_json' => $layout->config_json,
        ]);

        $mesa->paredes()->delete();
        foreach ($layout->paredes as $paredeOrigem) {
            $mesa->paredes()->create([
                'x1' => $paredeOrigem->x1, 'y1' => $paredeOrigem->y1,
                'x2' => $paredeOrigem->x2, 'y2' => $paredeOrigem->y2,
            ]);
        }

        $mesa->fogGrupos()->delete(); // cascade já limpa mesa_fog_grupo_celulas
        foreach ($layout->grupos as $grupoOrigem) {
            $novoGrupo = $mesa->fogGrupos()->create(['nome' => $grupoOrigem->nome]);

            $linhas = $grupoOrigem->celulas->map(fn ($c) => [
                'grupo_id' => $novoGrupo->id, 'cel_x' => $c->cel_x, 'cel_y' => $c->cel_y,
                'created_at' => now(), 'updated_at' => now(),
            ])->all();

            if ($linhas !== []) {
                MesaFogGrupoCelula::insert($linhas);
            }
        }

        // reencaixa os tokens que já existem na mesa pro grid novo -- mesma
        // lógica do salvarLayout() (troca manual de grid).
        $mesa->refresh();
        foreach ($mesa->tokens as $token) {
            $celula = $mesa->celulaMaisProxima((float) $token->pos_x, (float) $token->pos_y, $token->tamanho);
            $token->update(['pos_x' => $celula['x'], 'pos_y' => $celula['y']]);
        }

        $this->carregandoLayoutSalvo = false;

        $this->avisarFogAtualizada();
        $this->avisarParedeAtualizada();
    }

    // ── estruturas (pedaços de mapa reutilizáveis, carimbados num ponto) ────────

    public function iniciarPosicionarEstruturas(): void
    {
        $this->autorizarMestre();
        $this->fecharPaineisLaterais();
        $this->posicionandoEstruturas = true;
    }

    /**
     * Carimba uma Estrutura (própria ou pública de outro mestre) na mesa
     * desta sessão, ADICIONANDO um novo App\Models\MesaParede por
     * segmento dela, cada um deslocado por (px, py) -- o ponto onde o
     * mestre clicou (ver o Alpine "estruturaArmada" no blade). Diferente
     * de carregarLayoutSalvo(), nunca apaga nada que já existe na mesa; só
     * soma. Uma porta da estrutura sempre nasce FECHADA aqui (aberta é
     * estado de jogo em andamento, não faz parte do molde salvo).
     */
    public function posicionarEstrutura(int $estruturaId, float $px, float $py): void
    {
        $this->autorizarMestre();

        $mestreId = Auth::user()->mestre->id;

        $estrutura = Estrutura::where(function ($query) use ($mestreId) {
            $query->where('mestre_id', $mestreId)->orWhere('publico', true);
        })->findOrFail($estruturaId);

        $mesa = $this->mesa();

        foreach ($estrutura->paredes as $paredeOrigem) {
            $mesa->paredes()->create([
                'x1' => $paredeOrigem->x1 + $px, 'y1' => $paredeOrigem->y1 + $py,
                'x2' => $paredeOrigem->x2 + $px, 'y2' => $paredeOrigem->y2 + $py,
                'eh_porta' => $paredeOrigem->eh_porta,
                'eh_janela' => $paredeOrigem->eh_janela,
            ]);
        }

        $this->posicionandoEstruturas = false;

        $this->avisarParedeAtualizada();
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
