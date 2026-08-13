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
}
