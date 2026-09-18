<?php

namespace App\Http\Controllers\Jogador;

use App\Http\Controllers\Controller;
use App\Models\CampanhaJogador;
use App\Models\Ficha;
use App\Models\Sistema;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * CRUD "de metadado" da ficha (nome, qual sistema, excluir) -- o preenchimento
 * de verdade (atributos e conteúdos escolhidos) acontece na tela de edição,
 * que é toda o componente Livewire App\Livewire\Jogador\FichaEditor.
 */
class FichaController extends Controller
{
    public function index()
    {
        $fichas = Auth::user()->jogador->fichas()
            ->with('sistema:id,nome')
            ->latest()
            ->get();

        return view('jogador.personagens.index', compact('fichas'));
    }

    public function create(Request $request)
    {
        // Chegando do botão "Criar Personagem" da tela de uma campanha
        // (?campanha_id=X) -- carrega ela só se o jogador realmente
        // participa (nunca confia no query string sozinho), pra já vir com
        // o sistema certo pré-preenchido e travado na view (ver
        // jogador/personagens/create.blade.php). Se não vier, ou vier
        // inválido/de campanha que ele não participa, $campanha fica null e
        // a tela volta a ser a escolha livre de sistema de sempre.
        $campanha = null;

        if ($request->filled('campanha_id')) {
            $campanha = Auth::user()->jogador->campanhas()
                ->where('campanhas.id', $request->query('campanha_id'))
                ->with('sistema:id,nome')
                ->first();
        }

        return view('jogador.personagens.create', [
            'sistemas' => $this->sistemasAcessiveisQuery()->orderBy('nome')->get(['id', 'nome', 'descricao']),
            'campanha' => $campanha,
        ]);
    }

    /**
     * Sistemas públicos + os que o usuário atual pode editar como criador
     * (dono OU colaborador -- ver Criador::sistemaIdsEditaveis()), mesmo
     * sem ter marcado público ainda. Sem isso, o próprio criador de um
     * sistema homebrew não tinha como criar um personagem de teste pra
     * ele sem antes publicá-lo (expondo pra todo mundo antes da hora) ou
     * criar uma campanha só pra isso -- mesmo raciocínio de
     * Mestre\CampanhaController::create() já permitir "público OU
     * sistema do próprio criador" ao criar uma campanha. Usuário pode
     * perfeitamente ser criador E jogador ao mesmo tempo (papéis
     * diferentes da MESMA conta, ver VisaoController), daí checar
     * Auth::user()->criador aqui mesmo estando no painel do jogador.
     *
     * A condição fica dentro de 1 único where(fn...) de propósito --
     * Sistema::where('publico', true)->orWhereIn(...) SOLTO, sem essa
     * closure, quebraria feio combinado com o ->where('id', X) que
     * findOrFail() adiciona depois em store(): "OR" tem precedência menor
     * que "AND" em SQL, então viraria "publico=1 OR (id_editavel IN (...)
     * AND id=X)" -- aceitando QUALQUER sistema público, ignorando o id
     * pedido. A closure força o agrupamento certo: "(publico=1 OR
     * id IN (...)) AND id=X".
     */
    private function sistemasAcessiveisQuery()
    {
        $criador = Auth::user()->criador;
        $idsEditaveis = $criador ? $criador->sistemaIdsEditaveis() : collect();

        return Sistema::where(function ($query) use ($idsEditaveis) {
            $query->where('publico', true);

            if ($idsEditaveis->isNotEmpty()) {
                $query->orWhereIn('id', $idsEditaveis);
            }
        });
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'nome'        => ['required', 'string', 'min:2', 'max:100'],
            'sistema_id'  => ['required', 'exists:sistemas,id'],
            'campanha_id' => ['nullable', 'integer'],
        ], [
            'nome.required' => 'Dê um nome ao personagem.',
            'nome.min'      => 'O nome deve ter pelo menos 2 caracteres.',
        ]);

        $jogador = Auth::user()->jogador;

        // Confirma a campanha ANTES de validar o sistema (nunca confia só
        // no campo oculto do formulário: reconfirma que ele participa
        // dela) -- se ela existe e o sistema enviado é exatamente o dela,
        // esse sistema é válido mesmo sendo PRIVADO: o jogador já tem
        // acesso de sobra por já participar da campanha que o usa. Fora
        // desse caso, cai em sistemasAcessiveisQuery() -- público OU
        // sistema que o próprio usuário edita como criador (ver docblock
        // dela pra mais detalhe).
        $campanha = null;
        if (! empty($validated['campanha_id'])) {
            $campanha = $jogador->campanhas()->where('campanhas.id', $validated['campanha_id'])->first();
        }

        $sistema = ($campanha && $campanha->sistema_id === (int) $validated['sistema_id'])
            ? $campanha->sistema
            : $this->sistemasAcessiveisQuery()->findOrFail($validated['sistema_id']);

        $ficha = $jogador->fichas()->create([
            'sistema_id' => $sistema->id,
            'nome'       => $validated['nome'],
        ]);

        // Vincula automaticamente como o personagem do jogador NESSA
        // campanha (CampanhaJogador.ficha_id), pra ele já poder colocar o
        // token dele na mesa virtual sem precisar de outro passo manual --
        // nunca sobrescreve um vínculo que já existisse (whereNull).
        if ($campanha && $campanha->sistema_id === $sistema->id) {
            CampanhaJogador::where('campanha_id', $campanha->id)
                ->where('jogador_id', $jogador->id)
                ->whereNull('ficha_id')
                ->update(['ficha_id' => $ficha->id]);
        }

        return redirect()
            ->route('jogador.personagens.edit', $ficha)
            ->with('success', "\"{$ficha->nome}\" criado com sucesso!");
    }

    public function edit(Ficha $ficha)
    {
        $this->autorizar($ficha);

        return view('jogador.personagens.edit', compact('ficha'));
    }

    public function destroy(Ficha $ficha)
    {
        $this->autorizar($ficha);

        $nome = $ficha->nome;
        $ficha->delete();

        return redirect()
            ->route('jogador.personagens.index')
            ->with('success', "\"{$nome}\" excluído.");
    }

    private function autorizar(Ficha $ficha): void
    {
        abort_if($ficha->jogador_id !== Auth::user()->jogador?->id, 403);
    }
}
