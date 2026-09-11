<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Um layout de mesa reutilizável, guardado pelo mestre FORA de qualquer
 * campanha/sessão -- grid, fundo, paredes e "salas" (grupos de célula) que
 * ele monta uma vez e depois carrega em qualquer sessão futura (dele ou,
 * se $publico, de qualquer outro mestre). Nunca guarda nada de estado de
 * jogo em andamento (token, névoa revelada, combate, chat) -- só a
 * estrutura estática do mapa.
 */
class MesaLayout extends Model
{
    protected $table = 'mesa_layouts';

    // Eloquent não relê o valor padrão do banco depois de um create() que
    // omite a coluna (o model em memória fica com null, não com o default
    // da migration) -- declarar aqui garante 'quadrado'/false mesmo pra
    // quem criar um MesaLayout sem passar esses dois campos.
    protected $attributes = [
        'grid_tipo' => 'quadrado',
        'publico' => false,
    ];

    protected $fillable = [
        'mestre_id',
        'nome',
        'descricao',
        'grid_tipo',
        'imagem_fundo',
        'config_json',
        'publico',
    ];

    protected function casts(): array
    {
        return [
            'config_json' => 'array',
            'publico' => 'boolean',
        ];
    }

    public function mestre()
    {
        return $this->belongsTo(Mestre::class, 'mestre_id');
    }

    public function paredes()
    {
        return $this->hasMany(MesaLayoutParede::class, 'mesa_layout_id');
    }

    public function grupos()
    {
        return $this->hasMany(MesaLayoutGrupo::class, 'mesa_layout_id');
    }

    public function scopePublicos($query)
    {
        return $query->where('publico', true);
    }
}
