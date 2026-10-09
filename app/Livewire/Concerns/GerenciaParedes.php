<?php

namespace App\Livewire\Concerns;

use App\Events\ParedeAtualizada;
use App\Models\MesaParede;
use App\Models\MesaToken;
use App\Models\MesaVirtual;
use App\Support\LinhaDeVisao;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;

/**
 * Paredes, portas e janelas -- segmentos que bloqueiam linha de visão por
 * padrão (parede comum), exceto quando são uma porta ABERTA ou uma janela
 * (nunca bloqueia). Extraído de App\Livewire\MesaVirtualBoard (ver docs/
 * decisoes-estruturais.md, 2026-10-09) -- faz parte da MESMA classe/
 * instância (trait, não um objeto à parte), só vive num arquivo próprio
 * por assunto. Precisa de `mesa()`/`autorizarMestre()`/
 * `fecharPaineisLaterais()`/`revelarVisaoDoToken()` (de
 * GerenciaTokens)/`self::ALCANCE_PORTA_JOGADOR`, que continuam na classe
 * principal.
 */
trait GerenciaParedes
{
    public bool $editandoParedes = false;
    // decidem o que o próximo arraste no painel Paredes cria -- parede
    // comum (as duas false, padrão), porta ou janela (ver criarParede()).
    // Mutuamente exclusivas -- a UI (3 botões Parede/Porta/Janela) sempre
    // liga uma e desliga a outra, nunca as duas juntas.
    public bool $desenhandoComoPorta = false;
    public bool $desenhandoComoJanela = false;

    /**
     * Clicar no ícone de novo com o painel já aberto FECHA ele (toggle) --
     * mesmo padrão em todo iniciarXxx() que abre painel lateral, ver
     * GerenciaLayoutDaMesa::iniciarEdicaoLayout().
     */
    public function iniciarEdicaoParedes(): void
    {
        $this->autorizarMestre();
        $jaAberto = $this->editandoParedes;
        $this->fecharPaineisLaterais();
        $this->editandoParedes = ! $jaAberto;
    }

    /**
     * Troca o que o próximo arraste no painel Paredes vai criar -- 1 método
     * só em vez dos 3 botões mexerem direto em 2 props com `$set()`
     * encadeado: um `wire:click="$set(a, x); $set(b, y)"` com 2 chamadas
     * não garante as DUAS de fato rodando (achado testando esta feature --
     * o segundo `$set()` da cadeia às vezes não tinha efeito, deixando
     * `desenhandoComoJanela` "grudado" em true depois de voltar pra
     * "Parede"). Um método único sempre deixa exatamente 1 dos 2 flags
     * ligado, nunca os dois.
     */
    public function selecionarTipoDeParede(string $tipo): void
    {
        $this->autorizarMestre();
        $this->desenhandoComoPorta = $tipo === 'porta';
        $this->desenhandoComoJanela = $tipo === 'janela';
    }

    /**
     * Cria 1 segmento de parede (x1,y1)-(x2,y2), em unidades de mundo -- o
     * blade já encaixa as duas pontas no canto da grade mais próximo antes
     * de mandar pra cá (ver iniciarDesenhoParede()/finalizarDesenhoParede()
     * no Alpine). Ignora clique sem arrastar (as duas pontas iguais viram
     * uma "parede" de comprimento zero, inútil).
     */
    public function criarParede(float $x1, float $y1, float $x2, float $y2): void
    {
        $this->autorizarMestre();

        if (abs($x1 - $x2) < 0.01 && abs($y1 - $y2) < 0.01) {
            return;
        }

        $this->mesa()->paredes()->create([
            ...compact('x1', 'y1', 'x2', 'y2'),
            'eh_porta' => $this->desenhandoComoPorta,
            'eh_janela' => $this->desenhandoComoJanela,
        ]);

        $this->avisarParedeAtualizada();
    }

    public function removerParede(int $paredeId): void
    {
        $this->autorizarMestre();

        $this->mesa()->paredes()->where('id', $paredeId)->delete();

        $this->avisarParedeAtualizada();
    }

    public function limparParedes(): void
    {
        $this->autorizarMestre();

        $this->mesa()->paredes()->delete();

        $this->avisarParedeAtualizada();
    }

    /**
     * Abre/fecha uma porta -- mestre pode a qualquer momento; jogador só
     * se algum token que ele controla estiver perto o bastante (ver
     * jogadorPertoDaPorta()). Portas fechadas bloqueiam linha de visão
     * igual parede comum; abertas, param de bloquear (ver
     * revelarVisaoDoToken()).
     */
    public function alternarPorta(int $paredeId): void
    {
        $mesa = $this->mesa();
        $parede = $mesa->paredes()->findOrFail($paredeId);

        abort_unless($parede->eh_porta, 422);

        if ($this->papel !== 'mestre') {
            abort_unless($this->jogadorPertoDaPorta($mesa, $parede), 403);
        }

        $abrindo = ! $parede->aberta;
        $parede->update(['aberta' => $abrindo]);

        // Abrir a porta remove um bloqueio de visão -- sem isso, o
        // jogador só via o que ficou visível do outro lado depois de
        // mover o token de novo (revelarVisaoDoToken() só rodava em
        // moverToken()). Recalcula a partir da posição ATUAL de cada
        // token que ele controla, igual já acontece ao mover -- mesmo
        // guard de fog_ativo/grid_tipo, e mesmo método (só ADICIONA
        // célula revelada, nunca esconde: fechar a porta de novo não tira
        // nada que já foi visto).
        if ($abrindo && $this->papel !== 'mestre' && $mesa->fog_ativo && $mesa->grid_tipo !== 'sem_grid') {
            $jogador = Auth::user()->jogador;

            if ($jogador) {
                foreach ($mesa->tokens()->where('controlado_por_jogador_id', $jogador->id)->get() as $token) {
                    $this->revelarVisaoDoToken($mesa, (float) $token->pos_x, (float) $token->pos_y);
                }
            }
        }

        $this->avisarParedeAtualizada();
    }

    protected function jogadorPertoDaPorta(MesaVirtual $mesa, MesaParede $parede): bool
    {
        $jogador = Auth::user()->jogador;

        if (! $jogador) {
            return false;
        }

        return $mesa->tokens()
            ->where('controlado_por_jogador_id', $jogador->id)
            ->get()
            ->contains(fn (MesaToken $t) => LinhaDeVisao::distanciaPontoSegmento(
                (float) $t->pos_x, (float) $t->pos_y, $parede->x1, $parede->y1, $parede->x2, $parede->y2
            ) <= self::ALCANCE_PORTA_JOGADOR);
    }

    protected function avisarParedeAtualizada(): void
    {
        try {
            ParedeAtualizada::dispatch($this->sessao->id);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    #[On('echo-private:mesa.{sessao.id},ParedeAtualizada')]
    public function onParedeAtualizada(): void
    {
        // mesma ideia do onTokenMovido() -- só precisa disparar um novo
        // render(), que busca as paredes de novo direto do banco.
    }
}
