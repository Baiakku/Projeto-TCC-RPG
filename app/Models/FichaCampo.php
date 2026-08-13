<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FichaCampo extends Model
{
    use HasFactory;

    protected $table = 'fichas_campos';

    protected $fillable = [
        'ficha_id',
        'campo_id',
        'valor'
    ];

    public function ficha()
    {
        return $this->belongsTo(Ficha::class, 'ficha_id');
    }

    public function campo(){
        return $this->belongsTo(Campo::class, 'campo_id');
    }
}
