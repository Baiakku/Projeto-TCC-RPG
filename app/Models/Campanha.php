<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Campanha extends Model
{
    use HasFactory;

    protected $table = 'campanhas';

    const STATUS_ATIVA     = 'ativa';
    const STATUS_PAUSADA   = 'pausada';
    const STATUS_TERMINADA = 'terminada';

    protected $fillable = [
        'mestre_id',
        'sistema_id',
        'nome',
        'descricao',
        'codigo',
        'status',
    ];

    protected static function booted(): void
    {
        static::creating(function (Campanha $campanha) {
            if (empty($campanha->codigo)) {
                $campanha->codigo = strtoupper(Str::random(8));
            }
        });
    }


    public function mestre()
    {
        return $this->belongsTo(Mestre::class, 'mestre_id');
    }

    public function sistema()
    {
        return $this->belongsTo(Sistema::class, 'sistema_id');
    }

    public function jogadores()
    {
        return $this->belongsToMany(Jogador::class, 'campanha_jogadores', 'campanha_id', 'jogador_id')
        ->withPivot('id', 'ficha_id');
    }

    public function participacoes()
    {
        return $this->hasMany(CampanhaJogador::class, 'campanha_id');
    }

        public function sessoes()
    {
        return $this->hasMany(Sessao::class, 'campanha_id');
    }

    public function notas()
    {
        return $this->hasMany(Nota::class, 'campanha_id');
    }

        // ── Scopes ──────────────────────────────────────────────────────────────

    public function scopeAtivas($query)
    {
        return $query->where('status', self::STATUS_ATIVA);
    }

    // ── Helpers ─────────────────────────────────────────────────────────────

    public function estaAtiva(): bool
    {
        return $this->status === self::STATUS_ATIVA;
    }

}
