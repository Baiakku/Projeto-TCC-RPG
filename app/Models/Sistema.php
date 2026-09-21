<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Sistema extends Model
{
    use HasFactory;

    protected $table = 'sistemas';

    protected $fillable = [
        'criador_id',
        'sistema_base_id',
        'nome',
        'descricao',
        'publico',
    ];

    protected function casts(): array
    {
        return [
            'publico' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Sistema $sistema) {
            if (empty($sistema->codigo_colaboracao)) {
                $sistema->codigo_colaboracao = strtoupper(Str::random(8));
            }
        });
    }

    // ── Relacionamentos ──────────────────────────────────────────────────────

    public function criador()
    {
        return $this->belongsTo(Criador::class, 'criador_id');
    }

    // Além do dono (criador_id), outros criadores podem colaborar num mesmo
    // sistema -- entram usando o codigo_colaboracao (ver podeEditarConteudo()).
    public function colaboradores()
    {
        return $this->belongsToMany(Criador::class, 'sistema_colaboradores', 'sistema_id', 'criador_id');
    }

    // Faltava: a coluna sistema_base_id já existia na migration e no $fillable,
    // mas nunca tinha o relacionamento correspondente -- por isso "Baseado em: X"
    // não tinha como funcionar no painel.
    public function sistemaBase()
    {
        return $this->belongsTo(Sistema::class, 'sistema_base_id');
    }

    public function derivados()
    {
        return $this->hasMany(Sistema::class, 'sistema_base_id');
    }

    public function modulos()
    {
        return $this->hasMany(Modulo::class, 'sistema_id')
                    ->orderBy('ordem');
    }

    public function modulosAtivos()
    {
        return $this->hasMany(Modulo::class, 'sistema_id')
                    ->where('ativo', true);
    }

    // hasManyThrough: conta/lista os ModuloConteudo (itens de catálogo) de TODOS
    // os módulos deste sistema, sem precisar buscar módulo por módulo na mão.
    // 'sistema_id' é a FK em modulos que aponta pra cá; 'modulo_id' é a FK em
    // modulo_conteudos que aponta pro módulo.
    public function conteudos()
    {
        return $this->hasManyThrough(ModuloConteudo::class, Modulo::class, 'sistema_id', 'modulo_id');
    }

    public function campanhas()
    {
        return $this->hasMany(Campanha::class, 'sistema_id');
    }

    public function fichas()
    {
        return $this->hasMany(Ficha::class, 'sistema_id');
    }

    // ── Scopes ──────────────────────────────────────────────────────────────

    public function scopePublicos($query)
    {
        return $query->where('publico', true);
    }

    // ── Permissões de colaboração ────────────────────────────────────────────
    // Dono pode tudo (inclui gerenciar colaboradores, renomear e excluir o
    // sistema). Colaborador pode criar/editar/excluir módulos, campos e
    // conteúdo do catálogo -- mas não mexe nas configurações do sistema em si
    // nem na lista de colaboradores, isso continua exclusivo do dono.

    public function ehDono(?int $criadorId): bool
    {
        return $criadorId !== null && $this->criador_id === $criadorId;
    }

    public function ehColaborador(?int $criadorId): bool
    {
        return $criadorId !== null && $this->colaboradores()->where('criadores.id', $criadorId)->exists();
    }

    public function podeEditarConteudo(?int $criadorId): bool
    {
        return $this->ehDono($criadorId) || $this->ehColaborador($criadorId);
    }
}
