<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * ShouldBroadcastNow igual TokenMovido/CombateAtualizado -- avisa quando o
 * status da Sessao muda (preparando/aguardando/em_andamento/encerrado), pra
 * quem está esperando não precisar recarregar a página. Transmite em 2
 * canais porque tem 2 audiências diferentes esperando essa mesma mudança:
 * "mesa.{sessaoId}" (quem já está na mesa virtual, MesaVirtualBoard) e
 * "campanha.{campanhaId}" (quem está só na tela "Minha Campanha", vendo o
 * painel de sessões antes de entrar na mesa -- App\Livewire\Jogador\
 * SessaoPainel, que nem tem uma Sessao carregada ainda pra assinar o canal
 * "mesa.*" dela). Ver docs/decisoes-estruturais.md.
 */
class SessaoStatusAtualizado implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(
        public int $campanhaId,
        public int $sessaoId,
    ) {}

    /**
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel("campanha.{$this->campanhaId}"),
            new PrivateChannel("mesa.{$this->sessaoId}"),
        ];
    }

    public function broadcastWith(): array
    {
        return ['sessaoId' => $this->sessaoId];
    }
}
