<?php

namespace App\Livewire\Concerns;

use App\Events\CombateAtualizado;
use App\Models\MesaToken;
use App\Models\MesaVirtual;
use Livewire\Attributes\On;

/**
 * Rastreador de iniciativa e rodadas de combate. Extraído de
 * App\Livewire\MesaVirtualBoard (ver docs/decisoes-estruturais.md,
 * 2026-10-09) -- faz parte da MESMA classe/instância (trait, não um
 * objeto à parte), só vive num arquivo próprio por assunto. Precisa de
 * `mesa()`/`autorizarMestre()`/`fecharPaineisLaterais()` (classe
 * principal). `moverTurno()` também é chamado de fora (GerenciaTokens::
 * removerToken(), ao apagar quem está no turno atual).
 */
trait GerenciaCombate
{
    public bool $editandoIniciativa = false;

    /**
     * Clicar no ícone de novo com o painel já aberto FECHA ele (toggle) --
     * mesmo padrão em todo iniciarXxx() que abre painel lateral, ver
     * GerenciaLayoutDaMesa::iniciarEdicaoLayout().
     */
    public function iniciarEdicaoIniciativa(): void
    {
        $this->autorizarMestre();
        $jaAberto = $this->editandoIniciativa;
        $this->fecharPaineisLaterais();
        $this->editandoIniciativa = ! $jaAberto;
    }

    /**
     * Define (ou apaga, passando null/vazio) a iniciativa de um token --
     * quem não tem iniciativa definida fica de fora do rastreador. Se for
     * a iniciativa de quem está no turno agora e ela for apagada, passa a
     * vez sozinho pro próximo, pra não deixar o combate "travado" nele.
     */
    public function definirIniciativa(int $tokenId, $valor): void
    {
        $this->autorizarMestre();

        $mesa = $this->mesa();
        $token = MesaToken::where('mesa_id', $mesa->id)->findOrFail($tokenId);

        $iniciativa = ($valor === null || $valor === '') ? null : max(-999, min(999, (int) $valor));
        $token->update(['iniciativa' => $iniciativa]);

        if ($iniciativa === null && $mesa->combate_ativo && $mesa->combate_turno_token_id === $token->id) {
            $this->moverTurno($mesa, 1);
        }

        $this->avisarCombateAtualizado();
    }

    public function iniciarCombate(): void
    {
        $this->autorizarMestre();

        $mesa = $this->mesa();
        $ordem = $mesa->ordemIniciativa();

        if ($ordem->isEmpty()) {
            return;
        }

        $mesa->update([
            'combate_ativo' => true,
            'combate_rodada' => 1,
            'combate_turno_token_id' => $ordem->first()->id,
        ]);

        $this->avisarCombateAtualizado();
    }

    public function encerrarCombate(): void
    {
        $this->autorizarMestre();

        $this->mesa()->update([
            'combate_ativo' => false,
            'combate_rodada' => 1,
            'combate_turno_token_id' => null,
        ]);

        $this->avisarCombateAtualizado();
    }

    public function avancarTurno(): void
    {
        $this->autorizarMestre();

        $mesa = $this->mesa();
        abort_unless($mesa->combate_ativo, 422);

        $this->moverTurno($mesa, 1);
        $this->avisarCombateAtualizado();
    }

    public function voltarTurno(): void
    {
        $this->autorizarMestre();

        $mesa = $this->mesa();
        abort_unless($mesa->combate_ativo, 422);

        $this->moverTurno($mesa, -1);
        $this->avisarCombateAtualizado();
    }

    /**
     * Anda $direcao posições (1 = próximo, -1 = anterior) na ordem de
     * iniciativa atual. Passar do fim pro começo soma uma rodada; voltar do
     * começo pro fim tira uma (nunca deixa a rodada ficar menor que 1). A
     * ordem é sempre reconsultada na hora -- se o mestre mudar uma
     * iniciativa no meio do combate, o "quem está no turno" continua sendo
     * o mesmo token (âncora por id, não por posição na lista).
     */
    protected function moverTurno(MesaVirtual $mesa, int $direcao): void
    {
        $ordem = $mesa->ordemIniciativa();

        if ($ordem->isEmpty()) {
            $mesa->update(['combate_turno_token_id' => null]);

            return;
        }

        $indiceAtual = $ordem->search(fn (MesaToken $t) => $t->id === $mesa->combate_turno_token_id);
        $indiceAtual = $indiceAtual === false ? 0 : $indiceAtual;

        $total = $ordem->count();
        $novoIndice = $indiceAtual + $direcao;
        $rodada = $mesa->combate_rodada;

        if ($novoIndice >= $total) {
            $novoIndice = 0;
            $rodada++;
        } elseif ($novoIndice < 0) {
            $novoIndice = $total - 1;
            $rodada = max(1, $rodada - 1);
        }

        $mesa->update([
            'combate_turno_token_id' => $ordem[$novoIndice]->id,
            'combate_rodada' => $rodada,
        ]);
    }

    protected function avisarCombateAtualizado(): void
    {
        try {
            CombateAtualizado::dispatch($this->sessao->id);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    #[On('echo-private:mesa.{sessao.id},CombateAtualizado')]
    public function onCombateAtualizado(): void
    {
        // mesma ideia do onTokenMovido() -- só precisa disparar um novo
        // render(), que busca o estado do combate de novo direto do banco.
    }
}
