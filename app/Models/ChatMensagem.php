<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ChatMensagem extends Model
{
    protected $table = 'chat_mensagens';

    const TIPO_MENSAGEM = 'mensagem';
    const TIPO_ROLAGEM   = 'rolagem';

    protected $fillable = [
        'sessao_id',
        'autor_user_id',
        'autor_nome',
        'autor_tipo',
        'tipo',
        'texto',
        'rolagem_total',
        'oculta',
    ];

    protected function casts(): array
    {
        return [
            'oculta' => 'boolean',
        ];
    }

    public function sessao()
    {
        return $this->belongsTo(Sessao::class, 'sessao_id');
    }

    public function autor()
    {
        return $this->belongsTo(User::class, 'autor_user_id');
    }

    public function ehRolagem(): bool
    {
        return $this->tipo === self::TIPO_ROLAGEM;
    }
}
