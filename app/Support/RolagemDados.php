<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Interpreta notação de dado tipo "1d20+5", "2d6-1", "1d20+1d4+3" e rola de
 * verdade (random_int, não é decorativo) -- server-side de propósito, pra
 * ninguém conseguir forjar um resultado mexendo no navegador.
 *
 * Um termo de dado pode opcionalmente terminar em "k[hl]<N>" -- mantém só
 * os N maiores ("kh", keep highest) ou menores ("kl", keep lowest) dados
 * rolados, somando só esses (os outros aparecem no detalhe entre
 * parênteses, mas não contam pro total). Ex: "2d20kh1" é a vantagem
 * clássica de d20 (rola 2, fica com o maior); "2d20kl1" é desvantagem;
 * "4d6kh3" é o "rola 4d6, descarta o menor" comum de geração de atributo.
 * Construído genérico (não é "vantagem"/"desvantagem" só de nome) --
 * qualquer sistema com mecânica de "role N, fique com M" usa a mesma
 * notação. Ver docs/decisoes-estruturais.md.
 */
class RolagemDados
{
    const MAX_TERMOS = 10;
    const MAX_QUANTIDADE_DADOS = 100;
    const MAX_LADOS = 1000;

    // Termo de dado: quantidade opcional + "d" + lados, com um sufixo
    // "k[hl]<N>" (manter maior/menor) opcional -- reaproveitado nos 2
    // pontos que precisam da gramática aditiva completa (ehNotacaoValida()
    // e o regex de validação em rolar()) e no regex de captura por termo.
    const TERMO_DADO = '\d*d\d+(?:k[hl]\d+)?';

    /**
     * Só a sintaxe (regex aditiva) -- sem rolar nada, sem gastar
     * random_int(). Usado por quem precisa confirmar "isso é uma notação
     * válida" antes de decidir se concatena/usa um valor bruto salvo
     * (ex: MesaVirtualBoard::rolarValorFichaToken() checando o campo
     * "dado combinado" antes de somar -- ver docs/decisoes-estruturais.md).
     */
    public static function ehNotacaoValida(string $expressao): bool
    {
        $expr = strtolower(preg_replace('/\s+/', '', $expressao) ?? '');

        return $expr !== '' && preg_match('/^[+-]?('.self::TERMO_DADO.'|\d+)([+-]('.self::TERMO_DADO.'|\d+))*$/', $expr) === 1;
    }

    /**
     * @return array{total: int, detalhes: array, formatado: string}
     */
    public static function rolar(string $expressao): array
    {
        $expr = strtolower(preg_replace('/\s+/', '', $expressao) ?? '');

        if ($expr === '') {
            throw new InvalidArgumentException('Notação de dado inválida. Use algo como 1d20+5 ou 2d6, ou um pool tipo 8d10>=6.');
        }

        // Pool de sucessos (ex: "8d10>=6") -- checado ANTES da gramática
        // aditiva abaixo porque as duas são mutuamente exclusivas por
        // construção ('>'/'=' nunca aparecem na aditiva), sem ambiguidade
        // possível entre as duas notações.
        if (preg_match('/^(\d+)d(\d+)(>=|>)(\d+)$/', $expr, $m)) {
            return self::rolarPool((int) $m[1], (int) $m[2], $m[3], (int) $m[4]);
        }

        if (! preg_match('/^[+-]?('.self::TERMO_DADO.'|\d+)([+-]('.self::TERMO_DADO.'|\d+))*$/', $expr)) {
            throw new InvalidArgumentException('Notação de dado inválida. Use algo como 1d20+5 ou 2d6, ou um pool tipo 8d10>=6.');
        }

        preg_match_all('/([+-]?)('.self::TERMO_DADO.'|\d+)/', $expr, $matches, PREG_SET_ORDER);

        if (count($matches) > self::MAX_TERMOS) {
            throw new InvalidArgumentException('Expressão com termos demais (máximo '.self::MAX_TERMOS.').');
        }

        $total = 0;
        $detalhes = [];

        foreach ($matches as $match) {
            $sinal = $match[1] === '-' ? -1 : 1;
            $termo = $match[2];

            if (str_contains($termo, 'd')) {
                preg_match('/^(\d*)d(\d+)(?:k([hl])(\d+))?$/', $termo, $tm);
                $quantidade = $tm[1] === '' ? 1 : (int) $tm[1];
                $lados = (int) $tm[2];
                $manterTipo = $tm[3] ?? null;
                $manterQtd = isset($tm[4]) ? (int) $tm[4] : null;

                if ($quantidade < 1 || $quantidade > self::MAX_QUANTIDADE_DADOS) {
                    throw new InvalidArgumentException('Quantidade de dados fora do intervalo (1 a '.self::MAX_QUANTIDADE_DADOS.').');
                }

                if ($lados < 2 || $lados > self::MAX_LADOS) {
                    throw new InvalidArgumentException('Dado precisa ter entre 2 e '.self::MAX_LADOS.' lados.');
                }

                if ($manterTipo !== null && ($manterQtd < 1 || $manterQtd > $quantidade)) {
                    throw new InvalidArgumentException("Quantidade a manter (k{$manterTipo}) precisa estar entre 1 e {$quantidade}.");
                }

                $rolagens = [];
                for ($i = 0; $i < $quantidade; $i++) {
                    $rolagens[] = random_int(1, $lados);
                }

                // sem keep-clause: mantém todos (mantidosIndices fica null,
                // igual antes). Com keep-clause: ordena os ÍNDICES pelo
                // VALOR rolado (empate não muda a soma -- só importa quais
                // VALORES entram, não qual dado físico "é" o mantido) e
                // fica só com os N pedidos.
                $mantidosIndices = null;
                $valoresSomados = $rolagens;

                if ($manterTipo !== null) {
                    $indices = array_keys($rolagens);
                    usort($indices, fn ($a, $b) => $manterTipo === 'h'
                        ? $rolagens[$b] <=> $rolagens[$a]
                        : $rolagens[$a] <=> $rolagens[$b]);
                    $mantidosIndices = array_slice($indices, 0, $manterQtd);
                    $valoresSomados = array_map(fn ($i) => $rolagens[$i], $mantidosIndices);
                }

                $total += array_sum($valoresSomados) * $sinal;

                $detalhes[] = [
                    'tipo' => 'dado',
                    'sinal' => $sinal,
                    'quantidade' => $quantidade,
                    'lados' => $lados,
                    'rolagens' => $rolagens,
                    // sempre presentes (nunca omitidas) mesmo quando null --
                    // formatar() lê essas chaves incondicionalmente pra
                    // decidir se marca dados descartados.
                    'manter' => $manterTipo,
                    'manter_quantidade' => $manterQtd,
                    'mantidos_indices' => $mantidosIndices,
                ];
            } else {
                $valor = (int) $termo * $sinal;
                $total += $valor;

                $detalhes[] = ['tipo' => 'fixo', 'sinal' => $sinal, 'valor' => $valor];
            }
        }

        return [
            'total' => $total,
            'detalhes' => $detalhes,
            'formatado' => self::formatar($detalhes, $total),
        ];
    }

    /**
     * Monta algo como "2d6 [4, 6] + 1d4 [3] + 3 = 16" a partir dos detalhes
     * já rolados. Com keep-clause (ex: "2d20kh1"), o rótulo ganha o sufixo
     * de volta (senão a notação "some" do resultado) e os dados
     * DESCARTADOS aparecem entre parênteses -- "2d20kh1 [15, (8)] = 15" --
     * já que o chat renderiza texto puro (sem tachado/HTML possível).
     */
    private static function formatar(array $detalhes, int $total): string
    {
        $partes = [];

        foreach ($detalhes as $i => $d) {
            $prefixoSinal = $d['sinal'] < 0 ? '-' : ($i === 0 ? '' : '+');

            if ($d['tipo'] === 'dado') {
                $rotulo = "{$d['quantidade']}d{$d['lados']}";

                if ($d['manter'] !== null) {
                    $rotulo .= "k{$d['manter']}{$d['manter_quantidade']}";
                    $mantidosSet = array_flip($d['mantidos_indices']);
                    $exibidos = [];
                    foreach ($d['rolagens'] as $idx => $valor) {
                        $exibidos[] = isset($mantidosSet[$idx]) ? (string) $valor : "({$valor})";
                    }
                } else {
                    $exibidos = $d['rolagens'];
                }

                $partes[] = trim("{$prefixoSinal} {$rotulo} [".implode(', ', $exibidos).']');
            } else {
                $partes[] = trim("{$prefixoSinal} ".abs($d['valor']));
            }
        }

        return implode(' ', $partes).' = '.$total;
    }

    /**
     * Pool de sucessos (Vampiro/Shadowrun-style) -- em vez de somar os
     * dados, CONTA quantos bateram o limiar. `total`/`formatado` mantêm o
     * MESMO formato de retorno de rolar() (`total` só passa a SIGNIFICAR
     * "quantidade de sucessos" em vez de "soma" pra essa notação) -- zero
     * mudança em quem já consome o resultado (ChatMensagem, rolarDados(),
     * rolarValorFichaToken()). Sem dados que explodem, sem "1 cancela
     * sucesso", sem limiar padrão por Sistema -- o limiar é digitado na
     * própria notação a cada rolagem, mesmo espírito do resto desta
     * classe. Ver docs/decisoes-estruturais.md.
     */
    private static function rolarPool(int $quantidade, int $lados, string $operador, int $limiar): array
    {
        if ($quantidade < 1 || $quantidade > self::MAX_QUANTIDADE_DADOS) {
            throw new InvalidArgumentException('Quantidade de dados fora do intervalo (1 a '.self::MAX_QUANTIDADE_DADOS.').');
        }

        if ($lados < 2 || $lados > self::MAX_LADOS) {
            throw new InvalidArgumentException('Dado precisa ter entre 2 e '.self::MAX_LADOS.' lados.');
        }

        if ($limiar < 1 || $limiar > $lados) {
            throw new InvalidArgumentException("Limiar de sucesso precisa estar entre 1 e {$lados}.");
        }

        $rolagens = [];
        for ($i = 0; $i < $quantidade; $i++) {
            $rolagens[] = random_int(1, $lados);
        }

        $sucessos = count(array_filter($rolagens, fn ($r) => $operador === '>=' ? $r >= $limiar : $r > $limiar));

        return [
            'total' => $sucessos,
            'detalhes' => [[
                'tipo' => 'pool', 'quantidade' => $quantidade, 'lados' => $lados,
                'operador' => $operador, 'limiar' => $limiar, 'rolagens' => $rolagens, 'sucessos' => $sucessos,
            ]],
            'formatado' => self::formatarPool($quantidade, $lados, $operador, $limiar, $rolagens, $sucessos),
        ];
    }

    /**
     * Monta algo como "8d10 [3, 7, 9, 1, 6, 2, 8, 4] -- 3 sucessos (>=6)".
     */
    private static function formatarPool(int $quantidade, int $lados, string $operador, int $limiar, array $rolagens, int $sucessos): string
    {
        $label = $sucessos === 1 ? 'sucesso' : 'sucessos';

        return "{$quantidade}d{$lados} [".implode(', ', $rolagens)."] -- {$sucessos} {$label} ({$operador}{$limiar})";
    }
}
