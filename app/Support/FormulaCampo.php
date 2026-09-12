<?php

namespace App\Support;

use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Avalia uma fórmula matemática simples sobre nomes de outros campos --
 * usado por Campo::MODO_FORMULA (ver docs/decisoes-estruturais.md). NÃO é
 * eval() nem chama nenhum interpretador de linguagem de verdade: só
 * reconhece números, + - * /, comparação (== != < <= > >=), parênteses e
 * um punhado de funções (piso/teto/min/max/se) -- suficiente pra
 * "modificador de atributo", "soma de bônus", "CA final" e "só soma bônus
 * de proficiência se for treinado" e nada além disso, de propósito (mesma
 * filosofia defensiva de App\Support\RolagemDados: limites explícitos,
 * nunca confiar irrestritamente em texto que o Criador escreveu).
 *
 * Esta classe não sabe de onde vêm os valores das referências -- quem
 * chama passa um resolvedor (callable) que recebe o nome já normalizado e
 * devolve o valor numérico, ou lança InvalidArgumentException se o nome
 * for desconhecido/ambíguo. Isso mantém FormulaCampo pura (fácil de testar
 * isolada, com um mapa fixo) enquanto quem realmente sabe resolver
 * dependência entre campos -- inclusive fórmula que referencia outra
 * fórmula, com detecção de ciclo -- é o App\Support\ResolvedorFormulaCampos.
 */
class FormulaCampo
{
    const MAX_EXPRESSAO_LENGTH = 500;

    const FUNCOES = ['piso', 'teto', 'min', 'max', 'se'];

    /**
     * Normaliza um nome de Campo pra usar como referência dentro de uma
     * fórmula -- minúsculo, sem acento, espaço/pontuação vira "_". Campo
     * ->nome é texto livre ("Bônus de Proficiência"), mas o tokenizador da
     * fórmula só reconhece identificadores [a-z0-9_]+; "Bônus de
     * Proficiência" fica "bonus_de_proficiencia". O Criador escreve o nome
     * do campo do jeito que quiser dentro da fórmula (com espaço/acento/
     * maiúscula) -- essa normalização acontece dos dois lados (no texto da
     * fórmula, via tokenizar(), e no nome de cada Campo candidato, por quem
     * monta o mapa de resolução) antes de comparar.
     */
    public static function normalizarNome(string $nome): string
    {
        $slug = strtolower(Str::ascii(trim($nome)));
        $slug = preg_replace('/[^a-z0-9_]+/', '_', $slug) ?? '';

        return trim($slug, '_');
    }

    /**
     * Atalho pra quando os valores já estão todos disponíveis num mapa
     * simples (sem precisar resolver dependência entre fórmulas) -- é o
     * caso comum nos testes e em qualquer uso que não seja o
     * ResolvedorFormulaCampos.
     *
     * @param  array<string, float>  $valores  nome já normalizado => valor
     */
    public static function avaliarComMapa(string $expressao, array $valores): float
    {
        return self::avaliar($expressao, function (string $nome) use ($valores) {
            if (! array_key_exists($nome, $valores)) {
                throw new InvalidArgumentException("Fórmula referencia um campo desconhecido: '{$nome}'.");
            }

            return $valores[$nome];
        });
    }

    /**
     * @param  callable(string): float  $resolverNome  recebe o nome já
     *         normalizado (ver normalizarNome()) referenciado na fórmula e
     *         devolve o valor numérico, ou lança InvalidArgumentException
     *         (nome desconhecido, ambíguo, referência circular etc. --
     *         quem decide a mensagem exata é o resolvedor, não esta classe)
     *
     * @throws InvalidArgumentException expressão vazia/longa demais,
     *         caractere inválido, sintaxe malformada, divisão por zero, ou
     *         qualquer exceção que $resolverNome lançar (propagada como
     *         está).
     */
    public static function avaliar(string $expressao, callable $resolverNome): float
    {
        if (trim($expressao) === '') {
            throw new InvalidArgumentException('Fórmula vazia.');
        }

        if (mb_strlen($expressao) > self::MAX_EXPRESSAO_LENGTH) {
            throw new InvalidArgumentException('Fórmula longa demais (máximo '.self::MAX_EXPRESSAO_LENGTH.' caracteres).');
        }

        $tokens = self::tokenizar($expressao);
        $pos = 0;
        $resultado = self::parseComparacao($tokens, $pos, $resolverNome);

        if ($pos !== count($tokens)) {
            $sobrando = $tokens[$pos]['texto'] ?? '?';

            throw new InvalidArgumentException("Fórmula inválida perto de '{$sobrando}'.");
        }

        return $resultado;
    }

    /**
     * @return list<array{tipo: string, texto: string}>
     */
    private static function tokenizar(string $expressao): array
    {
        // strtolower(Str::ascii(...)) de propósito -- mesma normalização de
        // normalizarNome(), assim "Destreza" na fórmula bate com o nome
        // normalizado "destreza" do campo, sem o Criador precisar escrever
        // o slug exato na mão.
        $normalizada = strtolower(Str::ascii($expressao));
        $tokens = [];
        $offset = 0;
        $tamanho = strlen($normalizada);

        while ($offset < $tamanho) {
            $resto = substr($normalizada, $offset);

            if (preg_match('/^\s+/', $resto, $m)) {
                $offset += strlen($m[0]);
                continue;
            }

            if (preg_match('/^\d+(\.\d+)?/', $resto, $m)) {
                $tokens[] = ['tipo' => 'numero', 'texto' => $m[0]];
                $offset += strlen($m[0]);
                continue;
            }

            if (preg_match('/^[a-z_][a-z0-9_]*/', $resto, $m)) {
                $tokens[] = ['tipo' => 'nome', 'texto' => $m[0]];
                $offset += strlen($m[0]);
                continue;
            }

            // operador de 2 caracteres ANTES do de 1 -- senão "==" tokenizaria
            // como dois "=" soltos (que nem são um token válido sozinho).
            if (preg_match('/^(==|!=|<=|>=)/', $resto, $m)) {
                $tokens[] = ['tipo' => $m[0], 'texto' => $m[0]];
                $offset += strlen($m[0]);
                continue;
            }

            if (preg_match('/^[+\-*\/(),<>]/', $resto, $m)) {
                $tokens[] = ['tipo' => $m[0], 'texto' => $m[0]];
                $offset += strlen($m[0]);
                continue;
            }

            throw new InvalidArgumentException("Caractere inválido na fórmula: '{$resto[0]}'.");
        }

        return $tokens;
    }

    /**
     * comparacao := expressao (('=='|'!='|'<'|'<='|'>'|'>=') expressao)?
     *
     * Sem encadeamento -- "1 < 2 < 3" não tem um segundo operador de
     * comparação válido depois (mesma regra do C), só UMA comparação por
     * expressão. Resultado é 1.0 (verdadeiro) ou 0.0 (falso) -- mesma
     * convenção que ResolvedorFormulaCampos já usa pra ler campo booleano,
     * então o resultado de uma comparação pode ser usado direto como
     * argumento de se() ou em qualquer conta.
     */
    private static function parseComparacao(array $tokens, int &$pos, callable $resolverNome): float
    {
        $esquerda = self::parseExpressao($tokens, $pos, $resolverNome);

        if (! isset($tokens[$pos]) || ! in_array($tokens[$pos]['tipo'], ['==', '!=', '<', '<=', '>', '>='], true)) {
            return $esquerda;
        }

        $op = $tokens[$pos]['tipo'];
        $pos++;
        $direita = self::parseExpressao($tokens, $pos, $resolverNome);

        $verdadeiro = match ($op) {
            '==' => $esquerda == $direita,
            '!=' => $esquerda != $direita,
            '<' => $esquerda < $direita,
            '<=' => $esquerda <= $direita,
            '>' => $esquerda > $direita,
            '>=' => $esquerda >= $direita,
        };

        return $verdadeiro ? 1.0 : 0.0;
    }

    /** expressao := termo (('+'|'-') termo)* */
    private static function parseExpressao(array $tokens, int &$pos, callable $resolverNome): float
    {
        $valor = self::parseTermo($tokens, $pos, $resolverNome);

        while (isset($tokens[$pos]) && in_array($tokens[$pos]['tipo'], ['+', '-'], true)) {
            $op = $tokens[$pos]['tipo'];
            $pos++;
            $direita = self::parseTermo($tokens, $pos, $resolverNome);
            $valor = $op === '+' ? $valor + $direita : $valor - $direita;
        }

        return $valor;
    }

    /** termo := fator (('*'|'/') fator)* */
    private static function parseTermo(array $tokens, int &$pos, callable $resolverNome): float
    {
        $valor = self::parseFator($tokens, $pos, $resolverNome);

        while (isset($tokens[$pos]) && in_array($tokens[$pos]['tipo'], ['*', '/'], true)) {
            $op = $tokens[$pos]['tipo'];
            $pos++;
            $direita = self::parseFator($tokens, $pos, $resolverNome);

            if ($op === '/') {
                if ($direita === 0.0) {
                    throw new InvalidArgumentException('Divisão por zero na fórmula.');
                }

                $valor /= $direita;
            } else {
                $valor *= $direita;
            }
        }

        return $valor;
    }

    /** fator := numero | funcao | nome | '(' expressao ')' | '-' fator */
    private static function parseFator(array $tokens, int &$pos, callable $resolverNome): float
    {
        if (! isset($tokens[$pos])) {
            throw new InvalidArgumentException('Fórmula incompleta.');
        }

        $token = $tokens[$pos];

        if ($token['tipo'] === '-') {
            $pos++;

            return -self::parseFator($tokens, $pos, $resolverNome);
        }

        if ($token['tipo'] === '(') {
            $pos++;
            $valor = self::parseComparacao($tokens, $pos, $resolverNome);
            self::esperar($tokens, $pos, ')');

            return $valor;
        }

        if ($token['tipo'] === 'numero') {
            $pos++;

            return (float) $token['texto'];
        }

        if ($token['tipo'] === 'nome') {
            $nome = $token['texto'];
            $pos++;

            if (isset($tokens[$pos]) && $tokens[$pos]['tipo'] === '(') {
                return self::parseFuncao($nome, $tokens, $pos, $resolverNome);
            }

            return $resolverNome($nome);
        }

        throw new InvalidArgumentException("Fórmula inválida perto de '{$token['texto']}'.");
    }

    private static function parseFuncao(string $nome, array $tokens, int &$pos, callable $resolverNome): float
    {
        if (! in_array($nome, self::FUNCOES, true)) {
            throw new InvalidArgumentException("Função desconhecida na fórmula: '{$nome}'. Use piso, teto, min, max ou se.");
        }

        self::esperar($tokens, $pos, '(');

        $argumentos = [self::parseComparacao($tokens, $pos, $resolverNome)];

        while (isset($tokens[$pos]) && $tokens[$pos]['tipo'] === ',') {
            $pos++;
            $argumentos[] = self::parseComparacao($tokens, $pos, $resolverNome);
        }

        self::esperar($tokens, $pos, ')');

        if (in_array($nome, ['min', 'max'], true) && count($argumentos) < 2) {
            throw new InvalidArgumentException("Função '{$nome}' precisa de pelo menos 2 argumentos.");
        }

        if ($nome === 'se' && count($argumentos) !== 3) {
            throw new InvalidArgumentException("Função 'se' precisa de exatamente 3 argumentos: se(condição, se_verdadeiro, se_falso).");
        }

        // 'se': avalia os TRÊS argumentos sempre (igual min/max avaliam
        // todos os deles) -- não é um "se" preguiçoso que pula o ramo não
        // escolhido. Ex: se(destreza > 15, 1, algo_que_da_erro) ainda
        // lança o erro de "algo_que_da_erro", mesmo quando a condição é
        // verdadeira e esse ramo nunca seria usado no resultado final.
        // Fazer isso de verdade preguiçoso exigiria separar esta classe em
        // duas fases (analisar tudo primeiro, avaliar depois) em vez do
        // parse-e-avalia-junto atual -- desproporcional pro que foi
        // pedido. Ver o teste que trava esse comportamento de propósito.
        return match ($nome) {
            'piso' => floor($argumentos[0]),
            'teto' => ceil($argumentos[0]),
            'min' => min($argumentos),
            'max' => max($argumentos),
            'se' => $argumentos[0] != 0.0 ? $argumentos[1] : $argumentos[2],
        };
    }

    private static function esperar(array $tokens, int &$pos, string $tipoEsperado): void
    {
        if (! isset($tokens[$pos]) || $tokens[$pos]['tipo'] !== $tipoEsperado) {
            throw new InvalidArgumentException("Fórmula inválida: esperava '{$tipoEsperado}'.");
        }

        $pos++;
    }
}
