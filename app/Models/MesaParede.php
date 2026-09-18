<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Um segmento de parede (x1,y1)-(x2,y2) em unidades de mundo. Bloqueia
 * linha de visão (ver App\Support\LinhaDeVisao/MesaVirtualBoard::
 * revelarVisaoDoToken()) -- exceto quando é uma PORTA (eh_porta=true) e
 * está ABERTA (aberta=true), aí para de bloquear até fechar de novo (ver
 * MesaVirtualBoard::alternarPorta()), ou quando é uma JANELA
 * (eh_janela=true), que nunca bloqueia (sem estado aberta/fechada
 * próprio -- é sempre transparente pra visão). `eh_porta` e `eh_janela`
 * são mutuamente exclusivos (garantido pela UI que cria o segmento, não
 * por constraint de banco). A visibilidade pra jogador vem de graça da
 * ordem de camadas no blade: a parede fica DEBAIXO da névoa, então some
 * quando a célula em cima dela ainda não foi revelada, igual o mapa de
 * fundo.
 */
class MesaParede extends Model
{
    protected $table = 'mesa_paredes';

    protected $fillable = [
        'mesa_id',
        'x1',
        'y1',
        'x2',
        'y2',
        'eh_porta',
        'aberta',
        'eh_janela',
    ];

    protected function casts(): array
    {
        return [
            'x1' => 'float',
            'y1' => 'float',
            'x2' => 'float',
            'y2' => 'float',
            'eh_porta' => 'boolean',
            'aberta' => 'boolean',
            'eh_janela' => 'boolean',
        ];
    }

    public function mesa()
    {
        return $this->belongsTo(MesaVirtual::class, 'mesa_id');
    }
}
