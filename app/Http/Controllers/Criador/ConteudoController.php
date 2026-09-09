<?php

namespace App\Http\Controllers\Criador;

use App\Http\Controllers\Controller;
use App\Models\Modulo;
use App\Models\ModuloConteudo;
use App\Models\Sistema;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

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
            'prerequisitosDisponiveis' => $modulo->conteudos()->orderBy('nome')->get(['id', 'nome']),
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
            ...$this->regrasPrerequisitos(),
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
            'prerequisitosDisponiveis' => $modulo->conteudos()
                ->where('id', '!=', $conteudo->id)
                ->orderBy('nome')->get(['id', 'nome']),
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
            ...$this->regrasPrerequisitos($conteudo),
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
     */
    private function montarDataJson(Modulo $modulo, array $valoresCampos): array
    {
        $resultado = [];

        foreach ($modulo->campos as $campo) {
            $valor = $valoresCampos[$campo->id] ?? null;

            $resultado[$campo->id] = match ($campo->tipo) {
                'booleano' => (bool) $valor,
                'numero'   => ($valor !== null && $valor !== '') ? (float) $valor : null,
                default    => $valor !== null ? (string) $valor : null,
            };
        }

        return $resultado;
    }

    /**
     * Regras de validação pra lista de pré-requisitos (array de linhas, cada
     * uma com um "tipo" que muda quais dos outros campos são obrigatórios).
     * $conteudoAtual só existe em update() -- usado pra impedir um item de
     * ter ele mesmo como pré-requisito do tipo "item".
     */
    private function regrasPrerequisitos(?ModuloConteudo $conteudoAtual = null): array
    {
        return [
            'prerequisitos'                             => ['nullable', 'array'],
            'prerequisitos.*.tipo'                       => ['required', 'in:texto,item,atributo'],
            'prerequisitos.*.texto'                       => ['nullable', 'string', 'max:150', 'required_if:prerequisitos.*.tipo,texto'],
            'prerequisitos.*.atributo'                    => ['nullable', 'string', 'max:60', 'required_if:prerequisitos.*.tipo,atributo'],
            'prerequisitos.*.valor_minimo'                => ['nullable', 'integer', 'required_if:prerequisitos.*.tipo,atributo'],
            'prerequisitos.*.prerequisito_conteudo_id'    => [
                'nullable', 'exists:modulo_conteudos,id', 'required_if:prerequisitos.*.tipo,item',
                function ($attr, $value, $fail) use ($conteudoAtual) {
                    if ($conteudoAtual && $value == $conteudoAtual->id) {
                        $fail('Um conteúdo não pode ser pré-requisito dele mesmo.');
                    }
                },
            ],
        ];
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

        abort_if($sistema->criador_id !== $criadorId, 403, 'Acesso não autorizado.');
        abort_if($modulo->sistema_id !== $sistema->id, 404);
    }

    private function autorizarConteudo(Modulo $modulo, ModuloConteudo $conteudo): void
    {
        abort_if($conteudo->modulo_id !== $modulo->id, 404);
    }
}