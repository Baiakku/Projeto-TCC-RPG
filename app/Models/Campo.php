<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Campo extends Model
{
    use HasFactory;

    protected $table = 'campos';

    const TIPO_TEXTO      = 'texto';
    const TIPO_NUMERO     = 'numero';
    const TIPO_LISTA      = 'lista';
    const TIPO_BOOLEANO   = 'booleano';
    const TIPO_DADO       = 'dado';
    // Guarda o id (ou uma lista de ids, se $multiplo) de ModuloConteudo de
    // OUTRO módulo ($referencia_modulo_id) do mesmo sistema, em vez de um
    // valor solto -- ex: campo "Magias Iniciais" numa Classe apontando pros
    // itens de verdade do módulo Magias. Ver docs/decisoes-estruturais.md.
    const TIPO_REFERENCIA = 'referencia';

    // 'modo' é ortogonal a 'tipo' -- tipo é a FORMA do valor, modo é COMO
    // ele é preenchido. Ver as migrations add_modo_formula_a_campos /
    // add_modo_orcamento_a_campos e docs/decisoes-estruturais.md.
    const MODO_LIVRE    = 'livre';
    const MODO_FORMULA  = 'formula';
    // Só faz sentido com tipo=referencia + multiplo=true -- o jogador
    // escolhe vários itens de um catálogo, e a soma do custo de cada um
    // (ver orcamento_campo_custo_id) não pode passar de orcamento_maximo.
    const MODO_ORCAMENTO = 'orcamento';
    // Só faz sentido com tipo=numero num módulo papel=catalogo (oposto de
    // orcamento/rastreia_atual, que exigem papel=ficha) -- o valor de cada
    // item não é um número solto, é uma tabela nível=>valor (guardada em
    // ModuloConteudo.data_json, não numa coluna nova aqui -- ver
    // App\Support\TabelaPorNivel e docs/decisoes-estruturais.md).
    const MODO_TABELA = 'tabela';

    // Largura do campo na ficha, em colunas de um grid de 12 -- primeiro
    // passo do "layout da ficha" (ver docs/decisoes-estruturais.md,
    // 2026-09-21 e 2026-09-25). Desde o editor visual (arrastar/redimensionar,
    // mesmo dia) quem MEXE na largura é o próprio grid -- estas constantes
    // continuam valendo só como sugestão de largura inicial pra um campo
    // recém-criado (ver larguraPadraoParaTipo()), não como opções de um
    // <select> (removido).
    const LARGURA_QUARTO       = 3;
    const LARGURA_TERCO        = 4;
    const LARGURA_METADE       = 6;
    const LARGURA_DOIS_TERCOS  = 8;
    const LARGURA_TRES_QUARTOS = 9;
    const LARGURA_INTEIRA      = 12;

    protected $fillable = [
        'modulo_id',
        'nome',
        'tipo',
        'opcoes_json',
        'referencia_modulo_id',
        'multiplo',
        'necessario',
        'ordem',
        'largura',
        'posicao_x',
        'posicao_y',
        'altura',
        'modo',
        'formula',
        'formula_travada',
        'orcamento_maximo',
        'orcamento_campo_custo_id',
        'rastreia_atual',
        'quantificavel',
        'dado_combinado_id',
    ];

    protected function casts(): array
    {
        return [
            'opcoes_json'     => 'array',
            'necessario'      => 'boolean',
            'multiplo'        => 'boolean',
            'formula_travada' => 'boolean',
            'rastreia_atual'  => 'boolean',
            'quantificavel'   => 'boolean',
            'largura'         => 'integer',
            'posicao_x'       => 'integer',
            'posicao_y'       => 'integer',
            'altura'          => 'integer',
        ];
    }

    /**
     * @return array<int, string> largura => rótulo -- usado só de referência
     *                            (não existe mais um <select> pra isso).
     */
    public static function larguras(): array
    {
        return [
            self::LARGURA_QUARTO       => '1/4 da linha',
            self::LARGURA_TERCO        => '1/3 da linha',
            self::LARGURA_METADE       => 'Metade da linha',
            self::LARGURA_DOIS_TERCOS  => '2/3 da linha',
            self::LARGURA_TRES_QUARTOS => '3/4 da linha',
            self::LARGURA_INTEIRA      => 'Linha inteira',
        ];
    }

    /**
     * Sugestão de largura ao CRIAR um campo (posição/tamanho inicial no
     * editor visual -- o criador arrasta/redimensiona depois à vontade).
     * Evita todo campo novo nascer apertado em 1/4 quando o tipo pede mais
     * espaço (ex: texto livre).
     */
    public static function larguraPadraoParaTipo(string $tipo): int
    {
        return match ($tipo) {
            self::TIPO_TEXTO => self::LARGURA_INTEIRA,
            self::TIPO_REFERENCIA => self::LARGURA_METADE,
            self::TIPO_LISTA, self::TIPO_DADO => self::LARGURA_TERCO,
            default => self::LARGURA_QUARTO, // numero, booleano
        };
    }

    public function ehFormula(): bool
    {
        return $this->modo === self::MODO_FORMULA;
    }

    public function ehOrcamento(): bool
    {
        return $this->modo === self::MODO_ORCAMENTO;
    }

    public function ehTabela(): bool
    {
        return $this->modo === self::MODO_TABELA;
    }

    public function modulo()
    {
        return $this->belongsTo(Modulo::class, 'modulo_id');
    }

    public function referenciaModulo()
    {
        return $this->belongsTo(Modulo::class, 'referencia_modulo_id');
    }

    public function orcamentoCampoCusto()
    {
        return $this->belongsTo(Campo::class, 'orcamento_campo_custo_id');
    }

    // Reverso de orcamentoCampoCusto() -- usado só pra travar a exclusão de
    // um Campo que outro Campo usa como fonte de custo de orçamento (ver
    // CamposManager::excluir()), mesmo padrão de
    // Modulo::referenciadoPorCampos().
    public function referenciadoComoCustoPor()
    {
        return $this->hasMany(Campo::class, 'orcamento_campo_custo_id');
    }

    // Só faz sentido em tipo=dado -- ao rolar este campo pelo token
    // "personagem" da mesa virtual, soma o valor DESTE OUTRO campo junto
    // (ver MesaVirtualBoard::rolarValorFichaToken() e
    // docs/decisoes-estruturais.md).
    public function dadoCombinado()
    {
        return $this->belongsTo(Campo::class, 'dado_combinado_id');
    }

    // Reverso de dadoCombinado() -- só pra travar a exclusão (ver
    // CamposManager::excluir()), mesmo padrão de referenciadoComoCustoPor().
    public function combinadoPor()
    {
        return $this->hasMany(Campo::class, 'dado_combinado_id');
    }

    public function fichascampos()
    {
        return $this->hasMany(FichaCampo::class, 'campo_id');
    }
}
