<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Jogador extends Model
{
    use HasFactory;

    protected $table = 'jogadores';

    protected $fillable = [
        'user_id'
    ];


    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function fichas()
    {
        return $this->hasMany(Ficha::class, 'jogador_id');
    }

    public function campanhas()
    {
        return $this->belongsToMany(Campanha::class, 'campanha_jogadores', 'jogador_id', 'campanha_id')
        ->withPivot('id', 'ficha_id');
    }

    public function participacoes()
    {
        return $this->hasMany(CampanhaJogador::class, 'jogador_id');
    }

    public function sessoesParticipadas()
    {
        return $this->hasMany(SessaoJogador::class, 'jogador_id');
    }
}
