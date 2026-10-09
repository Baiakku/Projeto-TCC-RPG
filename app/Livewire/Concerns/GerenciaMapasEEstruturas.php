<?php

namespace App\Livewire\Concerns;

use App\Models\Estrutura;
use App\Models\MesaFogGrupoCelula;
use App\Models\MesaLayout;
use Illuminate\Support\Facades\Auth;

/**
 * Mapas salvos fora de qualquer sessão (App\Models\MesaLayout -- mapa
 * inteiro, SUBSTITUI o que já existe na mesa) e estruturas reutilizáveis
 * (App\Models\Estrutura -- pedaço de mapa carimbado num ponto, só
 * ADICIONA). Extraído de App\Livewire\MesaVirtualBoard (ver docs/
 * decisoes-estruturais.md, 2026-10-09) -- faz parte da MESMA classe/
 * instância (trait, não um objeto à parte), só vive num arquivo próprio
 * por assunto. Precisa de `mesa()`/`autorizarMestre()`/
 * `fecharPaineisLaterais()` (classe principal), `avisarFogAtualizada()`
 * (GerenciaNevoaDeGuerra) e `avisarParedeAtualizada()` (GerenciaParedes).
 */
trait GerenciaMapasEEstruturas
{
    // "Layout" (config de grid/fundo da mesa) já vive em
    // GerenciaLayoutDaMesa; "layout salvo" é um App\Models\MesaLayout --
    // um mapa pronto guardado fora de qualquer sessão que pode ser
    // carregado aqui.
    public bool $carregandoLayoutSalvo = false;

    // Painel "Estruturas" -- diferente de "layout salvo" acima (que
    // SUBSTITUI o mapa inteiro), uma Estrutura é um pedacinho (paredes/
    // portas/janelas relativas) que é ADICIONADO à mesa num ponto
    // escolhido (ver posicionarEstrutura()); pode ser usado várias vezes.
    public bool $posicionandoEstruturas = false;

    /**
     * Clicar no ícone de novo com o painel já aberto FECHA ele (toggle) --
     * mesmo padrão em todo iniciarXxx() que abre painel lateral, ver
     * GerenciaLayoutDaMesa::iniciarEdicaoLayout().
     */
    public function iniciarCarregarLayoutSalvo(): void
    {
        $this->autorizarMestre();
        $jaAberto = $this->carregandoLayoutSalvo;
        $this->fecharPaineisLaterais();
        $this->carregandoLayoutSalvo = ! $jaAberto;
    }

    /**
     * Aplica um MesaLayout (mapa salvo fora de qualquer sessão, do próprio
     * mestre ou público da comunidade) na mesa desta sessão: troca
     * grid/fundo, e SUBSTITUI paredes e grupos de névoa pelos do layout.
     * Nunca mexe em token, fog_ativo/fog_celulas (o que já foi revelado
     * pros jogadores), combate ou chat -- isso é estado de jogo em
     * andamento, não faz parte do "mapa" que o layout representa.
     */
    public function carregarLayoutSalvo(int $layoutId): void
    {
        $this->autorizarMestre();

        $mestreId = Auth::user()->mestre->id;

        $layout = MesaLayout::where(function ($query) use ($mestreId) {
            $query->where('mestre_id', $mestreId)->orWhere('publico', true);
        })->findOrFail($layoutId);

        $mesa = $this->mesa();

        $mesa->update([
            'grid_tipo' => $layout->grid_tipo,
            'imagem_fundo' => $layout->imagem_fundo,
            'config_json' => $layout->config_json,
        ]);

        $mesa->paredes()->delete();
        foreach ($layout->paredes as $paredeOrigem) {
            $mesa->paredes()->create([
                'x1' => $paredeOrigem->x1, 'y1' => $paredeOrigem->y1,
                'x2' => $paredeOrigem->x2, 'y2' => $paredeOrigem->y2,
            ]);
        }

        $mesa->fogGrupos()->delete(); // cascade já limpa mesa_fog_grupo_celulas
        foreach ($layout->grupos as $grupoOrigem) {
            $novoGrupo = $mesa->fogGrupos()->create(['nome' => $grupoOrigem->nome]);

            $linhas = $grupoOrigem->celulas->map(fn ($c) => [
                'grupo_id' => $novoGrupo->id, 'cel_x' => $c->cel_x, 'cel_y' => $c->cel_y,
                'created_at' => now(), 'updated_at' => now(),
            ])->all();

            if ($linhas !== []) {
                MesaFogGrupoCelula::insert($linhas);
            }
        }

        // reencaixa os tokens que já existem na mesa pro grid novo -- mesma
        // lógica do salvarLayout() (troca manual de grid).
        $mesa->refresh();
        foreach ($mesa->tokens as $token) {
            $celula = $mesa->celulaMaisProxima((float) $token->pos_x, (float) $token->pos_y, $token->tamanho);
            $token->update(['pos_x' => $celula['x'], 'pos_y' => $celula['y']]);
        }

        $this->carregandoLayoutSalvo = false;

        $this->avisarFogAtualizada();
        $this->avisarParedeAtualizada();
    }

    /**
     * Clicar no ícone de novo com o painel já aberto FECHA ele (toggle) --
     * mesmo padrão em todo iniciarXxx() que abre painel lateral, ver
     * GerenciaLayoutDaMesa::iniciarEdicaoLayout().
     */
    public function iniciarPosicionarEstruturas(): void
    {
        $this->autorizarMestre();
        $jaAberto = $this->posicionandoEstruturas;
        $this->fecharPaineisLaterais();
        $this->posicionandoEstruturas = ! $jaAberto;
    }

    /**
     * Carimba uma Estrutura (própria ou pública de outro mestre) na mesa
     * desta sessão, ADICIONANDO um novo App\Models\MesaParede por
     * segmento dela, cada um deslocado por (px, py) -- o ponto onde o
     * mestre clicou (ver o Alpine "estruturaArmada" no blade). Diferente
     * de carregarLayoutSalvo(), nunca apaga nada que já existe na mesa; só
     * soma. Uma porta da estrutura sempre nasce FECHADA aqui (aberta é
     * estado de jogo em andamento, não faz parte do molde salvo).
     */
    public function posicionarEstrutura(int $estruturaId, float $px, float $py): void
    {
        $this->autorizarMestre();

        $mestreId = Auth::user()->mestre->id;

        $estrutura = Estrutura::where(function ($query) use ($mestreId) {
            $query->where('mestre_id', $mestreId)->orWhere('publico', true);
        })->findOrFail($estruturaId);

        $mesa = $this->mesa();

        foreach ($estrutura->paredes as $paredeOrigem) {
            $mesa->paredes()->create([
                'x1' => $paredeOrigem->x1 + $px, 'y1' => $paredeOrigem->y1 + $py,
                'x2' => $paredeOrigem->x2 + $px, 'y2' => $paredeOrigem->y2 + $py,
                'eh_porta' => $paredeOrigem->eh_porta,
                'eh_janela' => $paredeOrigem->eh_janela,
            ]);
        }

        $this->posicionandoEstruturas = false;

        $this->avisarParedeAtualizada();
    }
}
