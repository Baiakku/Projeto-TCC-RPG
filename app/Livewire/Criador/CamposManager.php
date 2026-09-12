<?php

namespace App\Livewire\Criador;

use App\Models\Campo;
use App\Models\Modulo;
use App\Support\FormulaCampo;
use Livewire\Component;

class CamposManager extends Component
{
    public Modulo $modulo;

    // form de "novo campo"
    public string $novoNome = '';
    public string $novoTipo = 'texto';
    public bool $novoNecessario = false;
    public string $novoOpcoes = ''; // só usado quando novoTipo === 'lista', separado por vírgula
    public ?int $novoReferenciaModuloId = null; // só usado quando novoTipo === 'referencia'
    public bool $novoMultiplo = false;          // idem -- permite escolher mais de um item
    public string $novoModo = 'livre';          // 'livre' | 'formula' -- só faz sentido com novoTipo=numero
    public string $novoFormula = '';
    public bool $novoFormulaTravada = true;

    // edição inline de um campo já existente
    public ?int $editandoId = null;
    public string $editNome = '';
    public string $editTipo = 'texto';
    public bool $editNecessario = false;
    public string $editOpcoes = '';
    public ?int $editReferenciaModuloId = null;
    public bool $editMultiplo = false;
    public string $editModo = 'livre';
    public string $editFormula = '';
    public bool $editFormulaTravada = true;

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
        if ($this->modulo->ehFicha()) {
            return Campo::whereIn(
                'modulo_id',
                $this->modulo->sistema->modulos()->where('papel', Modulo::PAPEL_FICHA)->pluck('id')
            )->where('tipo', Campo::TIPO_NUMERO)->get();
        }

        return $this->modulo->campos()->where('tipo', Campo::TIPO_NUMERO)->get();
    }

    public function adicionar(): void
    {
        $this->validate([
            'novoNome' => ['required', 'string', 'min:2', 'max:80'],
            'novoTipo' => ['required', 'in:texto,numero,lista,booleano,dado,referencia'],
            'novoReferenciaModuloId' => ['required_if:novoTipo,referencia', 'nullable', 'exists:modulos,id'],
            'novoModo' => ['required', 'in:livre,formula'],
            'novoFormula' => ['required_if:novoModo,formula', 'nullable', 'string', 'max:'.FormulaCampo::MAX_EXPRESSAO_LENGTH],
        ], [
            'novoNome.required' => 'Dê um nome ao campo.',
            'novoNome.min'      => 'O nome deve ter pelo menos 2 caracteres.',
            'novoReferenciaModuloId.required_if' => 'Escolha a qual módulo esse campo faz referência.',
            'novoFormula.required_if' => 'Escreva a fórmula.',
        ]);

        $this->validarModoFormula('novoModo', 'novoFormula', $this->novoModo, $this->novoTipo, $this->novoFormula);

        $proximaOrdem = ($this->modulo->campos()->max('ordem') ?? 0) + 1;

        Campo::create([
            'modulo_id'   => $this->modulo->id,
            'nome'        => $this->novoNome,
            'tipo'        => $this->novoTipo,
            'opcoes_json' => $this->novoTipo === 'lista' ? $this->parseOpcoes($this->novoOpcoes) : null,
            'referencia_modulo_id' => $this->novoTipo === 'referencia' ? $this->novoReferenciaModuloId : null,
            'multiplo'    => $this->novoTipo === 'referencia' ? $this->novoMultiplo : false,
            'necessario'  => $this->novoNecessario,
            'ordem'       => $proximaOrdem,
            'modo'        => $this->novoModo,
            'formula'     => $this->novoModo === 'formula' ? $this->novoFormula : null,
            'formula_travada' => $this->novoModo === 'formula' ? $this->novoFormulaTravada : true,
        ]);

        $this->reset(['novoNome', 'novoNecessario', 'novoOpcoes', 'novoReferenciaModuloId', 'novoMultiplo', 'novoModo', 'novoFormula', 'novoFormulaTravada']);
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
        $this->editNecessario = $campo->necessario;
        $this->editOpcoes     = $campo->opcoes_json ? implode(', ', $campo->opcoes_json) : '';
        $this->editReferenciaModuloId = $campo->referencia_modulo_id;
        $this->editMultiplo   = $campo->multiplo;
        $this->editModo       = $campo->modo;
        $this->editFormula    = $campo->formula ?? '';
        $this->editFormulaTravada = $campo->formula_travada;
    }

    public function cancelarEdicao(): void
    {
        $this->editandoId = null;
    }

    public function salvarEdicao(): void
    {
        $this->validate([
            'editNome' => ['required', 'string', 'min:2', 'max:80'],
            'editTipo' => ['required', 'in:texto,numero,lista,booleano,dado,referencia'],
            'editReferenciaModuloId' => ['required_if:editTipo,referencia', 'nullable', 'exists:modulos,id'],
            'editModo' => ['required', 'in:livre,formula'],
            'editFormula' => ['required_if:editModo,formula', 'nullable', 'string', 'max:'.FormulaCampo::MAX_EXPRESSAO_LENGTH],
        ], [
            'editReferenciaModuloId.required_if' => 'Escolha a qual módulo esse campo faz referência.',
            'editFormula.required_if' => 'Escreva a fórmula.',
        ]);

        $this->validarModoFormula('editModo', 'editFormula', $this->editModo, $this->editTipo, $this->editFormula);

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
        ]);

        $this->editandoId = null;
    }

    public function excluir(int $id): void
    {
        $this->modulo->campos()->where('id', $id)->delete();
    }

    // Sem drag-and-drop por enquanto (exigiria uma lib JS tipo SortableJS) --
    // subir/descer troca a "ordem" com o vizinho, suficiente pra reorganizar.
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
        ]);
    }
}
