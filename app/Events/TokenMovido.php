<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * ShouldBroadcastNow (não ShouldBroadcast) de propósito -- isso manda pro
 * WebSocket na hora, dentro da própria requisição, sem depender de fila
 * (não tem worker de queue rodando nesse projeto). Pra mover token isso é
 * o que importa: latência baixa, não precisa ser confiável/reentregável.
 */
class TokenMovido implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(
        public int $sessaoId,
        public int $tokenId,
        public float $x,
        public float $y,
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
        return [
            'tokenId' => $this->tokenId,
            'x' => $this->x,
            'y' => $this->y,
        ];
    }
}
