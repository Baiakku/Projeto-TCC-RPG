<?php

namespace App\Http\Controllers\Criador;

use App\Http\Controllers\Controller;
use App\Models\Modulo;
use App\Models\ModuloConteudo;
use App\Models\Sistema;
use App\Support\ResolvedorFormulaCampos;
use App\Support\TabelaPorNivel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ConteudoController extends Controller
{
    // Visão global: catálogo de TODOS os itens de TODOS os módulos/sistemas
    // do criador, diferente de index() que é escopado a 1 módulo só.
    public function todos()
    {
        return view('criador.conteudos.todos');
    }

    public function index(Sistema $sistema, Modulo $modulo)
    {
        $this->autorizar($sistema, $modulo);

        return view('criador.conteudos.index', compact('sistema', 'modulo'));
    }

    public function create(Sistema $sistema, Modulo $modulo)
    {
        $this->autorizar($sistema, $modulo);

        return view('criador.conteudos.create', [
            'sistema'                  => $sistema,
            'modulo'                   => $modulo,
            'campos'                   => $modulo->campos()->orderBy('ordem')->get(),
            'prerequisitosDisponiveis' => $this->prerequisitosDisponiveis($sistema),
            'prerequisitosIniciais'    => collect(),
        ]);
    }

    public function store(Request $request, Sistema $sistema, Modulo $modulo)
    {
        $this->autorizar($sistema, $modulo);

        $validated = $request->validate([
            'nome'         => ['required', 'string', 'min:2', 'max:150'],
            'descricao'    => ['nullable', 'string', 'max:2000'],
            'visibilidade' => ['required', 'in:privado,campanha,publico'],
            ...$this->regrasPrerequisitos($sistema),
        ], [
            'nome.required' => 'O nome é obrigatório.',
            'nome.min'      => 'O nome deve ter pelo menos 2 caracteres.',
        ]);

        $conteudo = $modulo->conteudos()->create([
            'criador_id'   => Auth::user()->criador->id,
            'nome'         => $validated['nome'],
            'descricao'    => $validated['descricao'] ?? null,
            'visibilidade' => $validated['visibilidade'],
            'data_json'    => $this->montarDataJson($modulo, $request->input('campos', [])),
        ]);

        $this->salvarPrerequisitos($conteudo, $validated['prerequisitos'] ?? []);

        return redirect()
            ->route('criador.sistemas.modulos.conteudos.show', [$sistema, $modulo, $conteudo])
            ->with('success', "\"{$conteudo->nome}\" criado com sucesso!");
    }

    public function show(Sistema $sistema, Modulo $modulo, ModuloConteudo $conteudo)
    {
        $this->autorizar($sistema, $modulo);
        $this->autorizarConteudo($modulo, $conteudo);

        $conteudo->load(['criador.user:id,name', 'prerequisitos.itemPrerequisito:id,nome']);

        return view('criador.conteudos.show', [
            'sistema'  => $sistema,
            'modulo'   => $modulo,
            'conteudo' => $conteudo,
            'campos'   => $modulo->campos()->orderBy('ordem')->get(),
        ]);
    }

    public function edit(Sistema $sistema, Modulo $modulo, ModuloConteudo $conteudo)
    {
        $this->autorizar($sistema, $modulo);
        $this->autorizarConteudo($modulo, $conteudo);

        return view('criador.conteudos.edit', [
            'sistema'                  => $sistema,
            'modulo'                   => $modulo,
            'conteudo'                 => $conteudo,
            'campos'                   => $modulo->campos()->orderBy('ordem')->get(),
            'prerequisitosDisponiveis' => $this->prerequisitosDisponiveis($sistema, $conteudo),
            'prerequisitosIniciais'    => $conteudo->prerequisitos,
        ]);
    }

    public function update(Request $request, Sistema $sistema, Modulo $modulo, ModuloConteudo $conteudo)
    {
        $this->autorizar($sistema, $modulo);
        $this->autorizarConteudo($modulo, $conteudo);

        $validated = $request->validate([
            'nome'         => ['required', 'string', 'min:2', 'max:150'],
            'descricao'    => ['nullable', 'string', 'max:2000'],
            'visibilidade' => ['required', 'in:privado,campanha,publico'],
            ...$this->regrasPrerequisitos($sistema, $conteudo),
        ]);

        $conteudo->update([
            'nome'         => $validated['nome'],
            'descricao'    => $validated['descricao'] ?? null,
            'visibilidade' => $validated['visibilidade'],
            'data_json'    => $this->montarDataJson($modulo, $request->input('campos', [])),
        ]);

        $this->salvarPrerequisitos($conteudo, $validated['prerequisitos'] ?? []);

        return redirect()
            ->route('criador.sistemas.modulos.conteudos.show', [$sistema, $modulo, $conteudo])
            ->with('success', 'Atualizado com sucesso!');
    }

    public function destroy(Sistema $sistema, Modulo $modulo, ModuloConteudo $conteudo)
    {
        $this->autorizar($sistema, $modulo);
        $this->autorizarConteudo($modulo, $conteudo);

        // se outro conteúdo usa este como pré-requisito (tipo "item"), a FK é restrictOnDelete
        if ($conteudo->usadoComoPrerequisitoEm()->exists()) {
            return back()->with('erro', 'Não é possível excluir: outro conteúdo tem este como pré-requisito.');
        }

        $nome = $conteudo->nome;
        $conteudo->delete();

        return redirect()
            ->route('criador.sistemas.modulos.conteudos.index', [$sistema, $modulo])
            ->with('success', "\"{$nome}\" excluído.");
    }

    /**
     * Monta o data_json a partir dos valores enviados pelos campos dinâmicos,
     * usando o ID do Campo como chave (não o nome) -- assim, se você renomear
     * um campo depois, os dados já salvos continuam ligados a ele corretamente.
     *
     * Campo modo=formula é tratado à parte (ver calcularCamposFormula()):
     * item de catálogo NUNCA tem um "jogador" preenchendo esse campo à mão
     * (diferente da ficha, que tem a opção de destravar) -- o valor
     * enviado no POST pra um campo desses, se houver, é ignorado, e o
     * resultado é calculado E GRAVADO aqui, uma vez, no momento de salvar
     * -- não recalculado a cada vez que alguém vê o item no catálogo (ver
     * docs/decisoes-estruturais.md pela assimetria com a ficha, que
     * calcula ao vivo).
     */
    private function montarDataJson(Modulo $modulo, array $valoresCampos): array
    {
        $resultado = [];

        foreach ($modulo->campos as $campo) {
            if ($campo->ehFormula()) {
                continue;
            }

            $valor = $valoresCampos[$campo->id] ?? null;

            // Tem que rodar ANTES do match($campo->tipo) -- senão o texto
            // bruto "1:2, 3:3" cai no branch 'numero' => (float) $valor,
            // que o PHP converte pra 1.0 sem erro nenhum, corrompendo a
            // tabela silenciosamente.
            if ($campo->ehTabela()) {
                try {
                    $resultado[$campo->id] = TabelaPorNivel::parse((string) ($valor ?? ''));
                } catch (\InvalidArgumentException $e) {
                    throw ValidationException::withMessages([
                        'campos' => 'Tabela por nível inválida: '.$e->getMessage(),
                    ]);
                }

                continue;
            }

            $resultado[$campo->id] = match ($campo->tipo) {
                'booleano' => (bool) $valor,
                'numero'   => ($valor !== null && $valor !== '') ? (float) $valor : null,
                // referência: guarda id(s) de ModuloConteudo de outro módulo,
                // nunca texto -- $multiplo decide se é 1 id ou uma lista deles.
                'referencia' => $campo->multiplo
                    ? array_values(array_filter(array_map('intval', (array) $valor)))
                    : (($valor !== null && $valor !== '') ? (int) $valor : null),
                default    => $valor !== null ? (string) $valor : null,
            };
        }

        // "+" (união), NUNCA array_merge() -- as chaves aqui são o id
        // (inteiro) do Campo, e array_merge() REINDEXA chaves numéricas em
        // vez de preservá-las, embaralhando qual valor pertence a qual
        // campo. "+" mantém a chave de $resultado quando ela já existe, e
        // só ACRESCENTA as chaves novas de calcularCamposFormula() -- como
        // os dois nunca têm o mesmo campo (um é "não-fórmula", o outro é
        // só "fórmula"), dá exatamente a junção esperada.
        return $resultado + $this->calcularCamposFormula($modulo, $valoresCampos);
    }

    /**
     * @return array<int, float> campo_id => valor calculado, só pros
     *         campos modo=formula deste módulo
     *
     * @throws ValidationException se alguma fórmula falhar ao calcular --
     *         salvar o item com um valor errado (ou null) silenciosamente
     *         seria pior que recusar o salvamento com uma mensagem clara.
     */
    private function calcularCamposFormula(Modulo $modulo, array $valoresCampos): array
    {
        $valoresBrutosPorNome = [];
        foreach ($modulo->campos as $campo) {
            $valoresBrutosPorNome[$campo->nome] = $valoresCampos[$campo->id] ?? null;
        }

        $formula = ResolvedorFormulaCampos::resolver($modulo->campos, $valoresBrutosPorNome);

        if ($formula['erros'] !== []) {
            throw ValidationException::withMessages([
                'campos' => 'Erro numa fórmula: '.reset($formula['erros']),
            ]);
        }

        $resultado = [];
        foreach ($modulo->campos as $campo) {
            if ($campo->ehFormula()) {
                $resultado[$campo->id] = $formula['sugestoes'][$campo->id] ?? null;
            }
        }

        return $resultado;
    }

    /**
     * Regras de validação pra lista de pré-requisitos (array de linhas, cada
     * uma com um "tipo" que muda quais dos outros campos são obrigatórios).
     * $conteudoAtual só existe em update() -- usado pra impedir um item de
     * ter ele mesmo como pré-requisito do tipo "item".
     *
     * "Item do catálogo" pode vir de QUALQUER módulo catálogo do MESMO
     * sistema (não só do módulo do item sendo criado/editado -- ex: uma
     * Habilidade exigir uma Ramificação, que vive em outro módulo) --
     * ver prerequisitosDisponiveis(). A regra `exists` sozinha aceitaria
     * qualquer id de modulo_conteudos, de qualquer sistema/criador; o
     * `Rule::exists(...)->where(...)` trava isso ao mesmo sistema.
     */
    private function regrasPrerequisitos(Sistema $sistema, ?ModuloConteudo $conteudoAtual = null): array
    {
        $idsModulosCatalogoDoSistema = $sistema->modulos()->where('papel', Modulo::PAPEL_CATALOGO)->pluck('id');

        return [
            'prerequisitos'                             => ['nullable', 'array'],
            'prerequisitos.*.tipo'                       => ['required', 'in:texto,item,atributo'],
            'prerequisitos.*.texto'                       => ['nullable', 'string', 'max:150', 'required_if:prerequisitos.*.tipo,texto'],
            'prerequisitos.*.atributo'                    => ['nullable', 'string', 'max:60', 'required_if:prerequisitos.*.tipo,atributo'],
            'prerequisitos.*.valor_minimo'                => ['nullable', 'integer', 'required_if:prerequisitos.*.tipo,atributo'],
            'prerequisitos.*.prerequisito_conteudo_id'    => [
                'nullable',
                Rule::exists('modulo_conteudos', 'id')->whereIn('modulo_id', $idsModulosCatalogoDoSistema),
                'required_if:prerequisitos.*.tipo,item',
                function ($attr, $value, $fail) use ($conteudoAtual) {
                    if ($conteudoAtual && $value == $conteudoAtual->id) {
                        $fail('Um conteúdo não pode ser pré-requisito dele mesmo.');
                    }
                },
            ],
        ];
    }

    /**
     * Itens de catálogo elegíveis pra virar "pré-requisito do tipo item" de
     * um conteúdo -- de QUALQUER módulo papel=catalogo do MESMO sistema
     * (não só do módulo do conteúdo atual), agrupados por nome do módulo
     * pra exibir em <optgroup> (ver _prerequisitos-input.blade.php). Ex: uma
     * Habilidade exigindo um item do módulo Ramificações, ou uma Magia
     * exigindo outra Magia -- ambos os casos moram no mesmo sistema, em
     * módulos diferentes ou no mesmo.
     */
    private function prerequisitosDisponiveis(Sistema $sistema, ?ModuloConteudo $excluir = null): Collection
    {
        return ModuloConteudo::whereHas('modulo', fn ($q) => $q->where('sistema_id', $sistema->id)->where('papel', Modulo::PAPEL_CATALOGO))
            ->when($excluir, fn ($q) => $q->where('id', '!=', $excluir->id))
            ->with('modulo:id,nome')
            ->orderBy('nome')
            ->get(['id', 'nome', 'modulo_id'])
            ->groupBy(fn (ModuloConteudo $c) => $c->modulo->nome)
            ->sortKeys();
    }

    /**
     * Substitui a lista inteira de pré-requisitos do conteúdo pelas linhas
     * enviadas no formulário -- mais simples que tentar diferenciar quais
     * linhas mudaram, e o formulário sempre manda a lista completa mesmo.
     */
    private function salvarPrerequisitos(ModuloConteudo $conteudo, array $prerequisitos): void
    {
        $conteudo->prerequisitos()->delete();

        foreach ($prerequisitos as $ordem => $p) {
            if (empty($p['tipo'])) {
                continue;
            }

            $conteudo->prerequisitos()->create([
                'tipo'                     => $p['tipo'],
                'texto'                    => $p['tipo'] === 'texto' ? ($p['texto'] ?? null) : null,
                'prerequisito_conteudo_id' => $p['tipo'] === 'item' ? ($p['prerequisito_conteudo_id'] ?? null) : null,
                'atributo'                 => $p['tipo'] === 'atributo' ? ($p['atributo'] ?? null) : null,
                'valor_minimo'             => $p['tipo'] === 'atributo' ? ($p['valor_minimo'] ?? null) : null,
                'ordem'                    => $ordem,
            ]);
        }
    }

    private function autorizar(Sistema $sistema, Modulo $modulo): void
    {
        $criadorId = Auth::user()->criador?->id;

        // dono ou colaborador -- ver Sistema::podeEditarConteudo().
        abort_unless($sistema->podeEditarConteudo($criadorId), 403, 'Acesso não autorizado.');
        abort_if($modulo->sistema_id !== $sistema->id, 404);
    }

    private function autorizarConteudo(Modulo $modulo, ModuloConteudo $conteudo): void
    {
        abort_if($conteudo->modulo_id !== $modulo->id, 404);
    }
}