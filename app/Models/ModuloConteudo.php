<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ModuloConteudo extends Model
{
    use HasFactory;

    protected $table = 'modulo_conteudos';

    const VISIBILIDADE_PRIVADO  = 'privado';
    const VISIBILIDADE_CAMPANHA = 'campanha';
    const VISIBILIDADE_PUBLICO  = 'publico';

    protected $fillable = [
        'modulo_id',
        'criador_id',
        'prerequisito_id',
        'nome',
        'descricao',
        'data_json',
        'visibilidade',
    ];

    protected function casts(): array
    {
        return [
            'data_json' => 'array',
        ];
    }

    public function modulo()
    {
        return $this->belongsTo(Modulo::class, 'modulo_id');
    }

    public function criador()
    {
        return $this->belongsTo(Criador::class, 'criador_id');
    }

    public function prerequisito()
    {
        return $this->belongsTo(ModuloConteudo::class, 'prerequisito_id');
    }

    public function dependencias()
    {
        return $this->hasMany(ModuloConteudo::class, 'prerequisito_id');
    }

    public function fichas()
    {
        return $this->belongsToMany(Ficha::class, 'fichas_conteudos')
                    ->withPivot('level', 'extra_data_json');
    }

    // ── Scopes ────────────────────────────────────────────────────────────────

    public function scopePublicos($query)
    {
        return $query->where('visibilidade', self::VISIBILIDADE_PUBLICO);
    }

    public function scopeDoCriador($query, int $criadorId)
    {
        return $query->where('criador_id', $criadorId);
    }

    public function scopeDoModulo($query, string $nomeModulo)
    {
        return $query->whereHas('modulo', fn ($q) => $q->where('nome', $nomeModulo));
    }
}