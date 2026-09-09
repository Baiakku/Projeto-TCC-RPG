<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NotaPasta extends Model
{
    protected $table = 'nota_pastas';

    protected $fillable = [
        'autor_id',
        'parent_id',
        'nome',
        'cor',
    ];

    public function autor()
    {
        return $this->belongsTo(User::class, 'autor_id');
    }

    public function pai()
    {
        return $this->belongsTo(NotaPasta::class, 'parent_id');
    }

    public function subpastas()
    {
        return $this->hasMany(NotaPasta::class, 'parent_id');
    }

    public function notas()
    {
        return $this->hasMany(Nota::class, 'pasta_id');
    }
}
