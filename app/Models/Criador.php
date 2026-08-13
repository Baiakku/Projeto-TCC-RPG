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
}
