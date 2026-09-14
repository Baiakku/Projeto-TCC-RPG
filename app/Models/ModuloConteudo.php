<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class ModuloConteudo extends Model
{
    use HasFactory;

    protected $table = 'modulo_conteudos';

    const VISIBILIDADE_PRIVADO  = 'privado';
    const VISIBILIDADE_CAMPANHA = 'campanha';
    const VISIBILIDADE_PUBLICO  = 'publico';

    protected $fillable = [
        'modulo_id',
        'criador_id',
        'nome',
        'descricao',
        'data_json',
        'visibilidade',
    ];

    protected function casts(): array
    {
        return [
            'data_json' => 'array',
        ];
    }

    public function modulo()
    {
        return $this->belongsTo(Modulo::class, 'modulo_id');
    }

    public function criador()
    {
        return $this->belongsTo(Criador::class, 'criador_id');
    }

    public function prerequisitos()
    {
        return $this->hasMany(ModuloConteudoPrerequisito::class, 'conteudo_id')->orderBy('ordem');
    }

    /**
     * Outros conteúdos que apontam este aqui como pré-requisito (tipo "item")
     * -- usado pra impedir excluir um item que outros dependem.
     */
    public function usadoComoPrerequisitoEm()
    {
        return $this->hasMany(ModuloConteudoPrerequisito::class, 'prerequisito_conteudo_id');
    }

    public function fichas()
    {
        return $this->belongsToMany(Ficha::class, 'fichas_conteudos')
                    ->withPivot('level', 'extra_data_json');
    }

    /**
     * Pré-requisitos deste conteúdo que $ficha ainda não cumpre --
     * usado por FichaEditor::adicionarConteudo() pra travar a escolha de
     * conteúdo sem os pré-requisitos (ver docs/decisoes-estruturais.md).
     * tipo=texto nunca entra aqui (prosa livre, GM-adjudicada, não é
     * verificável automaticamente -- fica só como aviso informativo).
     */
    public function prerequisitosNaoAtendidosPor(Ficha $ficha): Collection
    {
        return $this->prerequisitos->reject(fn (ModuloConteudoPrerequisito $p) => $this->prerequisitoAtendidoPor($p, $ficha));
    }

    private function prerequisitoAtendidoPor(ModuloConteudoPrerequisito $p, Ficha $ficha): bool
    {
        return match ($p->tipo) {
            ModuloConteudoPrerequisito::TIPO_TEXTO => true,
            ModuloConteudoPrerequisito::TIPO_ITEM => $ficha->conteudos()->where('modulo_conteudo_id', $p->prerequisito_conteudo_id)->exists(),
            // ?? PHP_INT_MAX fecha o gate por padrão se valor_minimo
            // ficar null por algum motivo (nunca deveria -- já é exigido
            // por ConteudoController::regrasPrerequisitos() -- mas null
            // vira 0 na comparação numérica do PHP, o que abriria o gate
            // à toa em vez de travar).
            ModuloConteudoPrerequisito::TIPO_ATRIBUTO => ($ficha->valorAtributoPorNome((string) $p->atributo) ?? -INF) >= ($p->valor_minimo ?? PHP_INT_MAX),
            default => true,
        };
    }

    // ── Scopes ────────────────────────────────────────────────────────────────

    public function scopePublicos($query)
    {
        return $query->where('visibilidade', self::VISIBILIDADE_PUBLICO);
    }

    public function scopeDoCriador($query, int $criadorId)
    {
        return $query->where('criador_id', $criadorId);
    }

    public function scopeDoModulo($query, string $nomeModulo)
    {
        return $query->whereHas('modulo', fn ($q) => $q->where('nome', $nomeModulo));
    }
}