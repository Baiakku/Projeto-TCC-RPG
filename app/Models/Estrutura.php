<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Um pedacinho de mapa reutilizável (paredes/portas/janelas relativas a
 * uma origem) que o mestre monta uma vez, fora de qualquer sessão, e
 * depois carimba em qualquer ponto da mesa de uma sessão sua (ver
 * MesaVirtualBoard::posicionarEstrutura()) -- quantas vezes quiser, em
 * quantas sessões diferentes quiser. Diferente de MesaLayout (mapa
 * INTEIRO, troca fundo/grade/todas as paredes/salas de uma vez): uma
 * Estrutura é só um punhado de segmentos, pensada pra ser ADICIONADA ao
 * que já existe, não pra substituir nada.
 */
class Estrutura extends Model
{
    protected $table = 'estruturas';

    protected $attributes = [
        'grid_tipo' => 'quadrado',
        'publico' => false,
    ];

    protected $fillable = [
        'mestre_id',
        'nome',
        'descricao',
        'grid_tipo',
        'publico',
    ];

    protected function casts(): array
    {
        return [
            'publico' => 'boolean',
        ];
    }

    public function mestre()
    {
        return $this->belongsTo(Mestre::class, 'mestre_id');
    }

    public function paredes()
    {
        return $this->hasMany(EstruturaParede::class, 'estrutura_id');
    }

    public function scopePublicos($query)
    {
        return $query->where('publico', true);
    }
}
