<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ModuloConteudoPrerequisito extends Model
{
    protected $table = 'modulo_conteudo_prerequisitos';

    const TIPO_TEXTO    = 'texto';
    const TIPO_ITEM     = 'item';
    const TIPO_ATRIBUTO = 'atributo';

    protected $fillable = [
        'conteudo_id',
        'tipo',
        'texto',
        'prerequisito_conteudo_id',
        'atributo',
        'valor_minimo',
        'ordem',
    ];

    public function conteudo()
    {
        return $this->belongsTo(ModuloConteudo::class, 'conteudo_id');
    }

    public function itemPrerequisito()
    {
        return $this->belongsTo(ModuloConteudo::class, 'prerequisito_conteudo_id');
    }

    public function descricaoFormatada(): string
    {
        return match ($this->tipo) {
            self::TIPO_TEXTO    => (string) $this->texto,
            self::TIPO_ITEM     => $this->itemPrerequisito->nome ?? '(item removido)',
            self::TIPO_ATRIBUTO => trim("{$this->atributo} {$this->valor_minimo}"),
            default             => '',
        };
    }
}
