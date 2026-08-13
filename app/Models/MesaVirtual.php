<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MesaVirtual extends Model
{
    use HasFactory;

    protected $table = 'mesas_virtuais';

    const GRID_QUADRADO   = 'quadrado';
    const GRID_HEXAGONAL  = 'hexagonal';
    const GRID_SEM_GRID   = 'sem_grid';

    protected $fillable = [
        'sessao_id',
        'nome',
        'grid_tipo',
        'altura',
        'largura',
        'config_json',
    ];

    protected function casts(): array
    {
        return [
            'config_json' => 'array',
        ];
    }

    public function sessao()
    {
        return $this->belongsTo(Sessao::class, 'sessao_id');
    }
}
