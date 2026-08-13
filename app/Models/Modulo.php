<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Modulo extends Model
{
    use HasFactory;

    protected $table = 'modulos';

    protected $fillable = [
        'sistema_id',
        'nome',
        'ativo',
        'config_json',
    ];

    protected function casts(): array
    {
        return [
            'ativo'      => 'boolean',
            'config_json' => 'array',
        ];
    }

    public function sistema()
    {
        return $this->belongsTo(Sistema::class,'sistema_id');
    }

    public function campos()
    {
        return $this->hasMany(Campo::class, 'modulo_id')
                    ->orderBy('ordem');
    }

    public function conteudos()
    {
        return $this->hasMany(ModuloConteudo::class, 'modulo_id');
    }
}
