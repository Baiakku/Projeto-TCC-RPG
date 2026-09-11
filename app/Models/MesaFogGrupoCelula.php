<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MesaFogGrupoCelula extends Model
{
    protected $table = 'mesa_fog_grupo_celulas';

    protected $fillable = [
        'grupo_id',
        'cel_x',
        'cel_y',
    ];

    public function grupo()
    {
        return $this->belongsTo(MesaFogGrupo::class, 'grupo_id');
    }
}
