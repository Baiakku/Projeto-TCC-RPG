<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Criador extends Model
{
    use HasFactory;

    protected $table = 'criadores';

    protected $fillable = [
        'user_id',
    ];

    // ── Relacionamentos ──────────────────────────────────────────────────────

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function sistemas()
    {
        return $this->hasMany(Sistema::class, 'criador_id');
    }

    // Sistemas de OUTROS criadores em que este criador colabora (ver
    // Sistema::colaboradores() / Sistema::podeEditarConteudo()).
    public function sistemasColaborando()
    {
        return $this->belongsToMany(Sistema::class, 'sistema_colaboradores', 'criador_id', 'sistema_id');
    }

    // ids de todos os sistemas em que este criador pode mexer no conteúdo --
    // os que ele é dono + os que colabora. Usado nas telas "todos os
    // módulos"/"todo o catálogo" pra não mostrar só o que ele criou.
    public function sistemaIdsEditaveis()
    {
        return $this->sistemas()->pluck('id')
            ->merge($this->sistemasColaborando()->pluck('sistemas.id'))
            ->unique()
            ->values();
    }
}
