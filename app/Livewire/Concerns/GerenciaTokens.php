<?php

namespace App\Livewire\Concerns;

use App\Events\TokenMovido;
use App\Models\CampanhaJogador;
use App\Models\Campo;
use App\Models\ChatMensagem;
use App\Models\Ficha;
use App\Models\MesaFogCelula;
use App\Models\MesaParede;
use App\Models\MesaToken;
use App\Models\MesaVirtual;
use App\Models\ModuloConteudo;
use App\Support\LinhaDeVisao;
use App\Support\RolagemDados;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\On;

/**
 * Tokens -- criação, edição, movimento e visão automática através da
 * névoa. Inclui o caso especial do token "personagem" (ligado a uma
 * Ficha de verdade, ver App\Models\MesaToken::ehPersonagem()) e a
 * rolagem de valores da ficha a partir do token. Extraído de
 * App\Livewire\MesaVirtualBoard (ver docs/decisoes-estruturais.md,
 * 2026-10-09) -- faz parte da MESMA classe/instância (trait, não um
 * objeto à parte), só vive num arquivo próprio por assunto. Precisa de
 * `mesa()`/`autorizarMestre()`/`fecharPaineisLaterais()`/
 * `self::RAIO_VISAO_JOGADOR` (classe principal), `avisarFogAtualizada()`
 * (GerenciaNevoaDeGuerra), `moverTurno()` (GerenciaCombate) e
 * `autorAtual()`/`avisarNovaMensagem()` (GerenciaChatERolagens).
 */
trait GerenciaTokens
{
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
        $celula = $mesa->clampDentroDoLimite($celula['x'], $celula['y']);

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
        $celula = $mesa->clampDentroDoLimite($celula['x'], $celula['y']);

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
            $celula = $mesa->clampDentroDoLimite($celula['x'], $celula['y'], $tamanho);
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
        $celula = $mesa->clampDentroDoLimite($celula['x'], $celula['y'], $token->tamanho);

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
}
