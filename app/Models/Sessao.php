<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Sessao extends Model
{
    use HasFactory;

    protected $table = 'sessoes';

    // preparando: só o mestre vê/acessa, monta o tabuleiro em privado.
    // aguardando: jogadores já veem e podem entrar na mesa, mas não começou.
    // em_andamento: sessão rolando de verdade.
    // encerrado: finalizada.
    const STATUS_PREPARANDO  = 'preparando';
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

    /**
     * "Abertas" pro jogador: visíveis e possíveis de entrar. Preparando fica
     * de fora de propósito -- é o modo privado do mestre.
     */
    public function scopeAbertas($query)
    {
        return $query->whereIn('status', [self::STATUS_AGUARDANDO, self::STATUS_EM_ANDAMENTO]);
    }

    /**
     * "Ativas" pro mestre: qualquer sessão que ainda não encerrou, incluindo
     * a que está sendo preparada -- só pode ter uma dessas por vez.
     */
    public function scopeAtivasParaMestre($query)
    {
        return $query->whereIn('status', [self::STATUS_PREPARANDO, self::STATUS_AGUARDANDO, self::STATUS_EM_ANDAMENTO]);
    }

    public function estaAberta(): bool
    {
        return in_array($this->status, [self::STATUS_AGUARDANDO, self::STATUS_EM_ANDAMENTO], true);
    }

    public function estaPreparando(): bool
    {
        return $this->status === self::STATUS_PREPARANDO;
    }
}
