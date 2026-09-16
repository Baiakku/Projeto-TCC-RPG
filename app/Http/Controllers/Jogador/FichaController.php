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
            // só sistemas públicos -- mesma regra usada pra "Explorar Layouts":
            // conteúdo de um criador só fica visível pra todo mundo se ele
            // marcou como público.
            'sistemas' => Sistema::publicos()->orderBy('nome')->get(['id', 'nome', 'descricao']),
            'campanha' => $campanha,
        ]);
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

        $sistema = Sistema::publicos()->findOrFail($validated['sistema_id']);
        $jogador = Auth::user()->jogador;

        $ficha = $jogador->fichas()->create([
            'sistema_id' => $sistema->id,
            'nome'       => $validated['nome'],
        ]);

        // Veio do fluxo "Criar Personagem" de uma campanha específica --
        // vincula automaticamente como o personagem do jogador NESSA
        // campanha (CampanhaJogador.ficha_id), pra ele já poder colocar o
        // token dele na mesa virtual sem precisar de outro passo manual.
        // Nunca confia só no campo oculto do formulário: reconfirma que ele
        // participa da campanha e que o sistema bate com o dela, e nunca
        // sobrescreve um vínculo que já existisse (whereNull).
        if (! empty($validated['campanha_id'])) {
            $campanha = $jogador->campanhas()->where('campanhas.id', $validated['campanha_id'])->first();

            if ($campanha && $campanha->sistema_id === $sistema->id) {
                CampanhaJogador::where('campanha_id', $campanha->id)
                    ->where('jogador_id', $jogador->id)
                    ->whereNull('ficha_id')
                    ->update(['ficha_id' => $ficha->id]);
            }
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
