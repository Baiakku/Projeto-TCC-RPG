<?php

namespace App\Support;

use App\Models\Sistema;

/**
 * Serializa um Sistema inteiro (estrutura Modulo/Campo + conteúdo de
 * catálogo + pré-requisitos) pra um array pronto pra json_encode() --
 * complementa App\Support\ClonadorDeSistema (que só clona a ESTRUTURA,
 * pra "Baseado em" dentro do próprio app). Aqui o destino é um arquivo
 * .json baixável, pra levar um sistema homebrew pra OUTRA instalação do
 * app (ou só um backup) -- por isso leva o CONTEÚDO também, e os ids de
 * verdade do banco (`_id`) viajam dentro do arquivo só como chave de
 * referência cruzada local (ex: Campo::referencia_modulo_id, data_json
 * keyed por campo_id) -- App\Support\ImportadorDeSistema remapeia tudo
 * pra ids novos na hora de recriar, exatamente como ClonadorDeSistema já
 * faz entre Sistema/Sistema na mesma instalação. Ver docs/decisoes-
 * estruturais.md.
 */
class ExportadorDeSistema
{
    const VERSAO = 1;

    public static function exportar(Sistema $sistema): array
    {
        $modulos = $sistema->modulos()->with(['campos', 'conteudos.prerequisitos'])->get();

        return [
            'versao' => self::VERSAO,
            'sistema' => [
                'nome' => $sistema->nome,
                'descricao' => $sistema->descricao,
            ],
            'modulos' => $modulos->map(fn ($modulo) => [
                '_id' => $modulo->id,
                'nome' => $modulo->nome,
                'ordem' => $modulo->ordem,
                'papel' => $modulo->papel,
                'papel_catalogo' => $modulo->papel_catalogo,
                'ativo' => $modulo->ativo,
                'visivel_para_jogador' => $modulo->visivel_para_jogador,
                'selecao_unica' => $modulo->selecao_unica,
                'ordenar_conteudo_por_campo_id' => $modulo->ordenar_conteudo_por_campo_id,
                'config_json' => $modulo->config_json,
                'layout_x' => $modulo->layout_x,
                'layout_y' => $modulo->layout_y,
                'layout_largura' => $modulo->layout_largura,
                'layout_altura' => $modulo->layout_altura,
                'campos' => $modulo->campos->map(fn ($campo) => [
                    '_id' => $campo->id,
                    'nome' => $campo->nome,
                    'tipo' => $campo->tipo,
                    'opcoes_json' => $campo->opcoes_json,
                    'referencia_modulo_id' => $campo->referencia_modulo_id,
                    'multiplo' => $campo->multiplo,
                    'necessario' => $campo->necessario,
                    'ordem' => $campo->ordem,
                    'largura' => $campo->largura,
                    'posicao_x' => $campo->posicao_x,
                    'posicao_y' => $campo->posicao_y,
                    'altura' => $campo->altura,
                    'modo' => $campo->modo,
                    'formula' => $campo->formula,
                    'formula_travada' => $campo->formula_travada,
                    'orcamento_maximo' => $campo->orcamento_maximo,
                    'orcamento_campo_custo_id' => $campo->orcamento_campo_custo_id,
                    'rastreia_atual' => $campo->rastreia_atual,
                    'quantificavel' => $campo->quantificavel,
                    'dado_combinado_id' => $campo->dado_combinado_id,
                ])->all(),
                'conteudos' => $modulo->conteudos->map(fn ($conteudo) => [
                    '_id' => $conteudo->id,
                    'nome' => $conteudo->nome,
                    'descricao' => $conteudo->descricao,
                    'visibilidade' => $conteudo->visibilidade,
                    // chaves de data_json são campo_id do SISTEMA ORIGINAL --
                    // ImportadorDeSistema::remapearDataJson() traduz.
                    'data_json' => $conteudo->data_json,
                    'prerequisitos' => $conteudo->prerequisitos->map(fn ($p) => [
                        'tipo' => $p->tipo,
                        'texto' => $p->texto,
                        'prerequisito_conteudo_id' => $p->prerequisito_conteudo_id,
                        'atributo' => $p->atributo,
                        'valor_minimo' => $p->valor_minimo,
                        'ordem' => $p->ordem,
                    ])->all(),
                ])->all(),
            ])->all(),
        ];
    }
}
