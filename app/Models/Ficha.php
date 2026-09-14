<?php

namespace App\Models;

use App\Support\FormulaCampo;
use App\Support\ResolvedorFormulaCampos;
use App\Support\TabelaPorNivel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Ficha extends Model
{
    use HasFactory;

    protected $table = 'fichas';

    protected $fillable = [
        'jogador_id',
        'sistema_id',
        'nome',
    ];

    public function jogador()
    {
        return $this->belongsTo(Jogador::class, 'jogador_id');
    }

    public function sistema()
    {
        return $this->belongsTo(Sistema::class, 'sistema_id');
    }

    public function campos()
    {
        return $this->hasMany(FichaCampo::class, 'ficha_id');
    }

    public function conteudos()
    {
        return $this->belongsToMany(ModuloConteudo::class, 'fichas_conteudos')
            ->withPivot('level', 'extra_data_json');
    }

    public function campanhas()
    {
        return $this->belongsToMany(Campanha::class, 'campanha_jogadores', 'ficha_id', 'campanha_id')
            ->withPivot('id', 'jogador_id');
    }

    public function participacoes()
    {
        return $this->hasMany(CampanhaJogador::class, 'ficha_id');
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /**
     * Pega a "classe" atual da ficha procurando, entre os conteúdos
     * escolhidos, o que pertence a um módulo identificado como classe
     * (Modulo::ehClasse() -- papel_catalogo=classe explícito, ou, sem
     * marcação, a convenção antiga de nome "classes"). Usa a coleção já
     * carregada em memória (em vez de rodar outra query) -- por isso é
     * importante ter feito ->with('conteudos.modulo') antes de chamar.
     */
    public function classeAtual(): ?ModuloConteudo
    {
        return $this->conteudos->first(fn (ModuloConteudo $c) => $c->modulo->ehClasse());
    }

    public function racaAtual(): ?ModuloConteudo
    {
        return $this->conteudos->first(fn (ModuloConteudo $c) => $c->modulo->ehRaca());
    }

    /**
     * Nível TOTAL do personagem -- soma o pivot "level" (fichas_conteudos.level)
     * de TODAS as classes escolhidas, não só a primeira (classeAtual() pega só
     * uma, por isso não dá pra reusar aqui: um Guerreiro 3 / Mago 2 precisa
     * somar 5, não travar em 3). Sem nenhuma classe escolhida, mantém o
     * default de 1 (personagem recém-criado ainda "existe" no nível 1).
     */
    public function nivel(): int
    {
        $classes = $this->conteudos->filter(fn (ModuloConteudo $c) => $c->modulo->ehClasse());

        if ($classes->isEmpty()) {
            return 1;
        }

        return (int) $classes->sum(fn (ModuloConteudo $c) => $c->pivot->level ?? 1);
    }

    // ── Módulos/fórmula (compartilhado entre FichaEditor e MesaVirtualBoard) ───

    /**
     * Módulos papel=ficha ativos do sistema desta ficha, com os campos já
     * carregados -- extraído de App\Livewire\jogador\FichaEditor pra poder
     * ser reusado também por App\Livewire\MesaVirtualBoard (token
     * "personagem", ver docs/decisoes-estruturais.md).
     */
    public function modulosFicha()
    {
        return $this->sistema->modulos()
            ->where('papel', Modulo::PAPEL_FICHA)
            ->where('ativo', true)
            ->with('campos')
            ->orderBy('nome')
            ->get();
    }

    /**
     * Resolve todo campo modo=formula dos módulos papel=ficha desta ficha
     * (ver App\Support\ResolvedorFormulaCampos). $valoresBrutosPorNome é
     * opcional: quando omitido, lê os valores JÁ SALVOS em FichaCampo
     * (uso de MesaVirtualBoard, só leitura); FichaEditor passa o buffer EM
     * MEMÓRIA (ainda não salvo) explicitamente, pra sugestão calculada
     * atualizar ao vivo enquanto o jogador digita, antes de salvar.
     *
     * @return array{sugestoes: array<int, float>, erros: array<int, string>}
     */
    public function valoresFormula(?array $valoresBrutosPorNome = null): array
    {
        $todosCampos = $this->modulosFicha()->flatMap(fn (Modulo $m) => $m->campos);

        if ($valoresBrutosPorNome === null) {
            $this->loadMissing('campos');
            $porCampoId = $this->campos->keyBy('campo_id');

            $valoresBrutosPorNome = [];
            foreach ($todosCampos as $campo) {
                $valoresBrutosPorNome[$campo->nome] = $porCampoId[$campo->id]->valor ?? null;
            }
        }

        $this->loadMissing('conteudos.modulo.campos');

        // 'nivel' é atribuído POR ÚLTIMO -- sempre vence, mesmo no caso
        // raro de um Criador nomear um campo de um jeito que também
        // normalize pra "nivel" (ver variaveisDeConteudosEscolhidos()).
        return ResolvedorFormulaCampos::resolver($todosCampos, $valoresBrutosPorNome, [
            ...$this->variaveisDeConteudosEscolhidos(),
            'nivel' => (float) $this->nivel(),
        ]);
    }

    /**
     * Resolve o valor de todo campo tipo=numero/booleano dos conteúdos
     * escolhidos (ex: "Bônus de Força" de uma raça, "PV Base" de uma
     * classe, "Espaços de Magia Nível 1" via modo=tabela) -- expõe cada
     * um sob o nome normalizado do Campo, pra uma fórmula da ficha poder
     * referenciar. modo=tabela é resolvido pelo nível DESSE conteúdo
     * (pivot->level -- o próprio nível da classe, pra multiclasse; sem
     * nível próprio, ex. uma raça, usa o nível TOTAL da ficha); qualquer
     * outro modo (livre, ou formula -- já calculado e gravado em
     * data_json desde ConteudoController::montarDataJson(), nunca
     * recalculado ao vivo pro item de catálogo) é lido como valor bruto
     * direto. Ver App\Support\TabelaPorNivel e docs/decisoes-estruturais.md.
     *
     * Fase 1: agrega por campo_id -- o MESMO Campo, preenchido por mais
     * de um conteúdo escolhido (multiclasse: dois conteúdos do módulo
     * "Classes" com o mesmo Campo, cada um no seu próprio nível).
     * tipo=numero SOMA; tipo=booleano faz OR (min(1.0, max(...)), nunca
     * soma) -- ResolvedorFormulaCampos::valorBruto() garante que um
     * booleano resolvido numa fórmula é sempre exatamente 0.0 ou 1.0
     * (esse projeto já trata "booleano como multiplicador", ex.
     * `bonus * treinado`, como idioma de primeira classe -- somar dois
     * conteúdos booleanos pra 2.0 quebraria esse idioma silenciosamente).
     *
     * Fase 2: agrupa por nome normalizado -- só combina quando é
     * literalmente o MESMO Campo (mesmo campo_id). Dois Campos
     * DIFERENTES que só coincidem de nome (ex: "Bônus" no módulo Classes
     * E "Bônus" no módulo Talentos) NÃO são somados -- ficam de fora do
     * mapa, e uma fórmula que referenciar esse nome cai no erro normal de
     * "campo desconhecido" em vez de um valor calculado por coincidência.
     * Mesmo espírito de ambiguidade já aplicado a Campo de verdade em
     * ResolvedorFormulaCampos.
     *
     * @return array<string, float>
     */
    protected function variaveisDeConteudosEscolhidos(): array
    {
        $porCampoId = [];

        foreach ($this->conteudos as $conteudo) {
            $nivelBusca = $conteudo->pivot->level ?? $this->nivel();

            foreach ($conteudo->modulo->campos as $campo) {
                if (! in_array($campo->tipo, [Campo::TIPO_NUMERO, Campo::TIPO_BOOLEANO], true)) {
                    continue;
                }

                if ($campo->ehTabela()) {
                    $valor = TabelaPorNivel::valorNoNivel($conteudo->data_json[$campo->id] ?? [], (int) $nivelBusca);
                } else {
                    $bruto = $conteudo->data_json[$campo->id] ?? null;
                    $valor = $campo->tipo === Campo::TIPO_BOOLEANO
                        ? ($bruto === true ? 1.0 : 0.0)
                        : (is_numeric($bruto) ? (float) $bruto : 0.0);
                }

                $porCampoId[$campo->id] ??= ['nome' => $campo->nome, 'tipo' => $campo->tipo, 'total' => 0.0];
                $porCampoId[$campo->id]['total'] = $campo->tipo === Campo::TIPO_BOOLEANO
                    ? min(1.0, max($porCampoId[$campo->id]['total'], $valor))
                    : $porCampoId[$campo->id]['total'] + $valor;
            }
        }

        $porSlug = [];
        $ambiguos = [];

        foreach ($porCampoId as $campoId => $info) {
            $slug = FormulaCampo::normalizarNome($info['nome']);

            if (array_key_exists($slug, $porSlug) && $porSlug[$slug]['campo_id'] !== $campoId) {
                $ambiguos[$slug] = true;
                continue;
            }

            $porSlug[$slug] = ['campo_id' => $campoId, 'total' => $info['total']];
        }

        return collect($porSlug)
            ->reject(fn ($info, $slug) => isset($ambiguos[$slug]))
            ->map(fn ($info) => $info['total'])
            ->all();
    }

    // ── Campo::rastreia_atual (valor atual vs. máximo) ──────────────────────────

    /**
     * O valor "máximo" efetivo de QUALQUER campo tipo=numero -- fórmula
     * travada calculada ao vivo, ou o valor bruto (digitado/fórmula
     * destravada) salvo em FichaCampo.valor. Null quando não há nada
     * calculável ainda (ex: fórmula quebrada, ou campo nunca preenchido).
     * Público -- usado por App\Livewire\jogador\FichaEditor (rastreia_atual)
     * e por App\Livewire\MesaVirtualBoard (painel do token "personagem" e
     * a rolagem de um valor calculado, ver docs/decisoes-estruturais.md).
     *
     * $formula opcional -- quem já tem o resultado de valoresFormula() à
     * mão (ex: MesaVirtualBoard::render(), calculando esse valor pra
     * TODO campo numero de uma vez) passa aqui pra evitar recalcular a
     * fórmula inteira (modulosFicha() + ResolvedorFormulaCampos::resolver())
     * uma vez POR CAMPO -- um chamador de campo único (as ações de
     * rastreia_atual, rolarValorFichaToken) pode simplesmente omitir.
     */
    public function maximoEfetivo(Campo $campo, ?array $formula = null): ?float
    {
        if ($campo->ehFormula() && $campo->formula_travada) {
            $formula ??= $this->valoresFormula();

            return $formula['sugestoes'][$campo->id] ?? null;
        }

        $bruto = $this->valorBrutoCampo($campo);

        return is_numeric($bruto) ? (float) $bruto : null;
    }

    /**
     * Valor bruto (string) salvo em FichaCampo.valor pra este campo, sem
     * nenhuma coerção -- extraído de maximoEfetivo() pra também servir
     * Campo::TIPO_DADO (ex: "1d8+3"), que não é numérico e não devia
     * passar pelo is_numeric()+float cast de maximoEfetivo(). Ver
     * MesaVirtualBoard::rolarValorFichaToken() e docs/decisoes-estruturais.md.
     */
    public function valorBrutoCampo(Campo $campo): ?string
    {
        $this->loadMissing('campos');

        return $this->campos->firstWhere('campo_id', $campo->id)?->valor;
    }

    /**
     * Valor resolvido de um "atributo" pelo NOME (normalizado) -- usado só
     * por ModuloConteudoPrerequisito tipo=atributo, que guarda o nome como
     * string livre (não um campo_id), do mesmo jeito que uma fórmula
     * referencia campo por nome. Reimplementação LOCAL da mesma prioridade
     * que ResolvedorFormulaCampos usa (Campo real vence variável embutida;
     * nome ambíguo entre dois Campos nunca resolve) -- mesmo padrão que
     * variaveisDeConteudosEscolhidos() já usa (agrupamento próprio, não
     * reusa o agrupamento PRIVADO de ResolvedorFormulaCampos, que o próprio
     * docblock da classe marca como "uso interno, nunca exposto fora").
     * Null quando o nome não resolve pra nada -- pré-requisito que
     * referencia isso NUNCA é considerado atendido (gate fechado por
     * padrão, nunca aberto por engano -- ver
     * ModuloConteudo::prerequisitosNaoAtendidosPor()).
     */
    public function valorAtributoPorNome(string $nome): ?float
    {
        $slug = FormulaCampo::normalizarNome($nome);

        $porSlug = [];
        $ambiguos = [];

        foreach ($this->modulosFicha()->flatMap(fn (Modulo $m) => $m->campos) as $campo) {
            if (! in_array($campo->tipo, [Campo::TIPO_NUMERO, Campo::TIPO_BOOLEANO], true) || $campo->ehTabela()) {
                continue;
            }

            $s = FormulaCampo::normalizarNome($campo->nome);

            if (array_key_exists($s, $porSlug)) {
                $ambiguos[$s] = true;
            }

            $porSlug[$s] = $campo;
        }

        if (isset($ambiguos[$slug])) {
            return null;
        }

        if (isset($porSlug[$slug])) {
            return $this->maximoEfetivo($porSlug[$slug]);
        }

        $variaveisEspeciais = [...$this->variaveisDeConteudosEscolhidos(), 'nivel' => (float) $this->nivel()];

        return array_key_exists($slug, $variaveisEspeciais) ? (float) $variaveisEspeciais[$slug] : null;
    }

    /**
     * Grava valor_atual, criando a linha FichaCampo se ainda não existir --
     * necessário pra campo fórmula+travada+rastreia_atual, que nunca tem
     * uma linha própria por causa de 'valor' (o "máximo"). O placeholder
     * '' em 'valor' nesse caso nunca é lido (ver FichaEditor::
     * carregarValoresCampos()) -- só existe porque a coluna é NOT NULL e
     * este projeto não tem doctrine/dbal pra torná-la nullable.
     */
    protected function persistirValorAtual(Campo $campo, float $novoValor): void
    {
        $linha = $this->campos()->firstOrNew(['campo_id' => $campo->id]);

        if (! $linha->exists) {
            $linha->valor = '';
        }

        $linha->valor_atual = (string) $novoValor;
        $linha->save();

        $this->unsetRelation('campos');
    }

    /**
     * Soma/subtrai do atual, sempre travado entre 0 e o máximo efetivo (sem
     * máximo calculável, só trava embaixo em 0 -- não há teto pra respeitar).
     */
    public function ajustarValorAtual(Campo $campo, float $delta): float
    {
        $this->loadMissing('campos');

        $atual = $this->campos->firstWhere('campo_id', $campo->id)?->valor_atual;
        $atual = is_numeric($atual) ? (float) $atual : ($this->maximoEfetivo($campo) ?? 0.0);
        $maximo = $this->maximoEfetivo($campo);

        $novo = max(0.0, $maximo !== null ? min($atual + $delta, $maximo) : $atual + $delta);

        $this->persistirValorAtual($campo, $novo);

        return $novo;
    }

    /**
     * Define um valor exato pro atual, sem clamp -- escolha explícita do
     * usuário sempre vence, mesma filosofia de fórmula destravada (a
     * sugestão nunca é forçada por cima do que a pessoa escreveu).
     */
    public function definirValorAtual(Campo $campo, float $valor): float
    {
        $this->persistirValorAtual($campo, $valor);

        return $valor;
    }

    public function restaurarValorAtualParaMaximo(Campo $campo): float
    {
        $maximo = $this->maximoEfetivo($campo) ?? 0.0;

        $this->persistirValorAtual($campo, $maximo);

        return $maximo;
    }
}
