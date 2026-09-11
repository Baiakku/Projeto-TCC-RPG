<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Uma célula de 1x1 unidade de mundo já revelada pelo mestre (a ausência de
 * registro pra uma célula significa que ela está oculta) -- independe do
 * grid_tipo da mesa (quadrado, hexagonal ou livre), sempre usa esse quadrado
 * de tamanho 1 como unidade da névoa.
 */
class MesaFogCelula extends Model
{
    protected $table = 'mesa_fog_celulas';

    protected $fillable = [
        'mesa_id',
        'cel_x',
        'cel_y',
    ];

    public function mesa()
    {
        return $this->belongsTo(MesaVirtual::class, 'mesa_id');
    }
}
