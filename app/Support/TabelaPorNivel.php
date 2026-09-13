<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Tabela de progressão por nível -- Campo::MODO_TABELA guarda um mapa
 * nível => valor (ex: espaços de magia de nível 1 por nível de
 * personagem/classe: {"1":2,"3":3,"5":4}). Função DEGRAU: o valor num
 * nível qualquer é o da maior chave <= esse nível ("sobe" no nível
 * definido, segura até o próximo) -- é assim que praticamente toda
 * tabela de progressão de d20 funciona (espaços de magia, features
 * desbloqueadas etc.), não precisa preencher todo nível.
 *
 * Classe pura, sem estado, sem banco -- mesmo espírito de FormulaCampo/
 * RolagemDados. Não sabe nada de Campo/Ficha/ModuloConteudo.
 */
class TabelaPorNivel
{
    /**
     * "1:2, 3:3, 5:4" -> [1 => 2.0, 3 => 3.0, 5 => 4.0]. String vazia (ou
     * só espaços) -> []. Nível duplicado -- o último da string vence
     * (mesmo espírito permissivo de CamposManager::parseOpcoes(), que
     * também não valida duplicata).
     *
     * @throws InvalidArgumentException se algum segmento não tiver
     *         exatamente um ":", o nível não for inteiro >= 1, ou o valor
     *         não for numérico.
     */
    public static function parse(string $texto): array
    {
        $texto = trim($texto);

        if ($texto === '') {
            return [];
        }

        $tabela = [];

        foreach (explode(',', $texto) as $segmento) {
            $segmento = trim($segmento);

            if ($segmento === '') {
                continue;
            }

            $partes = explode(':', $segmento);

            if (count($partes) !== 2) {
                throw new InvalidArgumentException("Entrada inválida: '{$segmento}' (esperado \"nível:valor\").");
            }

            [$nivelTexto, $valorTexto] = array_map('trim', $partes);

            if (! ctype_digit($nivelTexto) || (int) $nivelTexto < 1) {
                throw new InvalidArgumentException("Nível inválido: '{$nivelTexto}' (precisa ser um inteiro >= 1).");
            }

            if (! is_numeric($valorTexto)) {
                throw new InvalidArgumentException("Valor inválido pro nível {$nivelTexto}: '{$valorTexto}' (precisa ser numérico).");
            }

            $tabela[(int) $nivelTexto] = (float) $valorTexto;
        }

        return $tabela;
    }

    /**
     * Inverso de parse() -- "1:2, 3:3, 5:4", ordenado por nível
     * ascendente. Usado pra pré-preencher o input ao editar um item já
     * salvo (formatar(parse($x)) reproduz uma forma canônica de $x).
     */
    public static function formatar(array $tabela): string
    {
        ksort($tabela);

        $partes = [];
        foreach ($tabela as $nivel => $valor) {
            $partes[] = ((int) $nivel).':'.rtrim(rtrim(number_format((float) $valor, 2, '.', ''), '0'), '.');
        }

        return implode(', ', $partes);
    }

    /**
     * Valor da tabela no nível dado -- a maior chave <= $nivel. Tabela
     * vazia, ou $nivel abaixo de toda chave definida, dá 0.0 (sem
     * progressão ainda nesse nível).
     */
    public static function valorNoNivel(array $tabela, int $nivel): float
    {
        $candidatos = array_filter(
            $tabela,
            fn ($valor, $chave) => (int) $chave <= $nivel,
            ARRAY_FILTER_USE_BOTH
        );

        if ($candidatos === []) {
            return 0.0;
        }

        ksort($candidatos);

        return (float) end($candidatos);
    }
}
