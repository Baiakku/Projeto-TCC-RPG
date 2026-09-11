<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * ShouldBroadcastNow igual aos outros eventos da mesa -- avisa os outros
 * navegadores conectados que uma parede foi criada/removida, pra eles
 * pedirem um novo render() e verem o desenho atualizado em tempo real.
 */
class ParedeAtualizada implements ShouldBroadcastNow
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
