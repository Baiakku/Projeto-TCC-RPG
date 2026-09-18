<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EstruturaParede extends Model
{
    protected $table = 'estrutura_paredes';

    protected $fillable = [
        'estrutura_id',
        'x1',
        'y1',
        'x2',
        'y2',
        'eh_porta',
        'eh_janela',
    ];

    protected function casts(): array
    {
        return [
            'x1' => 'float',
            'y1' => 'float',
            'x2' => 'float',
            'y2' => 'float',
            'eh_porta' => 'boolean',
            'eh_janela' => 'boolean',
        ];
    }

    public function estrutura()
    {
        return $this->belongsTo(Estrutura::class, 'estrutura_id');
    }
}
