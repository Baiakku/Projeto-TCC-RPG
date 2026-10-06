<?php

namespace App\Livewire\Jogador;

use App\Models\Campo;
use App\Models\Ficha;
use App\Models\FichaCampo;
use App\Models\Modulo;
use App\Models\ModuloConteudo;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Tela de edição de uma ficha -- toda dinâmica a partir dos módulos do
 * Sistema da ficha, igual o catálogo do Criador é dinâmico a partir dos
 * Campos de um Módulo. Dois blocos bem separados:
 *
 *  - módulos papel=ficha: campos que são atributos da PRÓPRIA ficha
 *    (ex: Força, Vida, CA) -- guardados em FichaCampo.
 *  - módulos papel=catalogo: itens que o jogador ESCOLHE (ex: classe,
 *    raça, magias, itens) -- guardados em FichaConteudo (pivot
 *    fichas_conteudos, com "level" opcional pra multiclasse/nível).
 *
 * Campo::MODO_FORMULA (ver App\Support\ResolvedorFormulaCampos) resolve o
 * gap de "nenhum valor calculado" pra campos numero -- travado, o campo é
 * sempre o valor calculado (nunca gravado em FichaCampo, ver
 * salvarAtributos()); destravado, o jogador continua digitando normalmente
 * e o valor calculado aparece só como sugestão.
 *
 * Campo::MODO_ORCAMENTO (sempre tipo=referencia+multiplo) reusa a MESMA
 * persistência de um campo referencia+multiplo comum -- a única diferença
 * é a validação extra em salvarAtributos() (soma o custo de cada item
 * escolhido, contra orcamento_maximo) e os dados extras que render() monta
 * pra tela mostrar custo por opção + total gasto (ver validarOrcamentos()/
 * calcularGastoOrcamento()). Progressão por nível continua gap, ver
 * docs/decisoes-estruturais.md.
 */
class FichaEditor extends Component
{
    use WithFileUploads;

    public Ficha $ficha;

    public string $nome = '';
    public bool $editandoNome = false;

    // mesmo padrão de App\Livewire\MesaVirtualBoard::$tokenEditImagem --
    // foto do personagem, independente de qualquer token que ele tenha
    // numa mesa (ver enviarImagemFicha()/docs/decisoes-estruturais.md).
    public $novaImagemFicha = null;

    // valoresCampos[campo_id] = valor atual do atributo (string/bool/array)
    public array $valoresCampos = [];

    // valoresAtuais[campo_id] = "atual" de um campo rastreia_atual (Campo::
    // rastreia_atual), separado do "máximo" que já mora em valoresCampos
    // (ou é calculado por fórmula) -- ver docs/decisoes-estruturais.md.
    public array $valoresAtuais = [];

    // controles do formulário de "adicionar item" por módulo de catálogo
    public array $novoConteudoId = []; // [modulo_id => modulo_conteudo_id escolhido]
    public array $novoNivel = [];      // [modulo_id => nível opcional]

    public function mount(Ficha $ficha): void
    {
        $this->autorizar($ficha);

        $this->ficha = $ficha;
        $this->nome = $ficha->nome;
        $this->carregarValoresCampos();
    }

    protected function autorizar(Ficha $ficha): void
    {
        abort_if($ficha->jogador_id !== Auth::user()->jogador?->id, 403);
    }

    protected function carregarValoresCampos(): void
    {
        $salvos = $this->ficha->campos()->get(['campo_id', 'valor', 'valor_atual'])->keyBy('campo_id');

        foreach ($this->modulosFicha() as $modulo) {
            foreach ($modulo->campos as $campo) {
                // Carrega o "atual" ANTES do continue de baixo -- um campo
                // fórmula+travada+rastreia_atual nunca tem "valor" (o
                // máximo é sempre recalculado ao vivo), mas ainda precisa
                // do atual carregado pra tela mostrar/editar.
                if ($campo->rastreia_atual) {
                    $this->valoresAtuais[$campo->id] = $salvos[$campo->id]->valor_atual ?? null;
                }

                // formula+travada nunca tem "valor" próprio em FichaCampo
                // (ver salvarAtributos()) -- o valor dele é sempre o
                // calculado ao vivo (ver valoresFormula(), usado em
                // render()), então nem faz sentido ter uma entrada aqui.
                if ($campo->ehFormula() && $campo->formula_travada) {
                    continue;
                }

                $bruto = $salvos[$campo->id]->valor ?? null;

                $this->valoresCampos[$campo->id] = match (true) {
                    $campo->tipo === Campo::TIPO_BOOLEANO => $bruto === '1',
                    $campo->tipo === Campo::TIPO_REFERENCIA && $campo->multiplo => $bruto ? (json_decode($bruto, true) ?: []) : [],
                    default => $bruto,
                };
            }
        }
    }

    /**
     * Resolve o valor de todo campo modo=formula dos módulos papel=ficha
     * desta ficha -- ver App\Models\Ficha::valoresFormula() pela mecânica
     * de verdade (fórmula pode referenciar outra fórmula, com detecção de
     * ciclo; uma fórmula quebrada em UM campo não afeta os outros). Passa
     * o buffer EM MEMÓRIA (ainda não salvo) explicitamente -- é o que
     * deixa a "sugestão calculada" atualizar ao vivo enquanto o jogador
     * digita, antes de salvar; MesaVirtualBoard (só leitura) usa a
     * sobrecarga sem argumento, que lê direto do banco.
     *
     * @return array{sugestoes: array<int, float>, erros: array<int, string>}
     */
    protected function valoresFormula(): array
    {
        $valoresBrutosPorNome = [];
        foreach ($this->modulosFicha()->flatMap(fn (Modulo $m) => $m->campos) as $campo) {
            $valoresBrutosPorNome[$campo->nome] = $this->valoresCampos[$campo->id] ?? null;
        }

        return $this->ficha->valoresFormula($valoresBrutosPorNome);
    }

    protected function modulosFicha()
    {
        return $this->ficha->modulosFicha();
    }

    protected function modulosCatalogo()
    {
        return $this->ficha->sistema->modulos()
            ->where('papel', Modulo::PAPEL_CATALOGO)
            ->where('ativo', true)
            ->where('visivel_para_jogador', true)
            ->with(['campos', 'ordenarConteudoPorCampo'])
            ->get();
    }

    // ── nome ─────────────────────────────────────────────────────────────────

    public function iniciarEdicaoNome(): void
    {
        $this->editandoNome = true;
    }

    public function salvarNome(): void
    {
        $validated = $this->validate(['nome' => ['required', 'string', 'min:2', 'max:100']]);

        $this->ficha->update(['nome' => $validated['nome']]);
        $this->editandoNome = false;
    }

    // ── foto do personagem ───────────────────────────────────────────────────

    public function enviarImagemFicha(): void
    {
        $this->validate(['novaImagemFicha' => 'required|image|max:5120']);

        // apaga a imagem antiga do disco pra não acumular arquivo órfão
        // toda vez que troca a foto -- mesmo cuidado de
        // MesaVirtualBoard::enviarImagemToken().
        if ($this->ficha->imagem) {
            Storage::disk('public')->delete($this->ficha->imagem);
        }

        $this->ficha->update(['imagem' => $this->novaImagemFicha->store('fichas-fotos', 'public')]);

        $this->novaImagemFicha = null;
    }

    public function removerImagemFicha(): void
    {
        if ($this->ficha->imagem) {
            Storage::disk('public')->delete($this->ficha->imagem);
            $this->ficha->update(['imagem' => null]);
        }
    }

    // ── atributos (módulos papel=ficha) ─────────────────────────────────────

    /**
     * Salva TODOS os atributos de uma vez -- mesmo padrão de
     * ConteudoController::montarDataJson, só que gravando em FichaCampo (1
     * linha por campo) em vez de um único data_json.
     */
    public function salvarAtributos(): void
    {
        $this->validarOrcamentos();

        foreach ($this->modulosFicha() as $modulo) {
            foreach ($modulo->campos as $campo) {
                // formula+travada nunca grava "valor" -- é sempre o valor
                // calculado, recomputado em render() a partir dos outros
                // campos. Se o campo tinha uma linha salva de antes de
                // virar fórmula travada, apaga -- EXCETO quando
                // rastreia_atual: aí a linha precisa continuar existindo
                // só pra guardar o "atual" (ver Ficha::persistirValorAtual()).
                if ($campo->ehFormula() && $campo->formula_travada) {
                    if (! $campo->rastreia_atual) {
                        FichaCampo::where('ficha_id', $this->ficha->id)->where('campo_id', $campo->id)->delete();
                    }
                    continue;
                }

                $bruto = $this->valoresCampos[$campo->id] ?? null;

                $valor = match ($campo->tipo) {
                    Campo::TIPO_BOOLEANO => $bruto ? '1' : '0',
                    Campo::TIPO_NUMERO   => ($bruto !== null && $bruto !== '') ? (string) (float) $bruto : null,
                    Campo::TIPO_REFERENCIA => $campo->multiplo
                        ? $this->serializarReferenciaMultipla($campo, (array) $bruto)
                        : (($bruto !== null && $bruto !== '') ? (string) (int) $bruto : null),
                    default => ($bruto !== null && $bruto !== '') ? (string) $bruto : null,
                };

                if ($valor === null) {
                    // rastreia_atual: nunca apaga a linha (perderia o
                    // "atual" rastreado) -- só limpa o "máximo" digitado.
                    // update() num where sem linha nenhuma é um no-op, não
                    // cria linha à toa.
                    if ($campo->rastreia_atual) {
                        FichaCampo::where('ficha_id', $this->ficha->id)->where('campo_id', $campo->id)->update(['valor' => '']);
                    } else {
                        FichaCampo::where('ficha_id', $this->ficha->id)->where('campo_id', $campo->id)->delete();
                    }
                    continue;
                }

                FichaCampo::updateOrCreate(
                    ['ficha_id' => $this->ficha->id, 'campo_id' => $campo->id],
                    ['valor' => $valor]
                );
            }
        }

        $this->dispatch('atributos-salvos');
    }

    /**
     * Formato salvo em FichaCampo.valor pra tipo=referencia+multiplo --
     * padrão (quantificavel=false): lista JSON de ids ([3,7,9]), igual
     * sempre foi. quantificavel=true: mapa JSON id => quantidade
     * ({"3":2,"7":1}) -- só entradas com quantidade > 0 persistem (zerar a
     * quantidade de um item remove ele do mapa, mesma filha de "campo
     * ficou vazio" do resto desta tela).
     */
    protected function serializarReferenciaMultipla(Campo $campo, array $bruto): ?string
    {
        if ($campo->quantificavel) {
            $mapa = [];
            foreach ($bruto as $itemId => $quantidade) {
                $itemId = (int) $itemId;
                $quantidade = (int) $quantidade;
                if ($itemId > 0 && $quantidade > 0) {
                    $mapa[$itemId] = $quantidade;
                }
            }

            return $mapa === [] ? null : json_encode($mapa, JSON_FORCE_OBJECT);
        }

        $ids = array_values(array_filter(array_map('intval', $bruto)));

        return $ids === [] ? null : json_encode($ids);
    }

    // ── Campo::rastreia_atual (valor atual vs. máximo) ──────────────────────

    /**
     * +delta/-delta no "atual" (ex: tomar dano, gastar um espaço de magia) --
     * persiste na hora, não espera "salvarAtributos". Ver Ficha::
     * ajustarValorAtual() pela mecânica de clamp/persistência.
     */
    public function ajustarAtual(int $campoId, float $delta): void
    {
        $campo = $this->campoRastreavel($campoId);

        $this->valoresAtuais[$campoId] = (string) $this->ficha->ajustarValorAtual($campo, $delta);
    }

    /**
     * Define um valor exato pro "atual" (o que está em $valoresAtuais[id],
     * já digitado no input) -- sem clamp, ver Ficha::definirValorAtual().
     */
    public function definirAtual(int $campoId): void
    {
        $campo = $this->campoRastreavel($campoId);
        $valor = (float) ($this->valoresAtuais[$campoId] ?? 0);

        $this->valoresAtuais[$campoId] = (string) $this->ficha->definirValorAtual($campo, $valor);
    }

    public function restaurarAtualParaMaximo(int $campoId): void
    {
        $campo = $this->campoRastreavel($campoId);

        $this->valoresAtuais[$campoId] = (string) $this->ficha->restaurarValorAtualParaMaximo($campo);
    }

    /**
     * Nunca confia num campo_id solto vindo do cliente -- resolve pelo
     * escopo de módulos papel=ficha da PRÓPRIA ficha, e exige
     * rastreia_atual=true (as três ações acima só fazem sentido nele).
     */
    protected function campoRastreavel(int $campoId): Campo
    {
        $campo = $this->modulosFicha()->flatMap(fn (Modulo $m) => $m->campos)->firstWhere('id', $campoId);

        abort_if(! $campo || ! $campo->rastreia_atual, 422);

        return $campo;
    }

    /**
     * Trava de verdade do orçamento -- a tela já ajuda a não deixar passar
     * do limite (ver render()/orcamentoInfoPorCampo), mas isso é só UX;
     * quem garante que ninguém salva acima do combinado é aqui, no
     * servidor. Roda ANTES de qualquer gravação em salvarAtributos() --
     * se algum campo orçamento estourou, nada é salvo (nem os outros
     * atributos que não têm nada a ver com isso), o jogador corrige a
     * seleção e tenta salvar de novo.
     */
    protected function validarOrcamentos(): void
    {
        $erros = [];

        foreach ($this->modulosFicha() as $modulo) {
            foreach ($modulo->campos as $campo) {
                if (! $campo->ehOrcamento()) {
                    continue;
                }

                $selecionados = (array) ($this->valoresCampos[$campo->id] ?? []);
                $gasto = $this->calcularGastoOrcamento($campo, $selecionados);

                if ($gasto > $campo->orcamento_maximo) {
                    $erros["valoresCampos.{$campo->id}"] = "\"{$campo->nome}\": você gastou {$gasto} de {$campo->orcamento_maximo} pontos -- desmarque algo antes de salvar.";
                }
            }
        }

        if ($erros !== []) {
            throw \Illuminate\Validation\ValidationException::withMessages($erros);
        }
    }

    /**
     * @param  array<int, mixed>  $itemIds  ids de ModuloConteudo escolhidos
     */
    protected function calcularGastoOrcamento(Campo $campo, array $itemIds): float
    {
        if ($itemIds === [] || ! $campo->orcamento_campo_custo_id) {
            return 0.0;
        }

        return (float) ModuloConteudo::whereIn('id', $itemIds)
            ->pluck('data_json')
            ->sum(fn ($dataJson) => (float) ($dataJson[$campo->orcamento_campo_custo_id] ?? 0));
    }

    // ── conteúdos escolhidos (módulos papel=catalogo) ───────────────────────

    /**
     * PÚBLICO sempre; CAMPANHA também, quando esta ficha estiver vinculada a
     * alguma campanha (`Ficha::campanhas()`, via `campanha_jogadores.
     * ficha_id`) -- só assim o jogador tem contexto pra "ver" aquele
     * conteúdo. `visibilidade=campanha` não é escopado por uma campanha
     * ESPECÍFICA no schema (não existe `modulo_conteudos.campanha_id`,
     * confirmado na migration) -- é "visível a qualquer campanha rodando
     * este sistema", mesma leitura que `MesaVirtualBoard::
     * conteudosDisponiveis()` já faz pro mestre. `privado` nunca aparece
     * aqui -- é exclusivo do Criador/Mestre. Ver docs/decisoes-estruturais.md.
     */
    protected function visibilidadesPermitidas(): array
    {
        return $this->ficha->campanhas()->exists()
            ? [ModuloConteudo::VISIBILIDADE_PUBLICO, ModuloConteudo::VISIBILIDADE_CAMPANHA]
            : [ModuloConteudo::VISIBILIDADE_PUBLICO];
    }

    public function adicionarConteudo(int $moduloId): void
    {
        $conteudoId = $this->novoConteudoId[$moduloId] ?? null;

        if (! $conteudoId) {
            return;
        }

        $modulo = $this->ficha->sistema->modulos()->where('papel', Modulo::PAPEL_CATALOGO)->findOrFail($moduloId);
        $conteudo = $modulo->conteudos()->whereIn('visibilidade', $this->visibilidadesPermitidas())->findOrFail($conteudoId);

        // "escolha única" (ex: Raça, Antecedente) -- a tela já esconde o
        // seletor quando já tem 1 item deste módulo (ver ficha-editor.
        // blade.php), mas quem garante de verdade é aqui: sem isso, um
        // wire:click reenviado (ou devtools) ainda conseguiria acumular
        // mais de um item num módulo marcado como único.
        if ($modulo->selecao_unica && $this->ficha->conteudos()->where('modulo_id', $modulo->id)->exists()) {
            return;
        }

        if (! $this->ficha->conteudos()->where('modulo_conteudo_id', $conteudo->id)->exists()) {
            $faltando = $conteudo->prerequisitosNaoAtendidosPor($this->ficha);

            if ($faltando->isNotEmpty()) {
                $lista = $faltando->map(fn ($p) => $p->descricaoFormatada())->implode(', ');
                $this->addError("novoConteudoId.{$moduloId}", "Pré-requisito não atendido: {$lista}.");

                return;
            }

            $nivel = $this->novoNivel[$moduloId] ?? null;

            $this->ficha->conteudos()->attach($conteudo->id, [
                'level' => ($nivel !== null && $nivel !== '') ? (int) $nivel : null,
            ]);
        }

        unset($this->novoConteudoId[$moduloId], $this->novoNivel[$moduloId]);
    }

    public function removerConteudo(int $conteudoId): void
    {
        $this->ficha->conteudos()->detach($conteudoId);
    }

    public function atualizarNivel(int $conteudoId, $nivel): void
    {
        $this->ficha->conteudos()->updateExistingPivot($conteudoId, [
            'level' => ($nivel !== null && $nivel !== '') ? (int) $nivel : null,
        ]);
    }

    public function render()
    {
        $modulosFicha = $this->modulosFicha();
        $modulosCatalogo = $this->modulosCatalogo();

        // with('modulo.campos') -- o próprio módulo.campos é reaproveitado
        // pela view (@include('criador.conteudos.campo-valor', ...), mesma
        // partial "somente leitura" que a tela do Criador já usa) pra
        // montar o painel de "ver tudo" de cada conteúdo escolhido, sem
        // virar N+1 (ver ficha-editor.blade.php). 'modulo.ordenarConteudoPorCampo'
        // -- ver Modulo::ordenarConteudos(), chamado logo abaixo depois de
        // agrupar (não dá pra ordenar antes: cada grupo pode usar um campo
        // diferente pra ordenar, e o valor mora em data_json, não numa
        // coluna que o SQL enxergue).
        $fichaConteudosPorModulo = $this->ficha->conteudos()
            ->with(['modulo.campos', 'modulo.ordenarConteudoPorCampo'])
            ->get()
            ->groupBy('modulo_id')
            ->map(fn ($grupo) => $grupo->first()->modulo->ordenarConteudos($grupo));
        $visibilidadesPermitidas = $this->visibilidadesPermitidas();

        $conteudosDisponiveisPorModulo = [];
        foreach ($modulosCatalogo as $modulo) {
            $jaEscolhidosIds = ($fichaConteudosPorModulo[$modulo->id] ?? collect())->pluck('id');

            // agrupado em seções (ex: "Nivel: 1", "Nivel: 2") quando o
            // módulo tem um campo de ordenação configurado -- ver
            // Modulo::agruparConteudosEmSecoes() e o <select> em
            // ficha-editor.blade.php.
            $conteudosDisponiveisPorModulo[$modulo->id] = $modulo->agruparConteudosEmSecoes(
                $modulo->conteudos()
                    ->whereIn('visibilidade', $visibilidadesPermitidas)
                    ->whereNotIn('id', $jaEscolhidosIds)
                    ->get(['id', 'nome', 'data_json'])
            );
        }

        // opções pra campo tipo "referencia" que apareça como atributo da
        // própria ficha (raro, mas o tipo é genérico -- ex: "Divindade").
        // Busca "data_json" junto (não só id/nome) porque modo=orcamento
        // precisa do custo de cada item, que mora lá -- ver o bloco logo
        // abaixo.
        $opcoesReferenciaPorCampo = [];
        $orcamentoInfoPorCampo = [];
        foreach ($modulosFicha as $modulo) {
            foreach ($modulo->campos as $campo) {
                if ($campo->tipo === Campo::TIPO_REFERENCIA && $campo->referencia_modulo_id) {
                    $opcoes = ModuloConteudo::where('modulo_id', $campo->referencia_modulo_id)
                        ->whereIn('visibilidade', $visibilidadesPermitidas)
                        ->orderBy('nome')
                        ->get(['id', 'nome', 'data_json']);

                    $opcoesReferenciaPorCampo[$campo->id] = $opcoes;

                    if ($campo->ehOrcamento()) {
                        $selecionados = (array) ($this->valoresCampos[$campo->id] ?? []);

                        $orcamentoInfoPorCampo[$campo->id] = [
                            'custosPorItem' => $opcoes->mapWithKeys(
                                fn (ModuloConteudo $item) => [$item->id => (float) ($item->data_json[$campo->orcamento_campo_custo_id] ?? 0)]
                            ),
                            'gasto' => $this->calcularGastoOrcamento($campo, $selecionados),
                            'maximo' => $campo->orcamento_maximo,
                        ];
                    }
                }
            }
        }

        $formula = $this->valoresFormula();

        return view('livewire.jogador.ficha-editor', [
            'modulosFicha' => $modulosFicha,
            'modulosCatalogo' => $modulosCatalogo,
            'fichaConteudosPorModulo' => $fichaConteudosPorModulo,
            'conteudosDisponiveisPorModulo' => $conteudosDisponiveisPorModulo,
            'opcoesReferenciaPorCampo' => $opcoesReferenciaPorCampo,
            'orcamentoInfoPorCampo' => $orcamentoInfoPorCampo,
            'valoresFormulaCalculados' => $formula['sugestoes'],
            'errosFormula' => $formula['erros'],
        ]);
    }
}
