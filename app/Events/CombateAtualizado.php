<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * ShouldBroadcastNow igual TokenMovido/MensagemEnviada -- avisa os outros
 * navegadores conectados na mesa que a iniciativa/rodada mudou, pra eles
 * pedirem um novo render() e verem a ordem/turno atualizados sem precisar
 * recarregar a página. Reaproveita o mesmo canal privado "mesa.{sessaoId}".
 */
class CombateAtualizado implements ShouldBroadcastNow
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
