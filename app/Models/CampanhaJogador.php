<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CampanhaJogador extends Model
{
    use HasFactory;

    protected $table = 'campanha_jogadores';

    protected $fillable = ['campanha_id', 'jogador_id', 'ficha_id'];


    public function campanha()
    {
        return $this->belongsTo(Campanha::class, 'campanha_id', 'id');
    }

    public function jogador()
    {
        return $this->belongsTo(Jogador::class, 'jogador_id', 'id');
    }

    public function ficha()
    {
        return $this->belongsTo(Ficha::class, 'ficha_id', 'id');
    }

}
