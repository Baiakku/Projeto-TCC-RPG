<?php

namespace App\Http\Controllers\Criador;

use App\Http\Controllers\Controller;
use App\Models\Criador;
use App\Models\Sistema;
use App\Support\ClonadorDeSistema;
use App\Support\ExcluidorDeSistema;
use App\Support\ExportadorDeSistema;
use App\Support\ImportadorDeSistema;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use InvalidArgumentException;

class SistemaController extends Controller
{
    public function index()
    {
        // Busca/filtro/listagem em si é responsabilidade do componente Livewire
        // embutido na view -- mesmo padrão do index de Campanhas.
        return view('criador.sistemas.index');
    }

    // Visão global: sistemas PÚBLICOS de qualquer criador (não só os seus).
    public function explorar()
    {
        return view('criador.sistemas.explorar');
    }

    public function create(Request $request)
    {
        return view('criador.sistemas.create', [
            'sistemasBase'    => $this->sistemasBaseDisponiveis(),
            // vindo do botão "Usar como Base" da tela Explorar (?base=123)
            'baseSelecionada' => $request->integer('base') ?: null,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'nome'            => ['required', 'string', 'min:3', 'max:100'],
            'descricao'       => ['nullable', 'string', 'max:2000'],
            'sistema_base_id' => ['nullable', 'exists:sistemas,id'],
            'publico'         => ['boolean'],
        ], [
            'nome.required' => 'O nome do sistema é obrigatório.',
            'nome.min'      => 'O nome deve ter pelo menos 3 caracteres.',
            'nome.max'      => 'O nome não pode ultrapassar 100 caracteres.',
            'descricao.max' => 'A descrição não pode ultrapassar 2000 caracteres.',
        ]);

        $criador = Auth::user()->criador;

        $sistema = $criador->sistemas()->create([
            'nome'            => $validated['nome'],
            'descricao'       => $validated['descricao'] ?? null,
            'sistema_base_id' => $validated['sistema_base_id'] ?? null,
            'publico'         => $request->boolean('publico'),
        ]);

        $mensagem = "Sistema \"{$sistema->nome}\" criado com sucesso!";

        // "Baseado em" -- clona a ESTRUTURA (Módulo + Campo) do sistema
        // escolhido pro novo, recém-criado (sempre vazio, então não tem
        // risco de duplicar/misturar com nada que já exista). Só a
        // estrutura, nenhum item de catálogo -- ver ClonadorDeSistema.
        // sistema_base_id já foi validado como um sistema PÚBLICO de
        // verdade acima (`exists:sistemas,id` + só aparece no <select> se
        // vier de sistemasBaseDisponiveis(), que já filtra publico=true),
        // então dá pra ler a estrutura dele sem checagem de dono nenhuma.
        if (! empty($validated['sistema_base_id'])) {
            $base = Sistema::findOrFail($validated['sistema_base_id']);
            $resultado = ClonadorDeSistema::clonarEstrutura($base, $sistema);

            $mensagem = $resultado['modulos'] > 0
                ? "Sistema \"{$sistema->nome}\" criado com sucesso! {$resultado['modulos']} módulo(s) e {$resultado['campos']} campo(s) copiados de \"{$base->nome}\"."
                : $mensagem;
        }

        return redirect()
            ->route('criador.sistemas.edit', $sistema)
            ->with('success', $mensagem);
    }

    public function edit(Sistema $sistema)
    {
        $this->autorizarCriador($sistema);

        return view('criador.sistemas.edit', [
            'sistema'      => $sistema,
            'sistemasBase' => $this->sistemasBaseDisponiveis($sistema->id),
        ]);
    }

    public function update(Request $request, Sistema $sistema)
    {
        $this->autorizarCriador($sistema);

        $validated = $request->validate([
            'nome'            => ['required', 'string', 'min:3', 'max:100'],
            'descricao'       => ['nullable', 'string', 'max:2000'],
            'sistema_base_id' => [
                'nullable', 'exists:sistemas,id',
                function ($attr, $value, $fail) use ($sistema) {
                    if ($value == $sistema->id) {
                        $fail('Um sistema não pode ser baseado nele mesmo.');
                    }
                },
            ],
            'publico' => ['boolean'],
        ]);

        $sistema->update([
            'nome'            => $validated['nome'],
            'descricao'       => $validated['descricao'] ?? null,
            'sistema_base_id' => $validated['sistema_base_id'] ?? null,
            'publico'         => $request->boolean('publico'),
        ]);

        return redirect()
            ->route('criador.sistemas.edit', $sistema)
            ->with('success', 'Sistema atualizado com sucesso!');
    }

    public function destroy(Sistema $sistema)
    {
        $this->autorizarCriador($sistema);

        $nome = $sistema->nome;
        $erro = ExcluidorDeSistema::excluir($sistema);

        if ($erro !== null) {
            return back()->with('erro', $erro);
        }

        return redirect()
            ->route('criador.sistemas.index')
            ->with('success', "Sistema \"{$nome}\" excluído.");
    }

    // ── Colaboração de múltiplos criadores num mesmo sistema ─────────────────

    public function colaboradores(Sistema $sistema)
    {
        $this->autorizarCriador($sistema);

        return view('criador.sistemas.colaboradores', [
            'sistema'      => $sistema,
            'colaboradores' => $sistema->colaboradores()->with('user:id,name')->get(),
        ]);
    }

    public function removerColaborador(Sistema $sistema, Criador $colaborador)
    {
        $this->autorizarCriador($sistema);

        $sistema->colaboradores()->detach($colaborador->id);

        return back()->with('success', 'Colaborador removido.');
    }

    // ── Layout visual da ficha (arrastar/redimensionar campos) ───────────────

    public function layoutFicha(Sistema $sistema)
    {
        // dono OU colaborador -- mesma régua de ModuloController (editar
        // conteúdo do sistema, não é uma configuração exclusiva do dono
        // como excluir/renomear o sistema em si).
        $criadorId = Auth::user()->criador?->id;
        abort_unless($sistema->podeEditarConteudo($criadorId), 403, 'Acesso não autorizado.');

        return view('criador.sistemas.layout-ficha', ['sistema' => $sistema]);
    }

    // ── Exportar / Importar (arquivo .json portável entre instalações) ───────

    public function exportar(Sistema $sistema)
    {
        // dono OU colaborador -- mesma régua de layoutFicha(), exportar
        // backup não é uma ação exclusiva do dono.
        $criadorId = Auth::user()->criador?->id;
        abort_unless($sistema->podeEditarConteudo($criadorId), 403, 'Acesso não autorizado.');

        $nomeArquivo = Str::slug($sistema->nome, '-') ?: 'sistema';

        return response()->json(ExportadorDeSistema::exportar($sistema), 200, [
            'Content-Disposition' => "attachment; filename=\"{$nomeArquivo}.json\"",
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }

    public function importarForm()
    {
        return view('criador.sistemas.importar');
    }

    public function importar(Request $request)
    {
        $request->validate([
            'arquivo' => ['required', 'file', 'max:10240'],
        ], [
            'arquivo.required' => 'Escolha um arquivo .json pra importar.',
            'arquivo.max' => 'Arquivo grande demais (máximo 10MB).',
        ]);

        $conteudo = json_decode($request->file('arquivo')->get(), true);

        if (! is_array($conteudo)) {
            return back()->with('erro', 'Esse arquivo não é um JSON válido.');
        }

        try {
            $sistema = ImportadorDeSistema::importar($conteudo, Auth::user()->criador);
        } catch (InvalidArgumentException $e) {
            return back()->with('erro', $e->getMessage());
        }

        return redirect()
            ->route('criador.sistemas.edit', $sistema)
            ->with('success', "Sistema \"{$sistema->nome}\" importado com sucesso! Revise antes de tornar público.");
    }

    private function sistemasBaseDisponiveis(?int $exceto = null)
    {
        return Sistema::where('publico', true)
            ->when($exceto, fn ($q) => $q->where('id', '!=', $exceto))
            ->orderBy('nome')
            ->get(['id', 'nome']);
    }

    private function autorizarCriador(Sistema $sistema): void
    {
        $criadorId = Auth::user()->criador?->id;

        abort_if($sistema->criador_id !== $criadorId, 403, 'Acesso não autorizado.');
    }
}