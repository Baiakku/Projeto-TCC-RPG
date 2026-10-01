<?php

namespace App\Http\Controllers\Criador;

use App\Http\Controllers\Controller;
use App\Models\Modulo;
use App\Models\Sistema;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ModuloController extends Controller
{
    // Visão global: todos os módulos de TODOS os sistemas do criador,
    // diferente de index() que é escopado a 1 sistema só.
    public function todos()
    {
        return view('criador.modulos.todos');
    }

    public function index(Sistema $sistema)
    {
        $this->autorizarCriador($sistema);

        return view('criador.modulos.index', compact('sistema'));
    }

    public function create(Sistema $sistema)
    {
        $this->autorizarCriador($sistema);

        return view('criador.modulos.create', compact('sistema'));
    }

    public function store(Request $request, Sistema $sistema)
    {
        $this->autorizarCriador($sistema);

        $validated = $request->validate([
            'nome'  => ['required', 'string', 'min:2', 'max:80'],
            'papel' => ['required', 'in:catalogo,ficha'],
            'papel_catalogo' => ['nullable', 'in:classe,raca,condicao', 'prohibited_unless:papel,catalogo'],
        ], [
            'nome.required' => 'O nome do módulo é obrigatório.',
            'nome.min'      => 'O nome deve ter pelo menos 2 caracteres.',
            'nome.max'      => 'O nome não pode ultrapassar 80 caracteres.',
        ]);

        // módulo ficha novo nasce embaixo dos que já existem no Layout da
        // Ficha (não em y=0, que sobreporia o que já está lá) -- mesmo
        // raciocínio de Campo::proximaPosicaoLivre() pra campo novo.
        $layoutY = 0;
        if ($validated['papel'] === Modulo::PAPEL_FICHA) {
            $layoutY = (int) ($sistema->modulos()
                ->where('papel', Modulo::PAPEL_FICHA)
                ->selectRaw('MAX(layout_y + layout_altura) as m')
                ->value('m') ?? 0);
        }

        $modulo = $sistema->modulos()->create([
            'nome'  => $validated['nome'],
            'ordem' => ($sistema->modulos()->max('ordem') ?? 0) + 1,
            'papel' => $validated['papel'],
            'papel_catalogo' => $validated['papel_catalogo'] ?? null,
            'ativo' => true,
            'layout_y' => $layoutY,
        ]);

        return redirect()
            ->route('criador.sistemas.modulos.edit', [$sistema, $modulo])
            ->with('success', "Módulo \"{$modulo->nome}\" criado com sucesso!");
    }

    public function edit(Sistema $sistema, Modulo $modulo)
    {
        $this->autorizarCriador($sistema);
        $this->autorizarModulo($sistema, $modulo);

        return view('criador.modulos.edit', compact('sistema', 'modulo'));
    }

    public function update(Request $request, Sistema $sistema, Modulo $modulo)
    {
        $this->autorizarCriador($sistema);
        $this->autorizarModulo($sistema, $modulo);

        $validated = $request->validate([
            'nome'  => ['required', 'string', 'min:2', 'max:80'],
            'papel' => ['required', 'in:catalogo,ficha'],
            'papel_catalogo' => ['nullable', 'in:classe,raca,condicao', 'prohibited_unless:papel,catalogo'],
            'ativo' => ['boolean'],
            'visivel_para_jogador' => ['boolean'],
            'selecao_unica' => ['boolean'],
        ]);

        $modulo->update([
            'nome'  => $validated['nome'],
            'papel' => $validated['papel'],
            'papel_catalogo' => $validated['papel_catalogo'] ?? null,
            'ativo' => $request->boolean('ativo'),
            // só faz sentido esconder do jogador um módulo CATÁLOGO (ex:
            // "Criaturas", de uso do mestre) -- um módulo papel=ficha É a
            // própria ficha do personagem, não teria sentido nenhum
            // escondê-lo do dono dela. Trava aqui, não só na tela, porque
            // o form envia o campo sempre, independente do papel escolhido.
            'visivel_para_jogador' => $validated['papel'] === 'catalogo' ? $request->boolean('visivel_para_jogador') : true,
            // mesma trava -- só módulo catálogo tem "itens que o jogador
            // escolhe" pra limitar a 1; papel=ficha nem usa esse conceito.
            'selecao_unica' => $validated['papel'] === 'catalogo' ? $request->boolean('selecao_unica') : false,
        ]);

        return redirect()
            ->route('criador.sistemas.modulos.edit', [$sistema, $modulo])
            ->with('success', 'Módulo atualizado com sucesso!');
    }

    public function destroy(Sistema $sistema, Modulo $modulo)
    {
        $this->autorizarCriador($sistema);
        $this->autorizarModulo($sistema, $modulo);

        // campos são cascadeOnDelete (somem junto, sem problema -- são só
        // definição de schema). conteudos e referenciadoPorCampos são
        // restrictOnDelete -- aqui sim precisa barrar antes de virar um
        // erro de FK feio.
        if ($modulo->conteudos()->exists()) {
            return back()->with('erro', 'Não é possível excluir um módulo que já tem conteúdo cadastrado.');
        }

        if ($modulo->referenciadoPorCampos()->exists()) {
            return back()->with('erro', 'Não é possível excluir: um campo de outro módulo faz referência a este.');
        }

        $nome = $modulo->nome;
        $modulo->delete();

        return redirect()
            ->route('criador.sistemas.modulos.index', $sistema)
            ->with('success', "Módulo \"{$nome}\" excluído.");
    }

    private function autorizarCriador(Sistema $sistema): void
    {
        $criadorId = Auth::user()->criador?->id;

        // dono ou colaborador -- ver Sistema::podeEditarConteudo().
        abort_unless($sistema->podeEditarConteudo($criadorId), 403, 'Acesso não autorizado.');
    }

    private function autorizarModulo(Sistema $sistema, Modulo $modulo): void
    {
        abort_if($modulo->sistema_id !== $sistema->id, 404);
    }
}
