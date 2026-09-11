<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * ShouldBroadcastNow igual TokenMovido -- manda pro WebSocket na hora, sem
 * depender de fila. Reaproveita o mesmo canal privado "mesa.{sessaoId}" já
 * usado pra sincronizar token, então não precisa mexer em routes/channels.php.
 */
class MensagemEnviada implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(
        public int $sessaoId,
        public int $mensagemId,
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
        return ['mensagemId' => $this->mensagemId];
    }
}
