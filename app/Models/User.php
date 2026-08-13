<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    protected static function booted(): void
    {
        static::created(function (User $user) {
            $user->mestre()->create([]);
            $user->jogador()->create([]);
            $user->criador()->create([]);
        });
    }

        public function mestre()
    {
        return $this->hasOne(Mestre::class, 'user_id');
    }

    public function jogador()
    {
        return $this->hasOne(Jogador::class, 'user_id');
    }

    public function criador()
    {
        return $this->hasOne(Criador::class, 'user_id');
    }

    public function notas()
    {
        return $this->hasMany(Nota::class, 'autor_id');
    }



}
