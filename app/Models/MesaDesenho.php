<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Marcação livre na mesa virtual: régua de área (linha/cone/círculo, pra
 * conferir alcance de magia/habilidade) ou traço de desenho livre -- ao
 * contrário de MesaParede, pode ser criada por MESTRE OU JOGADOR (ver
 * MesaVirtualBoard::criarDesenho()). Formato de 'dados' por 'tipo', sempre
 * em unidades de mundo (mesmo sistema de coordenadas de tokens/paredes):
 *
 * - linha:   {x1, y1, x2, y2, largura}
 * - cone:    {origemX, origemY, alvoX, alvoY} (ângulo fixo de 90°, decidido
 *            no cliente -- não guardado aqui)
 * - circulo: {origemX, origemY, raio}
 * - livre:   {pontos: [{x, y}, ...]} (capado em 300 pontos ao salvar)
 *
 * A geometria de "quais tokens estão dentro" roda inteiramente no cliente
 * (JS), não aqui -- este model só guarda/retransmite a forma.
 */
class MesaDesenho extends Model
{
    protected $table = 'mesa_desenhos';

    protected $fillable = [
        'mesa_id',
        'autor_user_id',
        'autor_nome',
        'autor_tipo',
        'tipo',
        'dados',
        'persistente',
    ];

    protected function casts(): array
    {
        return [
            'dados' => 'array',
            'persistente' => 'boolean',
        ];
    }

    public function mesa()
    {
        return $this->belongsTo(MesaVirtual::class, 'mesa_id');
    }

    public function autor()
    {
        return $this->belongsTo(User::class, 'autor_user_id');
    }
}
