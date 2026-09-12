<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Campo extends Model
{
    use HasFactory;

    protected $table = 'campos';

    const TIPO_TEXTO      = 'texto';
    const TIPO_NUMERO     = 'numero';
    const TIPO_LISTA      = 'lista';
    const TIPO_BOOLEANO   = 'booleano';
    const TIPO_DADO       = 'dado';
    // Guarda o id (ou uma lista de ids, se $multiplo) de ModuloConteudo de
    // OUTRO módulo ($referencia_modulo_id) do mesmo sistema, em vez de um
    // valor solto -- ex: campo "Magias Iniciais" numa Classe apontando pros
    // itens de verdade do módulo Magias. Ver docs/decisoes-estruturais.md.
    const TIPO_REFERENCIA = 'referencia';

    // 'modo' é ortogonal a 'tipo' -- tipo é a FORMA do valor, modo é COMO
    // ele é preenchido. Ver a migration add_modo_formula_a_campos e
    // docs/decisoes-estruturais.md.
    const MODO_LIVRE   = 'livre';
    const MODO_FORMULA = 'formula';

    protected $fillable = [
        'modulo_id',
        'nome',
        'tipo',
        'opcoes_json',
        'referencia_modulo_id',
        'multiplo',
        'necessario',
        'ordem',
        'modo',
        'formula',
        'formula_travada',
    ];

    protected function casts(): array
    {
        return [
            'opcoes_json'     => 'array',
            'necessario'      => 'boolean',
            'multiplo'        => 'boolean',
            'formula_travada' => 'boolean',
        ];
    }

    public function ehFormula(): bool
    {
        return $this->modo === self::MODO_FORMULA;
    }

    public function modulo()
    {
        return $this->belongsTo(Modulo::class, 'modulo_id');
    }

    public function referenciaModulo()
    {
        return $this->belongsTo(Modulo::class, 'referencia_modulo_id');
    }

    public function fichascampos()
    {
        return $this->hasMany(FichaCampo::class, 'campo_id');
    }
}
