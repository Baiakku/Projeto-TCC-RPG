<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class AventuraCapitulo extends Model
{
    use HasFactory;

    protected $table = 'aventura_capitulos';

    protected $fillable = [
        'aventura_id',
        'titulo',
        'conteudo',
        'ordem',
    ];

    public function aventura()
    {
        return $this->belongsTo(Aventura::class, 'aventura_id');
    }
}
