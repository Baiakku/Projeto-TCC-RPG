<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Aventura extends Model
{
    use HasFactory;

    protected $table = 'aventuras';

    protected $fillable = [
        'sistema_id',
        'autor_id',
        'titulo',
        'resumo',
        'nivel_min',
        'nivel_max',
        'capa',
        'visibilidade',
    ];

    const VISIBILIDADE_PRIVADO   = 'privado';
    const VISIBILIDADE_PUBLICO   = 'publico';

    public function sistema()
    {
        return $this->belongsTo(Sistema::class, 'sistema_id');
    }

    public function autor()
    {
        return $this->belongsTo(User::class, 'autor_id');
    }

    public function capitulos()
    {
        return $this->hasMany(AventuraCapitulo::class, 'aventura_id');
    }
}
