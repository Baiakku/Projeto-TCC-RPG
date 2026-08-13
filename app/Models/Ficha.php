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
     * Nível é o pivot "level" do conteúdo de classe (fichas_conteudos.level) --
     * mesma coluna usada pra multiclasse, só que aqui olhamos a classe principal.
     */
    public function nivel(): int
    {
        return $this->classeAtual()?->pivot->level ?? 1;
    }
}
