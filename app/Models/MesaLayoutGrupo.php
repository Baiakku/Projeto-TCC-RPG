<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Uma "sala"/área nomeada dentro de um layout salvo -- vira um
 * App\Models\MesaFogGrupo (com as mesmas células) quando o layout é
 * carregado numa mesa de sessão de verdade.
 */
class MesaLayoutGrupo extends Model
{
    protected $table = 'mesa_layout_grupos';

    protected $fillable = [
        'mesa_layout_id',
        'nome',
    ];

    public function layout()
    {
        return $this->belongsTo(MesaLayout::class, 'mesa_layout_id');
    }

    public function celulas()
    {
        return $this->hasMany(MesaLayoutGrupoCelula::class, 'grupo_id');
    }
}
