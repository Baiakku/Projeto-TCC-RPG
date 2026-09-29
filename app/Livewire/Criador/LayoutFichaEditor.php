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
 * ativo/visivel_para_jogador -- ver modulosFicha()/modulosCatalogo()
 * abaixo), na mesma sequência que App\Livewire\Jogador\FichaEditor usa.
 *
 * TODO módulo visível (ficha OU catálogo) ganha posição/tamanho LIVRES
 * (layout_x/y/largura/altura, mesmo grid de 12 colunas e cellHeight dos
 * campos -- ver salvarLayoutModulos()) -- pedido do usuário (2026-09-28,
 * "faça poder alterar os outros módulos" depois de já ter pedido isso pra
 * ficha) pra poder colocar QUALQUER seção lado a lado, redimensionar,
 * mesmo um catálogo (classes, magias, itens...). O que muda por dentro de
 * cada caixa é só o CONTEÚDO -- papel=ficha mostra o grid de campo
 * (arrastável também, um GridStack por dentro do outro); papel=catalogo
 * mostra uma prévia (não dá pra "arrastar campo" ali, é uma lista de
 * escolha, não um grid de atributos).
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
    protected function modulosVisiveis()
    {
        return $this->sistema->modulos()
            ->where('ativo', true)
            ->where('visivel_para_jogador', true);
    }

    protected function modulosFicha()
    {
        return $this->modulosVisiveis()
            ->where('papel', Modulo::PAPEL_FICHA)
            ->orderBy('ordem')
            ->with(['campos' => fn ($q) => $q->orderBy('ordem')])
            ->get();
    }

    protected function modulosCatalogo()
    {
        return $this->modulosVisiveis()
            ->where('papel', Modulo::PAPEL_CATALOGO)
            ->withCount('conteudos')
            ->orderBy('ordem')
            ->get();
    }

    /**
     * Chamado pelo GridStack.js do grid de CAMPOS de um módulo (ver
     * resources/js/ficha-layout-editor.js + _ficha-layout-editor.blade.php)
     * toda vez que o Criador solta um campo arrastado ou termina de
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

    /**
     * Igual salvarLayout() acima, só que pro grid EXTERNO -- os módulos
     * entre si (não os campos de dentro de um módulo papel=ficha). Mesmo
     * grid de 12 colunas; cobre ficha E catálogo (qualquer módulo VISÍVEL
     * deste sistema) -- escopado a `$this->sistema->modulos()` protege
     * contra payload adulterado tentando mexer em módulo de outro sistema.
     */
    public function salvarLayoutModulos(array $posicoes): void
    {
        foreach ($posicoes as $p) {
            if (! isset($p['id'])) {
                continue;
            }

            $x = max(0, min(11, (int) ($p['x'] ?? 0)));
            $w = max(1, min(12 - $x, (int) ($p['w'] ?? 1)));

            $this->sistema->modulos()
                ->where('id', (int) $p['id'])
                ->update([
                    'layout_x' => $x,
                    'layout_y' => max(0, (int) ($p['y'] ?? 0)),
                    'layout_largura' => $w,
                    'layout_altura' => max(1, (int) ($p['h'] ?? 1)),
                ]);
        }
    }

    public function render()
    {
        $modulosFicha = $this->modulosFicha();
        $modulosCatalogo = $this->modulosCatalogo();

        return view('livewire.criador.layout-ficha-editor', [
            'modulosFicha' => $modulosFicha,
            'modulosCatalogo' => $modulosCatalogo,
            // pra avisar que existe módulo de fora (inativo ou só-mestre)
            // sem simplesmente sumir sem explicação nenhuma -- ver
            // ModulosIndex pra reativar/tornar visível de novo.
            'totalOcultos' => $this->sistema->modulos()->count() - $modulosFicha->count() - $modulosCatalogo->count(),
        ]);
    }
}
