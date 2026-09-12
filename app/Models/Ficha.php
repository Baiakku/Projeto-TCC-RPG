<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Ficha extends Model
{
    use HasFactory;

    protected $table = 'fichas';

    protected $fillable = [
        'jogador_id',
        'sistema_id',
        'nome',
    ];

    public function jogador()
    {
        return $this->belongsTo(Jogador::class, 'jogador_id');
    }

    public function sistema()
    {
        return $this->belongsTo(Sistema::class, 'sistema_id');
    }

    public function campos()
    {
        return $this->hasMany(FichaCampo::class, 'ficha_id');
    }

    public function conteudos()
    {
        return $this->belongsToMany(ModuloConteudo::class, 'fichas_conteudos')
            ->withPivot('level', 'extra_data_json');
    }

    public function campanhas()
    {
        return $this->belongsToMany(Campanha::class, 'campanha_jogadores', 'ficha_id', 'campanha_id')
            ->withPivot('id', 'jogador_id');
    }

    public function participacoes()
    {
        return $this->hasMany(CampanhaJogador::class, 'ficha_id');
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /**
     * Pega a "classe" atual da ficha procurando, entre os conteúdos escolhidos,
     * o que pertence a um módulo chamado "classes". Usa a coleção já carregada
     * em memória (firstWhere com dot notation) em vez de rodar outra query --
     * por isso é importante ter feito ->with('conteudos.modulo') antes de chamar.
     */
    public function classeAtual(): ?ModuloConteudo
    {
        return $this->conteudos->firstWhere('modulo.nome', 'classes');
    }

    public function racaAtual(): ?ModuloConteudo
    {
        return $this->conteudos->firstWhere('modulo.nome', 'racas');
    }

    /**
     * Nível TOTAL do personagem -- soma o pivot "level" (fichas_conteudos.level)
     * de TODAS as classes escolhidas, não só a primeira (classeAtual() pega só
     * uma, por isso não dá pra reusar aqui: um Guerreiro 3 / Mago 2 precisa
     * somar 5, não travar em 3). Sem nenhuma classe escolhida, mantém o
     * default de 1 (personagem recém-criado ainda "existe" no nível 1).
     */
    public function nivel(): int
    {
        $classes = $this->conteudos->where('modulo.nome', 'classes');

        if ($classes->isEmpty()) {
            return 1;
        }

        return (int) $classes->sum(fn (ModuloConteudo $c) => $c->pivot->level ?? 1);
    }
}
