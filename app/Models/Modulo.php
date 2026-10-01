<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Modulo extends Model
{
    use HasFactory;

    protected $table = 'modulos';

    // 'catalogo': lista de itens que o jogador escolhe (classes, raças,
    // magias, itens...) -- comportamento de sempre. 'ficha': os campos
    // deste módulo aparecem direto na ficha de qualquer personagem do
    // sistema (Força, Vida, CA...), sem virar itens de catálogo. Ver
    // docs/decisoes-estruturais.md.
    const PAPEL_CATALOGO = 'catalogo';
    const PAPEL_FICHA    = 'ficha';

    // Ortogonal a 'papel' -- só faz sentido em papel=catalogo. Identifica
    // qual papel DENTRO DO CATÁLOGO este módulo tem, pra Ficha::
    // classeAtual()/racaAtual()/nivel() não precisarem mais adivinhar pelo
    // NOME do módulo ('classes'/'racas', convenção antiga e frágil -- ver
    // ehClasse()/ehRaca() abaixo e docs/decisoes-estruturais.md). null =
    // catálogo genérico (magias, itens, talentos...).
    const PAPEL_CATALOGO_CLASSE = 'classe';
    const PAPEL_CATALOGO_RACA   = 'raca';
    const PAPEL_CATALOGO_CONDICAO = 'condicao';

    // Eloquent não relê o default do banco num create() que omite a coluna
    // (fica null em memória até um refresh) -- declarar aqui evita esse
    // gotcha pra quem criar um Modulo sem passar 'papel'/'visivel_para_
    // jogador'/layout_* explicitamente. layout_y fica de fora -- quem cria
    // (ModuloController::store()) sempre calcula e passa esse explicitamente,
    // pra empilhar embaixo dos módulos ficha que já existem (senão todo
    // módulo novo nasceria em y=0, sobrepondo os outros no Layout da Ficha).
    protected $attributes = [
        'papel' => self::PAPEL_CATALOGO,
        'visivel_para_jogador' => true,
        'selecao_unica' => false,
        'layout_x' => 0,
        'layout_largura' => 12,
        'layout_altura' => 3,
    ];

    protected $fillable = [
        'sistema_id',
        'nome',
        'ordem',
        'papel',
        'papel_catalogo',
        'ativo',
        'visivel_para_jogador',
        'selecao_unica',
        'ordenar_conteudo_por_campo_id',
        'config_json',
        'layout_x',
        'layout_y',
        'layout_largura',
        'layout_altura',
    ];

    protected function casts(): array
    {
        return [
            'ativo'                => 'boolean',
            'visivel_para_jogador' => 'boolean',
            'selecao_unica'        => 'boolean',
            'config_json'          => 'array',
            'layout_x'             => 'integer',
            'layout_y'             => 'integer',
            'layout_largura'       => 'integer',
            'layout_altura'        => 'integer',
        ];
    }

    public function sistema()
    {
        return $this->belongsTo(Sistema::class,'sistema_id');
    }

    public function campos()
    {
        return $this->hasMany(Campo::class, 'modulo_id')
                    ->orderBy('ordem');
    }

    public function conteudos()
    {
        return $this->hasMany(ModuloConteudo::class, 'modulo_id');
    }

    public function ordenarConteudoPorCampo()
    {
        return $this->belongsTo(Campo::class, 'ordenar_conteudo_por_campo_id');
    }

    /**
     * Campos de QUALQUER módulo que referenciam este aqui (Campo::TIPO_REFERENCIA
     * apontando pra cá) -- usado só pra barrar exclusão de um módulo que outro
     * campo depende, com uma mensagem amigável em vez de estourar a FK.
     */
    public function referenciadoPorCampos()
    {
        return $this->hasMany(Campo::class, 'referencia_modulo_id');
    }

    public function ehCatalogo(): bool
    {
        return $this->papel === self::PAPEL_CATALOGO;
    }

    public function ehFicha(): bool
    {
        return $this->papel === self::PAPEL_FICHA;
    }

    /**
     * true se este módulo é explicitamente marcado papel_catalogo=classe,
     * OU (sem marcação nenhuma) se o nome é exatamente "classes" --
     * convenção antiga, mantida como fallback pra módulo já existente que
     * o Criador ainda não migrou pro campo explícito (sem backfill
     * automático, ver a migration). Uma marcação explícita SEMPRE vence:
     * só cai pro nome quando papel_catalogo está null.
     */
    public function ehClasse(): bool
    {
        return $this->papel_catalogo === self::PAPEL_CATALOGO_CLASSE
            || ($this->papel_catalogo === null && $this->nome === 'classes');
    }

    public function ehRaca(): bool
    {
        return $this->papel_catalogo === self::PAPEL_CATALOGO_RACA
            || ($this->papel_catalogo === null && $this->nome === 'racas');
    }

    /**
     * Mesmo mecanismo de ehClasse()/ehRaca() (marcação explícita vence;
     * sem marcação, cai pro nome "condicoes" -- convenção já usada pelos
     * seeders de D&D/Krigers/Tormenta desde antes desta marcação existir,
     * por isso o fallback funciona sem precisar de backfill). Usado por
     * App\Livewire\MesaVirtualBoard pra achar qual módulo do sistema lista
     * as condições que podem ser "ligadas" num token (ver
     * docs/decisoes-estruturais.md).
     */
    public function ehCondicao(): bool
    {
        return $this->papel_catalogo === self::PAPEL_CATALOGO_CONDICAO
            || ($this->papel_catalogo === null && $this->nome === 'condicoes');
    }

    /**
     * true só quando o "nível" que o jogador digita ao escolher um item
     * deste módulo (pivot fichas_conteudos.level) realmente alimenta
     * alguma coisa: soma pro nível total do personagem (só módulo
     * classe, ver Ficha::nivel()) ou decide qual linha usar numa tabela
     * por nível (Ficha::variaveisDeConteudosEscolhidos()). Em qualquer
     * outro módulo catálogo (ex: "habilidades" sem nenhum campo modo=
     * tabela) esse nível não é lido em lugar nenhum -- exibir o input
     * mesmo assim só confundia (parecia ligado ao campo "Nível" próprio
     * do item, que é outra coisa, fixa pelo criador). Requer `campos`
     * carregado -- ver FichaEditor::modulosCatalogo().
     */
    public function usaNivelDoItemEscolhido(): bool
    {
        return $this->ehClasse() || $this->campos->contains(fn (Campo $c) => $c->ehTabela());
    }

    /**
     * Ordena uma coleção de ModuloConteudo deste módulo -- por `nome`
     * (padrão de sempre) OU pelo valor de `ordenar_conteudo_por_campo_id`
     * dentro de `data_json` de cada item, se o criador tiver escolhido um
     * (ex: Habilidades por "Nível" em vez de alfabético). Ordenação em
     * memória de propósito, não em SQL -- `data_json` é uma coluna JSON,
     * e um catálogo é sempre pequeno o bastante (dezenas de itens, não
     * milhares) pra isso não pesar; evita ficar refém de sintaxe de JSON
     * diferente por banco (SQLite/MySQL/Postgres). Requer
     * `ordenarConteudoPorCampo` carregado (ou null) -- ver os locais que
     * chamam isso (FichaEditor, MesaVirtualBoard).
     *
     * @param  \Illuminate\Support\Collection<int, ModuloConteudo>  $conteudos
     * @return \Illuminate\Support\Collection<int, ModuloConteudo>
     */
    public function ordenarConteudos($conteudos)
    {
        $campo = $this->ordenarConteudoPorCampo;

        if (! $campo) {
            return $conteudos->sortBy('nome', SORT_NATURAL | SORT_FLAG_CASE)->values();
        }

        return $conteudos->sortBy(fn (ModuloConteudo $c) => $this->valorOrdenavel($c, $campo))->values();
    }

    /**
     * Agrupa uma coleção de ModuloConteudo em seções -- uma por valor
     * distinto de `ordenar_conteudo_por_campo_id` (ex: "Nivel: 1",
     * "Nivel: 2", ...), pra montar `<optgroup>` no seletor de "escolher
     * item" e separar visualmente um catálogo grande (ex: Habilidades por
     * nível). Sem campo configurado, devolve UM grupo só sob a chave `''`
     * (string vazia, NUNCA `null` -- chave de array/Collection em PHP
     * converte `null` pra `''` sozinho, então usar `''` de propósito evita
     * confundir na hora de comparar) -- sinaliza "sem seção" pra quem
     * consome decidir renderizar uma lista plana em vez de um único
     * `<optgroup>` sem nome (ver ficha-editor.blade.php). Item sem valor
     * preenchido cai no grupo "Sem {nome do campo}", sempre por último
     * (mesmo critério de ordenação de valorOrdenavel()); dentro de cada
     * seção, os itens ficam em ordem alfabética.
     *
     * @param  \Illuminate\Support\Collection<int, ModuloConteudo>  $conteudos
     * @return \Illuminate\Support\Collection<string, \Illuminate\Support\Collection<int, ModuloConteudo>>
     */
    public function agruparConteudosEmSecoes($conteudos)
    {
        $campo = $this->ordenarConteudoPorCampo;

        if (! $campo) {
            return collect(['' => $this->ordenarConteudos($conteudos)]);
        }

        return $conteudos
            ->groupBy(function (ModuloConteudo $c) use ($campo) {
                $valor = $c->data_json[$campo->id] ?? null;

                return ($valor === null || $valor === '') ? "Sem {$campo->nome}" : "{$campo->nome}: {$valor}";
            })
            ->sortBy(fn ($itens) => $this->valorOrdenavel($itens->first(), $campo))
            ->map(fn ($itens) => $itens->sortBy('nome', SORT_NATURAL | SORT_FLAG_CASE)->values());
    }

    /**
     * Valor comparável de $conteudo pro campo de ordenação/seção --
     * numérico de verdade se o campo for tipo=numero, string nos outros
     * casos. Sem valor preenchido, vai pro FIM (não pro início -- 0/''
     * furaria a fila). Compartilhado por ordenarConteudos() e
     * agruparConteudosEmSecoes(), pra não duplicar esse critério.
     */
    private function valorOrdenavel(ModuloConteudo $conteudo, Campo $campo)
    {
        $valor = $conteudo->data_json[$campo->id] ?? null;

        if ($valor === null || $valor === '') {
            return $campo->tipo === Campo::TIPO_NUMERO ? PHP_FLOAT_MAX : "\u{10FFFF}";
        }

        return $campo->tipo === Campo::TIPO_NUMERO ? (float) $valor : (string) $valor;
    }
}
