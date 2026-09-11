<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MesaLayoutParede extends Model
{
    protected $table = 'mesa_layout_paredes';

    protected $fillable = [
        'mesa_layout_id',
        'x1',
        'y1',
        'x2',
        'y2',
    ];

    protected function casts(): array
    {
        return [
            'x1' => 'float',
            'y1' => 'float',
            'x2' => 'float',
            'y2' => 'float',
        ];
    }

    public function layout()
    {
        return $this->belongsTo(MesaLayout::class, 'mesa_layout_id');
    }
}
