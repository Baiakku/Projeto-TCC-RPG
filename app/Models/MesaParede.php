<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Um segmento de parede (x1,y1)-(x2,y2) em unidades de mundo -- puramente
 * estrutural/visual (não bloqueia line-of-sight, só marca o desenho do
 * ambiente). A visibilidade pra jogador vem de graça da ordem de camadas no
 * blade: a parede fica DEBAIXO da névoa, então some quando a célula em cima
 * dela ainda não foi revelada, igual o mapa de fundo.
 */
class MesaParede extends Model
{
    protected $table = 'mesa_paredes';

    protected $fillable = [
        'mesa_id',
        'x1',
        'y1',
        'x2',
        'y2',
    ];

    protected function casts(): array
    {
        return [
            'x1' => 'float',
            'y1' => 'float',
            'x2' => 'float',
            'y2' => 'float',
        ];
    }

    public function mesa()
    {
        return $this->belongsTo(MesaVirtual::class, 'mesa_id');
    }
}
