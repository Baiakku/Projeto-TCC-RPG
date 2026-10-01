<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MesaToken extends Model
{
    protected $table = 'mesa_tokens';

    protected $fillable = [
        'mesa_id',
        'nome',
        'cor',
        'tamanho',
        'iniciativa',
        'imagem',
        'ficha_id',
        'modulo_conteudo_id',
        'atributos_json',
        'controlado_por_jogador_id',
        'pos_x',
        'pos_y',
        'visivel',
        'ordem',
    ];

    protected function casts(): array
    {
        return [
            'pos_x'          => 'float',
            'pos_y'          => 'float',
            'visivel'        => 'boolean',
            'iniciativa'     => 'integer',
            'atributos_json' => 'array',
        ];
    }

    public function mesa()
    {
        return $this->belongsTo(MesaVirtual::class, 'mesa_id');
    }

    public function ficha()
    {
        return $this->belongsTo(Ficha::class, 'ficha_id');
    }

    public function moduloConteudo()
    {
        return $this->belongsTo(ModuloConteudo::class, 'modulo_conteudo_id');
    }

    public function controladoPor()
    {
        return $this->belongsTo(Jogador::class, 'controlado_por_jogador_id');
    }

    /**
     * Condições (Envenenado, Atordoado...) ligadas a este token -- itens de
     * verdade do módulo Modulo::ehCondicao() do sistema da campanha, nunca
     * uma cópia (diferente de atributos_json de um token "criatura");
     * remover a condição do catálogo também some ela de qualquer token que
     * a tinha, via cascadeOnDelete da FK. Ver docs/decisoes-estruturais.md.
     */
    public function condicoes()
    {
        return $this->belongsToMany(ModuloConteudo::class, 'mesa_token_condicoes', 'mesa_token_id', 'modulo_conteudo_id');
    }

    /**
     * Token "criatura" referencia um item do catálogo -- atributos_json é a
     * cópia editável desse token, independente do item original.
     */
    public function ehCriatura(): bool
    {
        return $this->modulo_conteudo_id !== null;
    }

    /**
     * Token "personagem" referencia a Ficha de um jogador -- diferente de
     * criatura, NÃO copia nada pra atributos_json (a ficha é a única fonte
     * de verdade); editar durante o combate escreve direto nas
     * FichaCampo da própria ficha (ver App\Models\Ficha::ajustarValorAtual()
     * e docs/decisoes-estruturais.md).
     */
    public function ehPersonagem(): bool
    {
        return $this->ficha_id !== null;
    }

    public function podeSerMovidoPor(User $user): bool
    {
        if ($user->mestre && $this->mesa->sessao->campanha->mestre_id === $user->mestre->id) {
            return true;
        }

        return $user->jogador && $this->controlado_por_jogador_id === $user->jogador->id;
    }
}
