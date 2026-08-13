<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Sistema extends Model
{
    use HasFactory;

    protected $table = 'sistemas';

    protected $fillable = [
        'criador_id',
        'sistema_base_id',
        'nome',
        'descricao',
        'publico',
    ];

    protected function casts(): array
    {
        return [
            'publico' => 'boolean',
        ];
    }

    // ── Relacionamentos ──────────────────────────────────────────────────────

    public function criador()
    {
        return $this->belongsTo(Criador::class, 'criador_id');
    }

    // Faltava: a coluna sistema_base_id já existia na migration e no $fillable,
    // mas nunca tinha o relacionamento correspondente -- por isso "Baseado em: X"
    // não tinha como funcionar no painel.
    public function sistemaBase()
    {
        return $this->belongsTo(Sistema::class, 'sistema_base_id');
    }

    public function derivados()
    {
        return $this->hasMany(Sistema::class, 'sistema_base_id');
    }

    public function modulos()
    {
        return $this->hasMany(Modulo::class, 'sistema_id');
    }

    public function modulosAtivos()
    {
        return $this->hasMany(Modulo::class, 'sistema_id')
                    ->where('ativo', true);
    }

    // hasManyThrough: conta/lista os ModuloConteudo (itens de catálogo) de TODOS
    // os módulos deste sistema, sem precisar buscar módulo por módulo na mão.
    // 'sistema_id' é a FK em modulos que aponta pra cá; 'modulo_id' é a FK em
    // modulo_conteudos que aponta pro módulo.
    public function conteudos()
    {
        return $this->hasManyThrough(ModuloConteudo::class, Modulo::class, 'sistema_id', 'modulo_id');
    }

    public function campanhas()
    {
        return $this->hasMany(Campanha::class, 'sistema_id');
    }

    public function fichas()
    {
        return $this->hasMany(Ficha::class, 'sistema_id');
    }

    // ── Scopes ──────────────────────────────────────────────────────────────

    public function scopePublicos($query)
    {
        return $query->where('publico', true);
    }
}
