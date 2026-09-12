<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Modulo extends Model
{
    use HasFactory;

    protected $table = 'modulos';

    // 'catalogo': lista de itens que o jogador escolhe (classes, raças,
    // magias, itens...) -- comportamento de sempre. 'ficha': os campos
    // deste módulo aparecem direto na ficha de qualquer personagem do
    // sistema (Força, Vida, CA...), sem virar itens de catálogo. Ver
    // docs/decisoes-estruturais.md.
    const PAPEL_CATALOGO = 'catalogo';
    const PAPEL_FICHA    = 'ficha';

    // Eloquent não relê o default do banco num create() que omite a coluna
    // (fica null em memória até um refresh) -- declarar aqui evita esse
    // gotcha pra quem criar um Modulo sem passar 'papel' explicitamente.
    protected $attributes = [
        'papel' => self::PAPEL_CATALOGO,
    ];

    protected $fillable = [
        'sistema_id',
        'nome',
        'papel',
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

    /**
     * Campos de QUALQUER módulo que referenciam este aqui (Campo::TIPO_REFERENCIA
     * apontando pra cá) -- usado só pra barrar exclusão de um módulo que outro
     * campo depende, com uma mensagem amigável em vez de estourar a FK.
     */
    public function referenciadoPorCampos()
    {
        return $this->hasMany(Campo::class, 'referencia_modulo_id');
    }

    public function ehCatalogo(): bool
    {
        return $this->papel === self::PAPEL_CATALOGO;
    }

    public function ehFicha(): bool
    {
        return $this->papel === self::PAPEL_FICHA;
    }
}
