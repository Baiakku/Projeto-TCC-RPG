<?php

namespace App\Support;

use App\Models\Campo;
use InvalidArgumentException;

/**
 * Resolve o valor de todo Campo modo=formula dentro de um conjunto de
 * Campos candidatos (todos os módulos papel=ficha de um Sistema, no caso
 * da ficha do jogador; os campos do próprio módulo, no caso de um item de
 * catálogo) -- inclusive quando uma fórmula referencia outra fórmula
 * (resolve recursivamente, com detecção de ciclo). O avaliador de
 * expressão em si (App\Support\FormulaCampo) não sabe nada disso -- só
 * recebe um "resolvedor de nome" (callable) pronto pra usar.
 *
 * Dois conceitos DIFERENTES saem daqui, por isso o retorno de resolver()
 * tem duas chaves:
 *
 *  - "efetivo" (uso interno, nunca exposto fora desta classe): o valor que
 *    OUTRAS fórmulas enxergam ao referenciar esse campo pelo nome -- pra
 *    formula+travada é o calculado; pra tudo mais (livre, ou formula+
 *    destravada) é o valor bruto já digitado/salvo, exatamente como
 *    qualquer campo numero comum.
 *  - "sugestoes" (o que quem chama normalmente quer): o resultado da
 *    fórmula em SI, calculado pra TODO campo modo=formula (travada ou
 *    não) -- é o que a tela mostra: travada, é o próprio valor do campo
 *    (só leitura); destravada, é só uma dica ao lado do campo editável, o
 *    jogador pode ignorar e digitar outra coisa.
 *
 * Resolução é PREGUIÇOSA de propósito: dentro de UMA fórmula, só calcula o
 * valor de um campo referenciado quando ele é de fato usado (direta ou
 * indiretamente) por ela. E resolver() nunca lança exceção pra fora --
 * cada campo do escopo é resolvido isoladamente, então uma fórmula
 * quebrada em UM campo vira só o erro dele, sem impedir os outros campos
 * que não dependem dele (ver o retorno de resolver()).
 */
class ResolvedorFormulaCampos
{
    // Trava contra corrente patológica de fórmulas encadeadas (A usa B usa
    // C usa D...) -- não é a mesma coisa que detecção de ciclo (isso já é
    // tratado à parte, com mensagem própria); é só um teto de sanidade.
    const MAX_PROFUNDIDADE = 10;

    /**
     * @param  iterable<Campo>  $camposEscopo  campos candidatos a serem
     *         referenciados numa fórmula (só tipo=numero e tipo=booleano
     *         entram no mapa de resolução -- os outros tipos nunca fazem
     *         sentido numa conta e são ignorados em silêncio, não é erro;
     *         modo=tabela também nunca entra, mesmo sendo tipo=numero --
     *         o valor bruto dele é um mapa nível=>valor, não um escalar,
     *         ver App\Support\TabelaPorNivel)
     * @param  array<string, mixed>  $valoresBrutos  Campo->nome ORIGINAL
     *         (não normalizado) => valor bruto já digitado/salvo -- só
     *         precisa cobrir os campos que NÃO são modo=formula+travada
     *         (formula+travada nunca lê daqui; um campo formula+destravado
     *         usa o valor digitado ATUAL pro "efetivo", do mesmo jeito que
     *         qualquer outro campo numero -- mas ainda ganha uma entrada
     *         em "sugestoes" com o que a fórmula dele calcularia)
     * @param  array<string, float>  $variaveisEspeciais  nome JÁ
     *         normalizado => valor -- variáveis embutidas que não são
     *         Campo nenhum (hoje 'nivel', vindo de Ficha::nivel(), e o
     *         valor resolvido de cada campo numero/booleano escolhido
     *         pela ficha via algum conteúdo, vindo de Ficha::
     *         variaveisDeConteudosEscolhidos() -- nem um nem outro vem do
     *         sistema Campo/FichaCampo). Só é consultado quando o nome
     *         NÃO existe em $camposEscopo (nem como Campo real, nem como
     *         ambíguo) -- um Campo de verdade sempre vence o embutido, e
     *         um nome ambíguo entre Campos nunca cai pro embutido (ver o
     *         closure $resolverNome dentro de resolverCampo()).
     * @return array{sugestoes: array<int, float>, erros: array<int, string>}
     *         "sugestoes" tem um valor por campo modo=formula (travada ou
     *         não) que calculou sem erro -- é o que a tela deve mostrar.
     *         "erros" tem a mensagem por campo modo=formula que falhou
     *         (nome indefinido, ambíguo, ciclo, fórmula malformada).
     *         Campos modo=livre não aparecem em nenhuma das duas (não têm
     *         nada calculado pra mostrar). NUNCA lança exceção pra fora.
     */
    public static function resolver(iterable $camposEscopo, array $valoresBrutos, array $variaveisEspeciais = []): array
    {
        $campos = is_array($camposEscopo) ? $camposEscopo : iterator_to_array($camposEscopo);
        $campos = array_values(array_filter(
            $campos,
            // modo=tabela nunca entra aqui -- o valor bruto dele é um
            // ARRAY (mapa nível=>valor), não um escalar. Se ficasse
            // resolvível por nome, uma fórmula que o referenciasse
            // passaria por valorBruto()'s is_numeric() e resolveria pra
            // 0.0 silenciosamente em vez de dar um erro claro de "campo
            // desconhecido". Ver App\Support\TabelaPorNivel.
            fn (Campo $c) => in_array($c->tipo, [Campo::TIPO_NUMERO, Campo::TIPO_BOOLEANO], true) && ! $c->ehTabela()
        ));

        $porNome = self::agruparPorNomeNormalizado($campos);

        $efetivos = [];
        $sugestoes = [];
        $erros = [];
        $emProgresso = [];

        foreach ($campos as $campo) {
            if (! $campo->ehFormula() || array_key_exists($campo->id, $efetivos) || array_key_exists($campo->id, $erros)) {
                continue;
            }

            try {
                self::resolverCampo($campo, $porNome, $valoresBrutos, $variaveisEspeciais, $efetivos, $sugestoes, $erros, $emProgresso, 0);
            } catch (InvalidArgumentException $e) {
                $erros[$campo->id] = $e->getMessage();
            }
        }

        return ['sugestoes' => $sugestoes, 'erros' => $erros];
    }

    /**
     * @param  array<string, Campo|null>  $porNome  nome normalizado =>
     *         Campo, ou null se o nome é ambíguo (mais de um Campo com o
     *         mesmo nome normalizado nesse escopo)
     * @param  array<int, float>  $efetivos  campo_id => valor EFETIVO
     *         (cache/uso interno -- ver o comentário de classe acima)
     * @param  array<int, float>  $sugestoes  campo_id => resultado da
     *         fórmula em si (preenchido por referência conforme resolve)
     * @param  array<int, string>  $erros  campo_id => mensagem de erro
     *         (preenchido por referência quando um campo destravado tem a
     *         PRÓPRIA fórmula quebrada -- travado propaga a exceção em vez
     *         de gravar aqui direto, ver o catch abaixo)
     * @param  array<int, true>  $emProgresso  campo_id => true enquanto
     *         esse campo está sendo resolvido -- se resolverCampo for
     *         chamado de novo pro mesmo id enquanto ainda está aqui
     *         dentro, é referência circular.
     * @return float o valor EFETIVO (não a sugestão) -- é o que uma
     *         fórmula QUE REFERENCIA este campo deve enxergar.
     */
    private static function resolverCampo(
        Campo $campo,
        array $porNome,
        array $valoresBrutos,
        array $variaveisEspeciais,
        array &$efetivos,
        array &$sugestoes,
        array &$erros,
        array &$emProgresso,
        int $profundidade,
    ): float {
        if (array_key_exists($campo->id, $efetivos)) {
            return $efetivos[$campo->id];
        }

        if (! $campo->ehFormula()) {
            return $efetivos[$campo->id] = self::valorBruto($campo, $valoresBrutos);
        }

        if ($profundidade > self::MAX_PROFUNDIDADE) {
            throw new InvalidArgumentException(
                "Fórmula de '{$campo->nome}' depende de campos demais em cadeia (máximo ".self::MAX_PROFUNDIDADE.').'
            );
        }

        if (isset($emProgresso[$campo->id])) {
            throw new InvalidArgumentException("Referência circular envolvendo o campo '{$campo->nome}'.");
        }

        $emProgresso[$campo->id] = true;

        $resolverNome = function (string $nome) use ($porNome, $valoresBrutos, $variaveisEspeciais, &$efetivos, &$sugestoes, &$erros, &$emProgresso, $profundidade) {
            if (! array_key_exists($nome, $porNome)) {
                if (array_key_exists($nome, $variaveisEspeciais)) {
                    return (float) $variaveisEspeciais[$nome];
                }

                throw new InvalidArgumentException("Fórmula referencia um campo desconhecido: '{$nome}'.");
            }

            $candidato = $porNome[$nome];

            if ($candidato === null) {
                throw new InvalidArgumentException(
                    "Fórmula referencia um nome ambíguo ('{$nome}') -- existe mais de um campo com esse nome nesse sistema."
                );
            }

            return self::resolverCampo($candidato, $porNome, $valoresBrutos, $variaveisEspeciais, $efetivos, $sugestoes, $erros, $emProgresso, $profundidade + 1);
        };

        $calculado = null;

        try {
            $calculado = FormulaCampo::avaliar((string) $campo->formula, $resolverNome);
            $sugestoes[$campo->id] = $calculado;
        } catch (InvalidArgumentException $e) {
            // formula+travada PRECISA do cálculo pra ter algum valor --
            // propaga (resolver() isola esse erro por campo, ver lá).
            // formula+destravada não depende disso pra funcionar -- o
            // campo continua usando o que o jogador digitou, mas o erro
            // da SUGESTÃO precisa ficar registrado aqui mesmo (não dá pra
            // propagar e deixar resolver() gravar -- destravado não
            // relança, então o catch de lá nunca rodaria pra este campo).
            if ($campo->formula_travada) {
                throw $e; // finally abaixo ainda roda, limpa $emProgresso mesmo relançando.
            }

            $erros[$campo->id] = $e->getMessage();
        } finally {
            unset($emProgresso[$campo->id]);
        }

        $valorEfetivo = ($campo->formula_travada && $calculado !== null)
            ? $calculado
            : self::valorBruto($campo, $valoresBrutos);

        $efetivos[$campo->id] = $valorEfetivo;

        return $valorEfetivo;
    }

    private static function valorBruto(Campo $campo, array $valoresBrutos): float
    {
        $bruto = $valoresBrutos[$campo->nome] ?? null;

        if ($campo->tipo === Campo::TIPO_BOOLEANO) {
            // Não usa is_numeric() aqui de propósito -- ele aceitaria algo
            // como '1e3' como se fosse um booleano válido. Só estes 3
            // formatos concretos (bool nativo do wire:model, ou '1'/1
            // vindos de FichaCampo já persistido) contam como verdadeiro.
            return ($bruto === true || $bruto === '1' || $bruto === 1) ? 1.0 : 0.0;
        }

        return is_numeric($bruto) ? (float) $bruto : 0.0;
    }

    /**
     * @param  array<int, Campo>  $campos
     * @return array<string, Campo|null> nome normalizado => Campo, ou null
     *         se dois (ou mais) Campos desse escopo normalizam pro mesmo
     *         nome (referenciar esse nome numa fórmula então é erro, não
     *         uma escolha silenciosa de qual dos dois vale).
     */
    private static function agruparPorNomeNormalizado(array $campos): array
    {
        $porNome = [];

        foreach ($campos as $campo) {
            $slug = FormulaCampo::normalizarNome($campo->nome);
            $porNome[$slug] = array_key_exists($slug, $porNome) ? null : $campo;
        }

        return $porNome;
    }
}
