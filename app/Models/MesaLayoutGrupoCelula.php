<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MesaLayoutGrupoCelula extends Model
{
    protected $table = 'mesa_layout_grupo_celulas';

    protected $fillable = [
        'grupo_id',
        'cel_x',
        'cel_y',
    ];

    public function grupo()
    {
        return $this->belongsTo(MesaLayoutGrupo::class, 'grupo_id');
    }
}
