<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MesaVirtual extends Model
{
    use HasFactory;

    protected $table = 'mesas_virtuais';

    const GRID_QUADRADO   = 'quadrado';
    const GRID_HEXAGONAL  = 'hexagonal';
    const GRID_SEM_GRID   = 'sem_grid';

    // Altura (ponta-a-ponta) de um hexágono "pointy-top" regular cuja
    // largura (lado-a-lado) é 1 -- constante geométrica (2/sqrt(3)),
    // independente de qualquer configuração. ESPACAMENTO_LINHA_HEX é a
    // distância entre os centros de duas linhas vizinhas (75% da altura,
    // porque hexágonos vizinhos se encaixam um no espaço do outro).
    const ALTURA_HEX = 1.1547005383792517;
    const ESPACAMENTO_LINHA_HEX = 0.8660254037844386;

    protected $fillable = [
        'sessao_id',
        'nome',
        'grid_tipo',
        'largura',
        'altura',
        'imagem_fundo',
        'config_json',
        'combate_ativo',
        'combate_rodada',
        'combate_turno_token_id',
        'fog_ativo',
    ];

    protected function casts(): array
    {
        return [
            'config_json'    => 'array',
            'combate_ativo'  => 'boolean',
            'combate_rodada' => 'integer',
            'fog_ativo'      => 'boolean',
        ];
    }

    public function sessao()
    {
        return $this->belongsTo(Sessao::class, 'sessao_id');
    }

    public function tokens()
    {
        return $this->hasMany(MesaToken::class, 'mesa_id')->orderBy('ordem');
    }

    public function turnoAtual()
    {
        return $this->belongsTo(MesaToken::class, 'combate_turno_token_id');
    }

    public function fogCelulas()
    {
        return $this->hasMany(MesaFogCelula::class, 'mesa_id');
    }

    public function fogGrupos()
    {
        return $this->hasMany(MesaFogGrupo::class, 'mesa_id');
    }

    public function paredes()
    {
        return $this->hasMany(MesaParede::class, 'mesa_id');
    }

    public function desenhos()
    {
        return $this->hasMany(MesaDesenho::class, 'mesa_id');
    }

    /**
     * Tokens participando do rastreador de iniciativa (quem tem $iniciativa
     * definida), do maior pro menor -- empate desempata pelo id (quem
     * entrou primeiro no combate vem primeiro), pra ordem nunca mudar
     * sozinha sem motivo entre uma chamada e outra.
     */
    public function ordemIniciativa()
    {
        return $this->tokens()
            ->whereNotNull('iniciativa')
            ->get()
            ->sort(fn (MesaToken $a, MesaToken $b) => $b->iniciativa <=> $a->iniciativa ?: $a->id <=> $b->id)
            ->values();
    }

    /**
     * Acha a célula mais próxima do ponto (x, y), em "unidades de mundo"
     * (1 unidade = 1 célula, sem limite de tamanho pra nenhum lado -- a
     * mesa é um plano infinito) e devolve o centro dela. No layout livre
     * não existe célula nenhuma, então devolve o próprio ponto sem travar
     * em lugar nenhum.
     *
     * $tamanho é quantas células o token ocupa (1=normal, 2=grande, ...).
     * Só importa pro grid quadrado -- veja celulaQuadrada().
     */
    public function celulaMaisProxima(float $x, float $y, int $tamanho = 1): array
    {
        return match ($this->grid_tipo) {
            self::GRID_QUADRADO  => $this->celulaQuadrada($x, $y, $tamanho),
            self::GRID_HEXAGONAL => $this->celulaHexagonal($x, $y),
            default => ['x' => $x, 'y' => $y],
        };
    }

    /**
     * Tamanho ÍMPAR (1x1, 3x3...) encaixa no CENTRO de uma célula -- tem
     * sempre uma célula "do meio" pra ancorar. Tamanho PAR (2x2, 4x4...)
     * não tem célula do meio, então encaixa numa INTERSEÇÃO da grade (o
     * canto onde 4 células se encontram); um token daquele tamanho,
     * desenhado centralizado nesse ponto, cobre exatamente NxN quadrados
     * inteiros com as bordas caindo em cima das linhas -- em vez de ficar
     * deslocado meia célula, que é o que dava a impressão de "não parece
     * estar certo" pra criaturas grandes.
     */
    protected function celulaQuadrada(float $x, float $y, int $tamanho = 1): array
    {
        if ($tamanho % 2 === 0) {
            return ['x' => round($x), 'y' => round($y)];
        }

        $col = floor($x);
        $row = floor($y);

        return [
            'x' => $col + 0.5,
            'y' => $row + 0.5,
        ];
    }

    /**
     * Grade hexagonal "odd-r" (linhas ímpares deslocadas meia célula pra
     * direita), com hexágonos regulares (largura 1, altura ALTURA_HEX) --
     * é a mesma geometria usada pro desenho da grade em CSS, então o
     * token sempre encaixa bem no centro visual do hexágono.
     */
    protected function celulaHexagonal(float $x, float $y): array
    {
        $row = (int) round($y / self::ESPACAMENTO_LINHA_HEX - 0.5);
        $offset = ($row % 2 !== 0) ? 0.5 : 0;
        $col = (int) round($x - $offset - 0.5);

        return [
            'x' => $col + 0.5 + $offset,
            'y' => $row * self::ESPACAMENTO_LINHA_HEX + (self::ALTURA_HEX / 2),
        ];
    }

    /**
     * true se o footprint do token (centro +/- metade do tamanho) cabe
     * INTEIRO dentro do limite largura/altura desta mesa -- não só o
     * ponto central, senão um token grande encostando na borda contaria
     * como "dentro" mesmo com metade dele pra fora. Sem largura/altura
     * definidos (null), sempre true -- mesa continua infinita por padrão
     * (ver docs/decisoes-estruturais.md).
     */
    public function dentroDoLimite(float $x, float $y, int $tamanho = 1): bool
    {
        $meio = $tamanho / 2;

        if ($this->largura !== null && ($x - $meio < 0 || $x + $meio > $this->largura)) {
            return false;
        }

        if ($this->altura !== null && ($y - $meio < 0 || $y + $meio > $this->altura)) {
            return false;
        }

        return true;
    }

    /**
     * Empurra (x, y) pra dentro do limite largura/altura desta mesa, se
     * precisar -- usado ao criar/mover/redimensionar um token (clamp
     * silencioso, sem rejeitar a ação) e na opção "mover pra borda mais
     * próxima" do aviso de tokens fora do limite (ver
     * GerenciaLayoutDaMesa). Sem limite definido, devolve (x, y) sem
     * mexer.
     */
    public function clampDentroDoLimite(float $x, float $y, int $tamanho = 1): array
    {
        $meio = $tamanho / 2;

        if ($this->largura !== null) {
            $x = max($meio, min($this->largura - $meio, $x));
        }

        if ($this->altura !== null) {
            $y = max($meio, min($this->altura - $meio, $y));
        }

        return ['x' => $x, 'y' => $y];
    }
}
