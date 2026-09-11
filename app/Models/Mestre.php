<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Mestre extends Model
{
    use HasFactory;

    protected $table = 'mestres';

    protected $fillable = [
        'user_id'
    ];


    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function campanhas()
    {
        return $this->hasMany(Campanha::class,'mestre_id');
    }

    public function mesaLayouts()
    {
        return $this->hasMany(MesaLayout::class, 'mestre_id');
    }
}
