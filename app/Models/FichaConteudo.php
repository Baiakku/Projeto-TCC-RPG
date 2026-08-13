<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FichaConteudo extends Model
{
    use HasFactory;

    protected $table = 'fichas_conteudos';

    protected $fillable = [
        'ficha_id',
        'modulo_conteudo_id',
        'level',
        'extra_data_json',
    ];

    protected function casts(): array
    {
        return [
            'extra_data_json' => 'array',
        ];
    }

    public function ficha()
    {
        return $this->belongsTo(Ficha::class, 'ficha_id');
    }

    public function conteudo()
    {
        return $this->belongsTo(ModuloConteudo::class, 'modulo_conteudo_id');
    }
}
