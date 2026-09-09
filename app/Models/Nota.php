<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Nota extends Model
{
    use HasFactory;

    protected $table = 'notas';

    const VISIBILIDADE_PRIVADA  = 'privada';
    const VISIBILIDADE_JOGADORES = 'jogadores';
    const VISIBILIDADE_MESTRE   = 'mestre';
    const VISIBILIDADE_PUBLICA  = 'publico';

    const CONTEXTO_PESSOAL = 'pessoal';
    const CONTEXTO_MESTRE  = 'mestre';
    const CONTEXTO_JOGADOR = 'jogador';
    const CONTEXTO_CRIADOR = 'criador';

    protected $fillable = [
        'autor_id',
        'campanha_id',
        'parent_id',
        'pasta_id',
        'entidade_id',
        'entidade_type',
        'contexto',
        'titulo',
        'conteudo',
        'tipo',
        'cor',
        'favorita',
        'fixada',
        'arquivada',
        'visibilidade',
    ];

    protected function casts(): array
    {
        return [
            // ADICIONADO: booleanos precisam de cast para funcionar corretamente
            'favorita'  => 'boolean',
            'fixada'    => 'boolean',
            'arquivada' => 'boolean',
        ];
    }

    // ── Relacionamentos ───────────────────────────────────────────────────────

    public function autor()
    {
        return $this->belongsTo(User::class, 'autor_id');
    }

    public function campanha()
    {
        return $this->belongsTo(Campanha::class, 'campanha_id');
    }

    public function pai()
    {
        return $this->belongsTo(Nota::class, 'parent_id');
    }

    public function pasta()
    {
        return $this->belongsTo(NotaPasta::class, 'pasta_id');
    }

    public function filhos()
    {
        return $this->hasMany(Nota::class, 'parent_id');
    }

    public function entidade()
    {
        return $this->morphTo();
    }

    // ── Scopes ────────────────────────────────────────────────────────────────

    public function scopeVisivelParaMestre($query)
    {
        return $query->whereIn('visibilidade', [
            self::VISIBILIDADE_MESTRE,
            self::VISIBILIDADE_JOGADORES,
            self::VISIBILIDADE_PUBLICA,
        ]);
    }

    public function scopeVisivelParaJogador($query)
    {
        return $query->whereIn('visibilidade', [
            self::VISIBILIDADE_JOGADORES,
            self::VISIBILIDADE_PUBLICA,
        ]);
    }

    public function scopeFavoritas($query)
    {
        return $query->where('favorita', true);
    }

    public function scopeFixadas($query)
    {
        return $query->where('fixada', true);
    }

    public function scopeArquivadas($query)
    {
        return $query->where('arquivada', true);
    }

    public function scopeAtivas($query)
    {
        return $query->where('arquivada', false);
    }

    public function scopeDeContexto($query, string $contexto)
    {
        return $query->where('contexto', $contexto);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    public function ehPrivada(): bool
    {
        return $this->visibilidade === self::VISIBILIDADE_PRIVADA;
    }

    public function temFilhos(): bool
    {
        return $this->filhos()->exists();
    }

    public function ehRaiz(): bool
    {
        return is_null($this->parent_id);
    }
}