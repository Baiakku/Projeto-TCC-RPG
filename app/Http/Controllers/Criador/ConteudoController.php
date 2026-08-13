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
            'sistema'                 => $sistema,
            'modulo'                  => $modulo,
            'campos'                  => $modulo->campos()->orderBy('ordem')->get(),
            'prerequisitosDisponiveis'=> $modulo->conteudos()->orderBy('nome')->get(['id', 'nome']),
        ]);
    }

    public function store(Request $request, Sistema $sistema, Modulo $modulo)
    {
        $this->autorizar($sistema, $modulo);

        $validated = $request->validate([
            'nome'            => ['required', 'string', 'min:2', 'max:150'],
            'descricao'       => ['nullable', 'string', 'max:2000'],
            'visibilidade'    => ['required', 'in:privado,campanha,publico'],
            'prerequisito_id' => ['nullable', 'exists:modulo_conteudos,id'],
        ], [
            'nome.required' => 'O nome é obrigatório.',
            'nome.min'      => 'O nome deve ter pelo menos 2 caracteres.',
        ]);

        $conteudo = $modulo->conteudos()->create([
            'criador_id'      => Auth::user()->criador->id,
            'nome'            => $validated['nome'],
            'descricao'       => $validated['descricao'] ?? null,
            'visibilidade'    => $validated['visibilidade'],
            'prerequisito_id' => $validated['prerequisito_id'] ?? null,
            'data_json'       => $this->montarDataJson($modulo, $request->input('campos', [])),
        ]);

        return redirect()
            ->route('criador.sistemas.modulos.conteudos.show', [$sistema, $modulo, $conteudo])
            ->with('success', "\"{$conteudo->nome}\" criado com sucesso!");
    }

    public function show(Sistema $sistema, Modulo $modulo, ModuloConteudo $conteudo)
    {
        $this->autorizar($sistema, $modulo);
        $this->autorizarConteudo($modulo, $conteudo);

        $conteudo->load(['criador.user:id,name', 'prerequisito:id,nome']);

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
        ]);
    }

    public function update(Request $request, Sistema $sistema, Modulo $modulo, ModuloConteudo $conteudo)
    {
        $this->autorizar($sistema, $modulo);
        $this->autorizarConteudo($modulo, $conteudo);

        $validated = $request->validate([
            'nome'            => ['required', 'string', 'min:2', 'max:150'],
            'descricao'       => ['nullable', 'string', 'max:2000'],
            'visibilidade'    => ['required', 'in:privado,campanha,publico'],
            'prerequisito_id' => [
                'nullable', 'exists:modulo_conteudos,id',
                function ($attr, $value, $fail) use ($conteudo) {
                    if ($value == $conteudo->id) {
                        $fail('Um conteúdo não pode ser pré-requisito dele mesmo.');
                    }
                },
            ],
        ]);

        $conteudo->update([
            'nome'            => $validated['nome'],
            'descricao'       => $validated['descricao'] ?? null,
            'visibilidade'    => $validated['visibilidade'],
            'prerequisito_id' => $validated['prerequisito_id'] ?? null,
            'data_json'       => $this->montarDataJson($modulo, $request->input('campos', [])),
        ]);

        return redirect()
            ->route('criador.sistemas.modulos.conteudos.show', [$sistema, $modulo, $conteudo])
            ->with('success', 'Atualizado com sucesso!');
    }

    public function destroy(Sistema $sistema, Modulo $modulo, ModuloConteudo $conteudo)
    {
        $this->autorizar($sistema, $modulo);
        $this->autorizarConteudo($modulo, $conteudo);

        // se outro conteúdo usa este como pré-requisito, a FK é restrictOnDelete
        if ($conteudo->dependencias()->exists()) {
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