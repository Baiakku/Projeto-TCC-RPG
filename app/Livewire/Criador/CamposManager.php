<?php

namespace App\Livewire\Criador;

use App\Models\Campo;
use App\Models\FichaCampo;
use App\Models\Modulo;
use App\Models\ModuloConteudo;
use App\Support\FormulaCampo;
use Livewire\Component;

class CamposManager extends Component
{
    public Modulo $modulo;

    // null = ordena o catálogo desse módulo por nome (padrão de sempre);
    // um id de Campo troca pra ordenar pelo valor daquele campo (ex:
    // Habilidades por "Nível") -- ver Modulo::ordenarConteudos().
    public ?int $ordenarConteudoPorCampoId = null;

    public function mount(Modulo $modulo): void
    {
        $this->modulo = $modulo;
        $this->ordenarConteudoPorCampoId = $modulo->ordenar_conteudo_por_campo_id;
    }

    public function updatedOrdenarConteudoPorCampoId(): void
    {
        $this->modulo->update(['ordenar_conteudo_por_campo_id' => $this->ordenarConteudoPorCampoId ?: null]);
    }

    // form de "novo campo"
    public string $novoNome = '';
    public string $novoTipo = 'texto';
    public bool $novoNecessario = false;
    public string $novoOpcoes = ''; // só usado quando novoTipo === 'lista', separado por vírgula
    public ?int $novoReferenciaModuloId = null; // só usado quando novoTipo === 'referencia'
    public bool $novoMultiplo = false;          // idem -- permite escolher mais de um item
    public string $novoModo = 'livre';          // 'livre' | 'formula' | 'orcamento'
    public string $novoFormula = '';            // só usado quando novoModo === 'formula' (exige novoTipo=numero)
    public bool $novoFormulaTravada = true;
    public string $novoOrcamentoMaximo = '';    // só usado quando novoModo === 'orcamento' (exige referencia+multiplo)
    public ?int $novoOrcamentoCampoCustoId = null;
    public bool $novoRastreiaAtual = false;     // exige tipo=numero, só em módulo papel=ficha
    public bool $novoQuantificavel = false;     // exige referencia+multiplo, papel=ficha, modo != orcamento
    public ?int $novoDadoCombinadoId = null;    // só usado quando novoTipo === 'dado', papel=ficha

    // edição inline de um campo já existente
    public ?int $editandoId = null;
    public string $editNome = '';
    public string $editTipo = 'texto';
    // snapshot do tipo ORIGINAL (antes de qualquer troca no <select>) --
    // comparado com editTipo pra saber se o criador está de fato TROCANDO
    // o tipo (não só reabrindo a edição) e decidir se mostra o aviso de
    // consequência (ver dadosAfetadosPelaTrocaDeTipo() e editar() abaixo).
    public string $editTipoOriginal = '';
    public bool $editNecessario = false;
    public string $editOpcoes = '';
    public ?int $editReferenciaModuloId = null;
    public bool $editMultiplo = false;
    public string $editModo = 'livre';
    public string $editFormula = '';
    public bool $editFormulaTravada = true;
    public string $editOrcamentoMaximo = '';
    public ?int $editOrcamentoCampoCustoId = null;
    public bool $editRastreiaAtual = false;
    public bool $editQuantificavel = false;
    public ?int $editDadoCombinadoId = null;

    /**
     * Livewire chama automaticamente sempre que novoTipo muda (é
     * wire:model.live) -- reseta os campos "extras" que só faziam
     * sentido pro tipo ANTERIOR, senão sobrevivem à troca com um valor
     * órfão que quebra a validação de adicionar() com um erro que nem
     * aparece na tela (o <select>/checkbox daquele campo já não é mais
     * renderizado pro tipo novo -- ex: escolher modo=Fórmula com
     * tipo=Número, depois mudar de ideia pra tipo=Texto sem tocar no
     * modo: novoModo continua 'formula', e validarModoFormula() rejeita
     * com "só é válido pra Número", só que o <select> de modo já sumiu
     * da tela, então o erro nunca aparece pra ninguém ver -- BUG REAL
     * relatado pelo usuário, mesma causa em editar() abaixo). Mesmo
     * raciocínio de por que um campo recém-adicionado sempre nasce com
     * modo=livre: cada tipo começa limpo, nunca herda config de outro.
     */
    public function updatedNovoTipo(): void
    {
        $this->novoOpcoes = '';
        $this->novoReferenciaModuloId = null;
        $this->novoMultiplo = false;
        $this->novoModo = 'livre';
        $this->novoFormula = '';
        $this->novoFormulaTravada = true;
        $this->novoOrcamentoMaximo = '';
        $this->novoOrcamentoCampoCustoId = null;
        $this->novoRastreiaAtual = false;
        $this->novoQuantificavel = false;
        $this->novoDadoCombinadoId = null;
    }

    /**
     * Mesma correção de updatedNovoTipo(), pro formulário de edição
     * inline -- ver dadosAfetadosPelaTrocaDeTipo() pro aviso de
     * consequência (ortogonal a isto: aquele avisa sobre o VALOR já
     * salvo no campo; isto evita o próprio salvamento falhar calado por
     * causa de config extra órfã de outro modo/tipo).
     */
    public function updatedEditTipo(): void
    {
        $this->editOpcoes = '';
        $this->editReferenciaModuloId = null;
        $this->editMultiplo = false;
        $this->editModo = 'livre';
        $this->editFormula = '';
        $this->editFormulaTravada = true;
        $this->editOrcamentoMaximo = '';
        $this->editOrcamentoCampoCustoId = null;
        $this->editRastreiaAtual = false;
        $this->editQuantificavel = false;
        $this->editDadoCombinadoId = null;
    }

    /**
     * Onde um campo recém-criado nasce no grid da ficha: embaixo de tudo
     * que já existe (maior posicao_y + altura de todos os campos do
     * módulo), começando na coluna 0, com a largura sugerida pro tipo
     * (ver Campo::larguraPadraoParaTipo()) -- o Criador arrasta/redimensiona
     * pra posição final depois na tela separada "Layout da Ficha" (ver
     * App\Livewire\Criador\LayoutFichaEditor). Só módulo papel=ficha usa
     * isso de verdade (é onde aquele grid aparece); em papel=catalogo o
     * valor fica gravado mas sem efeito visual nenhum.
     */
    protected function proximaPosicaoLivre(string $tipo, bool $rastreiaAtual = false): array
    {
        $proximoY = $this->camposQuery()->reduce(
            fn (?int $carry, Campo $c) => max($carry ?? 0, $c->posicao_y + $c->altura),
            0
        );

        // rastreia_atual renderiza um bloco "Atual/Máximo" ABAIXO do input
        // normal (ver _campo-input-ficha.blade.php) -- precisa de 2 linhas,
        // senão o conteúdo vaza por cima do que vier na linha seguinte.
        $altura = $rastreiaAtual ? 2 : 1;

        return ['posicao_x' => 0, 'posicao_y' => $proximoY, 'altura' => $altura, 'largura' => Campo::larguraPadraoParaTipo($tipo)];
    }

    protected function camposQuery()
    {
        return $this->modulo->campos()->orderBy('ordem')->get();
    }

    /**
     * Campos candidatos a serem referenciados numa fórmula deste módulo --
     * mesmo escopo que ResolvedorFormulaCampos vai usar de verdade depois
     * (ver App\Livewire\jogador\FichaEditor e App\Http\Controllers\Criador\
     * ConteudoController): todos os módulos papel=ficha do Sistema, se
     * este módulo for de ficha (uma fórmula de atributo pode usar
     * atributos de outro módulo do mesmo personagem); só os campos DESTE
     * módulo, se for de catálogo (um item de catálogo só enxerga os
     * próprios campos, nunca os de outro item).
     */
    protected function escopoFormula()
    {
        // Além de numero, inclui booleano -- não pode SER fórmula (só
        // Número pode, ver validarModoFormula() abaixo), mas pode ser
        // REFERENCIADO por uma (ex.: se(treinado_em_furtividade, ..., ...)).
        // modo=tabela é excluído -- o valor bruto dele é um mapa
        // nível=>valor, nunca resolvível por nome como um Campo comum
        // (ver ResolvedorFormulaCampos::resolver()); só entra numa
        // fórmula via a variável embutida que Ficha::
        // variaveisDeConteudosEscolhidos() expõe, daí o hint separado
        // logo abaixo em vez de aparecer nesta lista.
        $tipos = [Campo::TIPO_NUMERO, Campo::TIPO_BOOLEANO];

        if ($this->modulo->ehFicha()) {
            return Campo::whereIn(
                'modulo_id',
                $this->modulo->sistema->modulos()->where('papel', Modulo::PAPEL_FICHA)->pluck('id')
            )->whereIn('tipo', $tipos)->where('modo', '!=', Campo::MODO_TABELA)->get();
        }

        return $this->modulo->campos()->whereIn('tipo', $tipos)->where('modo', '!=', Campo::MODO_TABELA)->get();
    }

    /**
     * Slugs de todo campo tipo=numero/booleano de qualquer módulo
     * papel=catalogo deste sistema -- exibido como hint (junto do de
     * `nivel`) na tela de fórmula de um módulo ficha, já que esses nomes
     * só ficam resolvíveis via Ficha::variaveisDeConteudosEscolhidos()
     * quando a ficha tiver escolhido o conteúdo correspondente (ver
     * escopoFormula()).
     */
    protected function slugsConteudoDoSistema()
    {
        return Campo::whereIn(
            'modulo_id',
            $this->modulo->sistema->modulos()->where('papel', Modulo::PAPEL_CATALOGO)->pluck('id')
        )
            ->whereIn('tipo', [Campo::TIPO_NUMERO, Campo::TIPO_BOOLEANO])
            ->get()
            ->map(fn (Campo $c) => FormulaCampo::normalizarNome($c->nome))
            ->unique()
            ->values();
    }

    public function adicionar(): void
    {
        $this->validate([
            'novoNome' => ['required', 'string', 'min:2', 'max:80'],
            'novoTipo' => ['required', 'in:texto,numero,lista,booleano,dado,referencia'],
            'novoReferenciaModuloId' => ['required_if:novoTipo,referencia', 'nullable', 'exists:modulos,id'],
            'novoModo' => ['required', 'in:livre,formula,orcamento,tabela'],
            'novoFormula' => ['required_if:novoModo,formula', 'nullable', 'string', 'max:'.FormulaCampo::MAX_EXPRESSAO_LENGTH],
            'novoOrcamentoMaximo' => ['required_if:novoModo,orcamento', 'nullable', 'integer', 'min:1'],
            'novoOrcamentoCampoCustoId' => ['required_if:novoModo,orcamento', 'nullable', 'integer'],
        ], [
            'novoNome.required' => 'Dê um nome ao campo.',
            'novoNome.min'      => 'O nome deve ter pelo menos 2 caracteres.',
            'novoReferenciaModuloId.required_if' => 'Escolha a qual módulo esse campo faz referência.',
            'novoFormula.required_if' => 'Escreva a fórmula.',
            'novoOrcamentoMaximo.required_if' => 'Diga o máximo de pontos que dá pra gastar.',
            'novoOrcamentoCampoCustoId.required_if' => 'Escolha o campo de custo.',
        ]);

        $this->validarModoFormula('novoModo', 'novoFormula', $this->novoModo, $this->novoTipo, $this->novoFormula);
        $this->validarModoOrcamento(
            'novoModo', 'novoOrcamentoCampoCustoId', $this->novoModo, $this->novoTipo,
            $this->novoMultiplo, $this->novoReferenciaModuloId, $this->novoOrcamentoCampoCustoId,
        );
        $this->validarRastreiaAtual('novoRastreiaAtual', $this->novoRastreiaAtual, $this->novoTipo);
        $this->validarQuantificavel(
            'novoQuantificavel', $this->novoQuantificavel, $this->novoTipo, $this->novoMultiplo, $this->novoModo, null,
        );
        $this->validarModoTabela('novoModo', $this->novoModo, $this->novoTipo);
        $this->validarDadoCombinado('novoDadoCombinadoId', $this->novoDadoCombinadoId, $this->novoTipo, null);

        $proximaOrdem = ($this->modulo->campos()->max('ordem') ?? 0) + 1;
        $posicao = $this->proximaPosicaoLivre($this->novoTipo, $this->novoTipo === Campo::TIPO_NUMERO && $this->novoRastreiaAtual);

        Campo::create([
            'modulo_id'   => $this->modulo->id,
            'nome'        => $this->novoNome,
            'tipo'        => $this->novoTipo,
            'opcoes_json' => $this->novoTipo === 'lista' ? $this->parseOpcoes($this->novoOpcoes) : null,
            'referencia_modulo_id' => $this->novoTipo === 'referencia' ? $this->novoReferenciaModuloId : null,
            'multiplo'    => $this->novoTipo === 'referencia' ? $this->novoMultiplo : false,
            'necessario'  => $this->novoNecessario,
            'ordem'       => $proximaOrdem,
            'largura'     => $posicao['largura'],
            'posicao_x'   => $posicao['posicao_x'],
            'posicao_y'   => $posicao['posicao_y'],
            'altura'      => $posicao['altura'],
            'modo'        => $this->novoModo,
            'formula'     => $this->novoModo === 'formula' ? $this->novoFormula : null,
            'formula_travada' => $this->novoModo === 'formula' ? $this->novoFormulaTravada : true,
            'orcamento_maximo' => $this->novoModo === 'orcamento' ? (int) $this->novoOrcamentoMaximo : null,
            'orcamento_campo_custo_id' => $this->novoModo === 'orcamento' ? $this->novoOrcamentoCampoCustoId : null,
            'rastreia_atual' => $this->novoTipo === 'numero' ? $this->novoRastreiaAtual : false,
            'quantificavel' => $this->novoTipo === Campo::TIPO_REFERENCIA && $this->novoMultiplo ? $this->novoQuantificavel : false,
            'dado_combinado_id' => $this->novoTipo === Campo::TIPO_DADO ? $this->novoDadoCombinadoId : null,
        ]);

        $this->reset([
            'novoNome', 'novoNecessario', 'novoOpcoes', 'novoReferenciaModuloId', 'novoMultiplo',
            'novoModo', 'novoFormula', 'novoFormulaTravada', 'novoOrcamentoMaximo', 'novoOrcamentoCampoCustoId',
            'novoRastreiaAtual', 'novoQuantificavel', 'novoDadoCombinadoId',
        ]);
        $this->novoTipo = 'texto';
    }

    /**
     * modo=formula só faz sentido em cima de um valor numérico -- uma
     * fórmula calcula um número, não faz sentido "calcular" um texto
     * livre, uma lista de opções ou uma referência a outro módulo. Também
     * confere que a fórmula pelo menos faz sentido sintaticamente (não dá
     * pra confirmar que toda referência de nome existe -- isso depende dos
     * OUTROS campos, que podem mudar depois -- mas erro de sintaxe dá pra
     * pegar já na hora de salvar, em vez de só quando alguém tentar usar).
     * Compartilhado por adicionar()/salvarEdicao(), por isso recebe o nome
     * das propriedades (novoModo/editModo etc.) pra apontar o erro no
     * campo certo.
     */
    protected function validarModoFormula(string $propModo, string $propFormula, string $modo, string $tipo, string $formula): void
    {
        if ($modo !== Campo::MODO_FORMULA) {
            return;
        }

        if ($tipo !== Campo::TIPO_NUMERO) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                $propModo => 'Modo Fórmula só é válido para campos do tipo Número.',
            ]);
        }

        try {
            // resolvedor "tudo vale 1" -- só pra pegar erro de SINTAXE
            // (parêntese sem fechar, função desconhecida, divisão por
            // zero literal etc.), não erro de nome indefinido -- isso
            // depende de quais outros campos existem, que podem mudar
            // depois (ver docs/decisoes-estruturais.md).
            FormulaCampo::avaliar($formula, fn (string $nome) => 1.0);
        } catch (\InvalidArgumentException $e) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                $propFormula => 'Fórmula inválida: '.$e->getMessage(),
            ]);
        }
    }

    /**
     * modo=orcamento só faz sentido em cima de tipo=referencia+multiplo
     * (o jogador escolhe vários itens de um catálogo) e só dentro de um
     * módulo papel=ficha (é o JOGADOR preenchendo a própria ficha que
     * gasta pontos -- um item de catálogo não "escolhe" outros itens com
     * orçamento). Também confere que orcamentoCampoCustoId é de fato um
     * campo tipo=numero que pertence ao módulo referenciado -- sem isso,
     * "quanto custa cada item" não tem de onde ler o número.
     */
    protected function validarModoOrcamento(
        string $propModo,
        string $propOrcamentoCampoCustoId,
        string $modo,
        string $tipo,
        bool $multiplo,
        ?int $referenciaModuloId,
        ?int $orcamentoCampoCustoId,
    ): void {
        if ($modo !== Campo::MODO_ORCAMENTO) {
            return;
        }

        if (! $this->modulo->ehFicha()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                $propModo => 'Modo Orçamento só é válido em módulos de ficha (atributos do personagem).',
            ]);
        }

        if ($tipo !== Campo::TIPO_REFERENCIA || ! $multiplo) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                $propModo => 'Modo Orçamento só é válido pra campos do tipo Referência com "Permite mais de um" marcado.',
            ]);
        }

        $campoCusto = $referenciaModuloId
            ? Campo::where('modulo_id', $referenciaModuloId)->where('id', $orcamentoCampoCustoId)->where('tipo', Campo::TIPO_NUMERO)->first()
            : null;

        if (! $campoCusto) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                $propOrcamentoCampoCustoId => 'Escolha um campo numérico do módulo referenciado pra usar como custo de cada item.',
            ]);
        }
    }

    /**
     * rastreia_atual só faz sentido em cima de tipo=numero (é um "atual"
     * separado do "máximo" numérico -- não existe "atual" de um texto ou
     * de uma referência) e só num módulo papel=ficha (o "atual" é gasto/
     * recuperado durante a sessão de UM personagem; um item de catálogo
     * não tem uma sessão de jogo pra gastar recurso nenhum).
     */
    protected function validarRastreiaAtual(string $propRastreiaAtual, bool $rastreiaAtual, string $tipo): void
    {
        if (! $rastreiaAtual) {
            return;
        }

        if ($tipo !== Campo::TIPO_NUMERO) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                $propRastreiaAtual => 'Rastrear valor atual só é válido para campos do tipo Número.',
            ]);
        }

        if (! $this->modulo->ehFicha()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                $propRastreiaAtual => 'Rastrear valor atual só é válido em módulos de ficha (atributos do personagem).',
            ]);
        }
    }

    /**
     * quantificavel só faz sentido em cima de tipo=referencia+multiplo
     * (mesmo raciocínio de modo=orcamento: o jogador escolhe VÁRIOS itens)
     * dentro de um módulo papel=ficha, e é mutuamente exclusivo com
     * modo=orcamento nesta rodada (combinar as duas coisas -- "quantidade"
     * E "custo em pontos" no mesmo campo -- fica de fora de propósito, ver
     * docs/decisoes-estruturais.md).
     *
     * Trava extra: alternar o flag num campo que JÁ tem FichaCampo salvo
     * reinterpretaria o formato salvo errado (lista de ids vira "mapa"
     * sem sentido, ou vice-versa) -- recusa a edição em vez de corromper
     * dado silenciosamente, mesmo padrão de restrictOnDelete já usado
     * noutros lugares deste arquivo.
     */
    protected function validarQuantificavel(
        string $propQuantificavel,
        bool $quantificavel,
        string $tipo,
        bool $multiplo,
        string $modo,
        ?int $campoId,
    ): void {
        if ($campoId !== null) {
            $campoAtual = Campo::find($campoId);

            if ($campoAtual && $campoAtual->quantificavel !== $quantificavel && FichaCampo::where('campo_id', $campoId)->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    $propQuantificavel => 'Já existem fichas com dado salvo neste campo -- alternar "quantidade por item" mudaria como esse dado é lido. Crie um campo novo em vez de mudar este.',
                ]);
            }
        }

        if (! $quantificavel) {
            return;
        }

        if ($tipo !== Campo::TIPO_REFERENCIA || ! $multiplo) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                $propQuantificavel => 'Quantidade por item só é válida pra campos do tipo Referência com "Permite mais de um" marcado.',
            ]);
        }

        if (! $this->modulo->ehFicha()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                $propQuantificavel => 'Quantidade por item só é válida em módulos de ficha (atributos do personagem).',
            ]);
        }

        if ($modo === Campo::MODO_ORCAMENTO) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                $propQuantificavel => 'Quantidade por item não pode ser combinada com Orçamento de pontos no mesmo campo.',
            ]);
        }
    }

    /**
     * modo=tabela só faz sentido em cima de tipo=numero e só num módulo
     * papel=catalogo -- é o OPOSTO de rastreia_atual/orcamento (que
     * exigem papel=ficha): uma tabela de progressão é propriedade do
     * ITEM DE CATÁLOGO (ex: espaços de magia por nível de uma Classe),
     * não um atributo pessoal da ficha do jogador. Estruturalmente já
     * impossível de coexistir com os outros modos (colunas `tipo`/`papel`
     * mutuamente exclusivas), mas ainda dá uma mensagem clara em vez de
     * um erro confuso mais adiante.
     */
    protected function validarModoTabela(string $propModo, string $modo, string $tipo): void
    {
        if ($modo !== Campo::MODO_TABELA) {
            return;
        }

        if ($tipo !== Campo::TIPO_NUMERO) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                $propModo => 'Modo Tabela só é válido para campos do tipo Número.',
            ]);
        }

        if (! $this->modulo->ehCatalogo()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                $propModo => 'Modo Tabela só é válido em módulos de catálogo (ex: uma Classe) -- é uma propriedade do item, não da ficha do jogador.',
            ]);
        }
    }

    /**
     * dado_combinado_id só faz sentido em tipo=dado, dentro de um módulo
     * papel=ficha (mesmo raciocínio de rastreia_atual/orcamento -- é o
     * JOGADOR rolando um teste da própria ficha, não um item de
     * catálogo). O campo ALVO precisa ser tipo=dado também, de um módulo
     * papel=ficha do MESMO sistema (nunca de outro -- mesma postura de
     * segurança de MesaVirtualBoard::campoDaFicha(), "nunca confia num
     * campo_id solto"), e não pode ser o próprio campo.
     */
    protected function validarDadoCombinado(string $prop, ?int $dadoCombinadoId, string $tipo, ?int $campoIdAtual): void
    {
        if ($dadoCombinadoId === null) {
            return;
        }

        if ($tipo !== Campo::TIPO_DADO) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                $prop => 'Combinar com outro dado só é válido para campos do tipo Dado.',
            ]);
        }

        if (! $this->modulo->ehFicha()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                $prop => 'Combinar com outro dado só é válido em módulos de ficha (atributos do personagem).',
            ]);
        }

        if ($dadoCombinadoId === $campoIdAtual) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                $prop => 'Um campo não pode ser combinado com ele mesmo.',
            ]);
        }

        $alvo = Campo::whereIn(
            'modulo_id',
            $this->modulo->sistema->modulos()->where('papel', Modulo::PAPEL_FICHA)->pluck('id')
        )->where('id', $dadoCombinadoId)->where('tipo', Campo::TIPO_DADO)->first();

        if (! $alvo) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                $prop => 'Escolha um campo tipo Dado de um módulo de ficha deste sistema.',
            ]);
        }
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
        $this->editTipoOriginal = $campo->tipo;
        $this->editNecessario = $campo->necessario;
        $this->editOpcoes     = $campo->opcoes_json ? implode(', ', $campo->opcoes_json) : '';
        $this->editReferenciaModuloId = $campo->referencia_modulo_id;
        $this->editMultiplo   = $campo->multiplo;
        $this->editModo       = $campo->modo;
        $this->editFormula    = $campo->formula ?? '';
        $this->editFormulaTravada = $campo->formula_travada;
        $this->editOrcamentoMaximo = $campo->orcamento_maximo !== null ? (string) $campo->orcamento_maximo : '';
        $this->editOrcamentoCampoCustoId = $campo->orcamento_campo_custo_id;
        $this->editRastreiaAtual = $campo->rastreia_atual;
        $this->editQuantificavel = $campo->quantificavel;
        $this->editDadoCombinadoId = $campo->dado_combinado_id;
    }

    public function cancelarEdicao(): void
    {
        $this->editandoId = null;
    }

    /**
     * Quantos itens de catálogo (ou fichas, se módulo=ficha) já têm valor
     * preenchido no campo sendo editado -- 0 sempre que o tipo escolhido
     * no <select> ainda é o mesmo original (trocar nome/obrigatório/etc.
     * não afeta valor nenhum já salvo -- ConteudoController::
     * montarDataJson() sempre chaveia pelo ID do campo, nunca pelo nome).
     *
     * Usado só pra AVISAR da consequência antes de salvar (ver
     * salvarEdicao() e o wire:confirm condicional no blade) -- nunca
     * BLOQUEIA a troca de tipo, só informa. O valor em si não é apagado
     * na hora: ele fica órfão (guardado com o formato do tipo ANTIGO,
     * ex. um float onde agora se espera uma string de lista) até alguém
     * abrir e salvar aquele item/ficha de novo -- aí que o formulário,
     * não conseguindo reconhecer o valor antigo no tipo novo, manda um
     * valor vazio no lugar dele, sobrescrevendo o que existia.
     */
    public function dadosAfetadosPelaTrocaDeTipo(): int
    {
        if ($this->editandoId === null || $this->editTipo === $this->editTipoOriginal) {
            return 0;
        }

        if ($this->modulo->ehCatalogo()) {
            return ModuloConteudo::where('modulo_id', $this->modulo->id)
                ->whereNotNull("data_json->{$this->editandoId}")
                ->count();
        }

        return FichaCampo::where('campo_id', $this->editandoId)->whereNotNull('valor')->count();
    }

    public function salvarEdicao(): void
    {
        $this->validate([
            'editNome' => ['required', 'string', 'min:2', 'max:80'],
            'editTipo' => ['required', 'in:texto,numero,lista,booleano,dado,referencia'],
            'editReferenciaModuloId' => ['required_if:editTipo,referencia', 'nullable', 'exists:modulos,id'],
            'editModo' => ['required', 'in:livre,formula,orcamento,tabela'],
            'editFormula' => ['required_if:editModo,formula', 'nullable', 'string', 'max:'.FormulaCampo::MAX_EXPRESSAO_LENGTH],
            'editOrcamentoMaximo' => ['required_if:editModo,orcamento', 'nullable', 'integer', 'min:1'],
            'editOrcamentoCampoCustoId' => ['required_if:editModo,orcamento', 'nullable', 'integer'],
        ], [
            'editReferenciaModuloId.required_if' => 'Escolha a qual módulo esse campo faz referência.',
            'editFormula.required_if' => 'Escreva a fórmula.',
            'editOrcamentoMaximo.required_if' => 'Diga o máximo de pontos que dá pra gastar.',
            'editOrcamentoCampoCustoId.required_if' => 'Escolha o campo de custo.',
        ]);

        $this->validarModoFormula('editModo', 'editFormula', $this->editModo, $this->editTipo, $this->editFormula);
        $this->validarModoOrcamento(
            'editModo', 'editOrcamentoCampoCustoId', $this->editModo, $this->editTipo,
            $this->editMultiplo, $this->editReferenciaModuloId, $this->editOrcamentoCampoCustoId,
        );
        $this->validarRastreiaAtual('editRastreiaAtual', $this->editRastreiaAtual, $this->editTipo);
        $this->validarQuantificavel(
            'editQuantificavel', $this->editQuantificavel, $this->editTipo, $this->editMultiplo, $this->editModo, $this->editandoId,
        );
        $this->validarModoTabela('editModo', $this->editModo, $this->editTipo);
        $this->validarDadoCombinado('editDadoCombinadoId', $this->editDadoCombinadoId, $this->editTipo, $this->editandoId);

        $campo = $this->modulo->campos()->findOrFail($this->editandoId);

        $campo->update([
            'nome'        => $this->editNome,
            'tipo'        => $this->editTipo,
            'opcoes_json' => $this->editTipo === 'lista' ? $this->parseOpcoes($this->editOpcoes) : null,
            'referencia_modulo_id' => $this->editTipo === 'referencia' ? $this->editReferenciaModuloId : null,
            'multiplo'    => $this->editTipo === 'referencia' ? $this->editMultiplo : false,
            'necessario'  => $this->editNecessario,
            'modo'        => $this->editModo,
            'formula'     => $this->editModo === 'formula' ? $this->editFormula : null,
            'formula_travada' => $this->editModo === 'formula' ? $this->editFormulaTravada : true,
            'orcamento_maximo' => $this->editModo === 'orcamento' ? (int) $this->editOrcamentoMaximo : null,
            'orcamento_campo_custo_id' => $this->editModo === 'orcamento' ? $this->editOrcamentoCampoCustoId : null,
            'rastreia_atual' => $this->editTipo === Campo::TIPO_NUMERO ? $this->editRastreiaAtual : false,
            'quantificavel' => $this->editTipo === Campo::TIPO_REFERENCIA && $this->editMultiplo ? $this->editQuantificavel : false,
            'dado_combinado_id' => $this->editTipo === Campo::TIPO_DADO ? $this->editDadoCombinadoId : null,
        ]);

        $this->editandoId = null;
    }

    public function excluir(int $id): void
    {
        $campo = $this->modulo->campos()->findOrFail($id);

        // mesmo padrão de ModulosIndex::excluir() -- travar a exclusão com
        // mensagem clara em vez de deixar orfanizar silenciosamente (ver
        // Campo::orcamentoCampoCusto()/migration add_modo_orcamento_a_campos).
        if ($campo->referenciadoComoCustoPor()->exists()) {
            session()->flash('erro', 'Não é possível excluir: outro campo usa este como custo de orçamento.');

            return;
        }

        if ($campo->combinadoPor()->exists()) {
            session()->flash('erro', 'Não é possível excluir: outro campo usa este como dado combinado.');

            return;
        }

        $campo->delete();
    }

    // Sem drag-and-drop na LISTA de edição por enquanto (exigiria uma lib JS
    // tipo SortableJS) -- subir/descer troca a "ordem" com o vizinho,
    // suficiente pra reorganizar em que sequência os campos aparecem nessa
    // lista (independente de POSIÇÃO visual na ficha, que é controlada pela
    // tela separada "Layout da Ficha" -- ver App\Livewire\Criador\
    // LayoutFichaEditor).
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
            // módulos do mesmo sistema pra escolher como alvo de um campo
            // "referência" -- inclui o próprio módulo (uma referência a si
            // mesmo é válida, ex: um Talento que exige outro Talento).
            'modulosDisponiveis' => $this->modulo->sistema->modulos()->orderBy('nome')->get(['id', 'nome']),
            // nome original + slug (o que a fórmula de verdade reconhece) de
            // cada campo candidato a ser referenciado numa fórmula -- exibido
            // como dica ao lado da textarea de fórmula, pro Criador não
            // precisar adivinhar o formato exato do nome.
            'variaveisDisponiveis' => $this->escopoFormula()
                ->map(fn (Campo $c) => ['nome' => $c->nome, 'slug' => FormulaCampo::normalizarNome($c->nome)])
                ->values(),
            // slugs de campo numero/booleano de módulo catálogo do sistema
            // -- só ficam resolvíveis se a ficha tiver escolhido o
            // conteúdo correspondente (ver Ficha::
            // variaveisDeConteudosEscolhidos()), por isso é um hint à
            // parte de variaveisDisponiveis, não incluído nela.
            'slugsConteudoDoSistema' => $this->slugsConteudoDoSistema(),
            // campos tipo=numero do módulo escolhido como "referencia_modulo_id"
            // (no form de adicionar/editar, respectivamente) -- candidatos a
            // guardar o custo de cada item, pro select de orcamento_campo_custo_id.
            'camposCustoNovo' => $this->campoCustoCandidatos($this->novoReferenciaModuloId),
            'camposCustoEdit' => $this->campoCustoCandidatos($this->editReferenciaModuloId),
            // campos tipo=dado de módulo papel=ficha do sistema, candidatos
            // a "combinar com outro dado ao rolar" -- exclui o próprio
            // campo sendo editado (não pode se combinar com ele mesmo).
            'camposDadoNovo' => $this->camposDadoCandidatos(null),
            'camposDadoEdit' => $this->camposDadoCandidatos($this->editandoId),
            // 0 sempre que não há troca de tipo em andamento -- ver
            // dadosAfetadosPelaTrocaDeTipo() (aviso de consequência antes
            // de salvar, nunca bloqueia a edição).
            'qtdAfetadaPelaTrocaDeTipo' => $this->dadosAfetadosPelaTrocaDeTipo(),
            // candidatos a "ordenar o catálogo por este campo" -- exclui
            // tipo=referencia (não tem um valor escalar só, teria que
            // resolver o nome de outro item pra comparar) e modo=tabela
            // (guarda um mapa nível=>valor, não um valor único).
            'camposOrdenacao' => $this->camposQuery()->reject(
                fn (Campo $c) => $c->tipo === Campo::TIPO_REFERENCIA || $c->ehTabela()
            ),
        ]);
    }

    protected function campoCustoCandidatos(?int $moduloId)
    {
        if (! $moduloId) {
            return collect();
        }

        return Campo::where('modulo_id', $moduloId)->where('tipo', Campo::TIPO_NUMERO)->orderBy('ordem')->get();
    }

    protected function camposDadoCandidatos(?int $excetoId)
    {
        return Campo::whereIn(
            'modulo_id',
            $this->modulo->sistema->modulos()->where('papel', Modulo::PAPEL_FICHA)->pluck('id')
        )
            ->where('tipo', Campo::TIPO_DADO)
            ->when($excetoId, fn ($q) => $q->where('id', '!=', $excetoId))
            ->orderBy('nome')
            ->get();
    }
}
