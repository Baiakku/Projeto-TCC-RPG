<?php

namespace App\Livewire\Criador;

use App\Models\Campo;
use App\Models\Modulo;
use App\Models\Sistema;
use Livewire\Component;

/**
 * Tela dedicada de "Layout da Ficha" -- separada de CamposManager/Editar
 * Módulo de propósito (pedido do usuário: "não coloque no módulo pra
 * alterar, faça uma nova tela"). Mostra os módulos do Sistema que o
 * JOGADOR de verdade vai ver (ficha E catálogo, filtrados por
 * ativo/visivel_para_jogador -- ver modulos() abaixo), na mesma ordem que
 * App\Livewire\Jogador\FichaEditor usa -- módulo papel=ficha ganha seu
 * próprio grid GridStack.js arrastável/redimensionável; papel=catalogo
 * mostra uma prévia (não dá pra "arrastar campo" ali, é uma lista de
 * escolha, não um grid de atributos). Usuário pediu (2026-09-28) pra
 * também poder ver e reordenar os módulos de catálogo aqui, não só os de
 * ficha -- mesmo mecanismo de "ordem" que ModulosIndex::mover() já usa
 * (trocar a `ordem` com o vizinho), só que acessível direto desta tela.
 */
class LayoutFichaEditor extends Component
{
    public Sistema $sistema;

    public function mount(Sistema $sistema): void
    {
        $this->sistema = $sistema;
    }

    /**
     * Só os módulos que o JOGADOR realmente vai ver -- mesmas 2 regras que
     * App\Models\Ficha::modulosFicha() e App\Livewire\Jogador\FichaEditor::
     * modulosCatalogo() já aplicam na ficha de verdade: `ativo=true`
     * sempre, e `visivel_para_jogador=true` também (esse segundo flag só
     * é alternável pelo Criador em módulo papel=catalogo -- ver
     * ModulosIndex::alternarVisivelParaJogador() -- então papel=ficha
     * nunca fica diferente de `true` de qualquer forma, o where cobre os
     * dois tipos sem precisar de um `if` separado por papel).
     *
     * Um módulo INATIVO ou "só pro mestre" nunca aparece na ficha de
     * ninguém, então não faz sentido esta tela (que existe pra mostrar
     * "é assim que a ficha vai aparecer") incluir ele -- usuário
     * confirmou isso é o esperado (2026-09-28: "faltou esconder os
     * módulos que é só pro mestre ver").
     */
    protected function modulos()
    {
        return $this->sistema->modulos()
            ->where('ativo', true)
            ->where('visivel_para_jogador', true)
            ->withCount('conteudos')
            ->with(['campos' => fn ($q) => $q->orderBy('ordem')])
            ->get();
    }

    /**
     * Sem drag-and-drop por enquanto (mesmo motivo/limitação de
     * ModulosIndex::mover()/CamposManager::mover()) -- subir/descer troca a
     * "ordem" com o vizinho. Opera na mesma lista FILTRADA de
     * modulos() (só o que está visível nesta tela) -- se operasse na lista
     * completa do sistema, "subir" um módulo poderia trocar de lugar com
     * um módulo OCULTO (inativo ou só-mestre) sem nenhuma mudança visível
     * aqui, parecendo que o botão não fez nada.
     */
    public function mover(int $id, string $direcao): void
    {
        $modulos = $this->modulos();
        $index = $modulos->search(fn ($m) => $m->id === $id);

        if ($index === false) {
            return;
        }

        $alvo = $direcao === 'up' ? $index - 1 : $index + 1;

        if ($alvo < 0 || $alvo >= $modulos->count()) {
            return;
        }

        $atual = $modulos[$index];
        $vizinho = $modulos[$alvo];

        $ordemTemp = $atual->ordem;
        $atual->update(['ordem' => $vizinho->ordem]);
        $vizinho->update(['ordem' => $ordemTemp]);
    }

    /**
     * Chamado pelo GridStack.js (ver resources/js/ficha-layout-editor.js +
     * resources/views/livewire/criador/_ficha-layout-editor.blade.php) toda
     * vez que o Criador solta um campo arrastado ou termina de
     * redimensionar -- recebe a posição de TODOS os campos daquele grid de
     * uma vez (é o que `grid.save()` devolve), não só o que mudou.
     *
     * Cada módulo tem seu próprio grid na tela (um por seção), então o
     * payload só contém ids daquele módulo -- mas a query abaixo, escopada
     * aos módulos papel=ficha DESTE sistema, protege mesmo assim contra um
     * payload adulterado tentando reposicionar campo de outro sistema.
     */
    public function salvarLayout(array $posicoes): void
    {
        $idsModulosFicha = $this->sistema->modulos()->where('papel', Modulo::PAPEL_FICHA)->pluck('id');

        foreach ($posicoes as $p) {
            if (! isset($p['id'])) {
                continue;
            }

            // GridStack.save() OMITE x/y/w/h quando o valor bate com o
            // default (x=0, y=0, w=1, h=1) -- ex: um campo com só 1 linha
            // de altura não tem a chave "h" nenhuma no payload. `?? ` aqui
            // é defesa dupla da mesma correção do lado JS -- não confia que
            // quem chamar este método sempre mande as 5 chaves completas.
            $x = max(0, min(11, (int) ($p['x'] ?? 0)));
            $w = max(1, min(12 - $x, (int) ($p['w'] ?? 1)));

            Campo::whereIn('modulo_id', $idsModulosFicha)->where('id', (int) $p['id'])->update([
                'posicao_x' => $x,
                'posicao_y' => max(0, (int) ($p['y'] ?? 0)),
                'largura'   => $w,
                'altura'    => max(1, (int) ($p['h'] ?? 1)),
            ]);
        }
    }

    public function render()
    {
        $modulos = $this->modulos();

        return view('livewire.criador.layout-ficha-editor', [
            'modulos' => $modulos,
            // pra avisar que existe módulo de fora (inativo ou só-mestre)
            // sem simplesmente sumir sem explicação nenhuma -- ver
            // ModulosIndex pra reativar/tornar visível de novo.
            'totalOcultos' => $this->sistema->modulos()->count() - $modulos->count(),
        ]);
    }
}
