<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * ShouldBroadcastNow igual TokenMovido/MensagemEnviada/CombateAtualizado --
 * avisa os outros navegadores conectados na mesa que a névoa de guerra mudou
 * (ativada/desativada, célula revelada/ocultada), pra eles pedirem um novo
 * render() e verem a área liberada em tempo real. Reaproveita o mesmo canal
 * privado "mesa.{sessaoId}".
 */
class FogAtualizada implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(
        public int $sessaoId,
    ) {}

    /**
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("mesa.{$this->sessaoId}")];
    }

    public function broadcastWith(): array
    {
        return [];
    }
}
