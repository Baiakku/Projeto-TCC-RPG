<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Mestre extends Model
{
    use HasFactory;

    protected $table = 'mestres';

    protected $fillable = [
        'user_id'
    ];


    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function campanhas()
    {
        return $this->hasMany(Campanha::class,'mestre_id');
    }

    public function mesaLayouts()
    {
        return $this->hasMany(MesaLayout::class, 'mestre_id');
    }

    public function estruturas()
    {
        return $this->hasMany(Estrutura::class, 'mestre_id');
    }

    // Sessão mais recente que ainda não encerrou, de QUALQUER campanha desse
    // mestre (inclui "preparando", que é o modo privado antes de abrir pra
    // jogadores) -- usada pra montar um atalho "Sessão Ativa" no menu
    // lateral, visível em qualquer tela do mestre, não só dentro da mesa.
    public function sessaoAtiva()
    {
        return Sessao::whereHas('campanha', fn ($q) => $q->where('mestre_id', $this->id))
            ->ativasParaMestre()
            ->with('campanha:id,nome')
            ->latest('updated_at')
            ->first();
    }
}
