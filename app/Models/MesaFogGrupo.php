<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Um "atalho" nomeado pra um conjunto de células da névoa (ex: "Casa",
 * "Sala de estar") -- o mestre monta a seleção uma vez e depois revela ou
 * oculta tudo de uma vez só, em vez de pintar célula por célula toda sessão.
 * Guarda só a FORMA (quais células fazem parte do grupo); o estado real de
 * revelado/oculto de cada célula continua em MesaFogCelula, independente.
 */
class MesaFogGrupo extends Model
{
    protected $table = 'mesa_fog_grupos';

    protected $fillable = [
        'mesa_id',
        'nome',
    ];

    public function mesa()
    {
        return $this->belongsTo(MesaVirtual::class, 'mesa_id');
    }

    public function celulas()
    {
        return $this->hasMany(MesaFogGrupoCelula::class, 'grupo_id');
    }
}
