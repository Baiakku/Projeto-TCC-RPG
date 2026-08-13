<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Campo extends Model
{
    use HasFactory;

    protected $table = 'campos';

    const TIPO_TEXTO     = 'texto';
    const TIPO_NUMERO    = 'numero';
    const TIPO_LISTA     = 'lista';
    const TIPO_BOOLEANO  = 'booleano';
    const TIPO_DADO     = 'dado';

    protected $fillable = [
        'modulo_id',
        'nome',
        'tipo',
        'opcoes_json',
        'necessario',
        'ordem',
    ];

    protected function casts(): array
    {
        return [
            'opcoes_json' => 'array',
            'necessario'     => 'boolean',
        ];
    }

    public function modulo()
    {
        return $this->belongsTo(Modulo::class, 'modulo_id');
    }

    public function fichascampos()
    {
        return $this->hasMany(FichaCampo::class, 'campo_id');
    }
}
