<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Sessao extends Model
{
    use HasFactory;

    protected $table = 'sessoes';

    const STATUS_AGUARDANDO   = 'aguardando';
    const STATUS_EM_ANDAMENTO = 'em_andamento';
    const STATUS_ENCERRADO    = 'encerrado';

    protected $fillable = [
        'campanha_id',
        'nome',
        'status',
        'codigo_acesso',
        'comecou_em'
    ];

    protected function casts(): array
    {
        return [
            'comecou_em' => 'datetime',
        ];
    }


    public function campanha()
    {
        return $this->belongsTo(Campanha::class, 'campanha_id');
    }

    public function participantes()
    {
        return $this->hasMany(SessaoJogador::class, 'sessao_id');
    }

    public function mesa()
    {
        return $this->hasOne(MesaVirtual::class, 'sessao_id');
    }

    public function scopeAbertas($query)
    {
        return $query->whereIn('status', [self::STATUS_AGUARDANDO, self::STATUS_EM_ANDAMENTO]);
    }

    public function estaAberta(): bool
    {
        return in_array($this->status, [self::STATUS_AGUARDANDO, self::STATUS_EM_ANDAMENTO], true);
    }
}
