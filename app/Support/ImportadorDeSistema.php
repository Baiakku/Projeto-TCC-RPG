<?php

namespace App\Support;

use App\Models\Campo;
use App\Models\Criador;
use App\Models\Modulo;
use App\Models\ModuloConteudo;
use App\Models\ModuloConteudoPrerequisito;
use App\Models\Sistema;
use InvalidArgumentException;

/**
 * Reconstrói um Sistema inteiro a partir do array que App\Support\
 * ExportadorDeSistema gerou -- sempre cria um Sistema NOVO (nunca
 * mescla em cima de um existente), de propriedade de quem está
 * importando. Mesmo mecanismo de "várias passadas + mapa de id antigo
 * => id novo" que ClonadorDeSistema já usa pra Campo (referencia_modulo_id/
 * orcamento_campo_custo_id/dado_combinado_id), só que aqui também precisa
 * de um mapa de ModuloConteudo (pra Campo::TIPO_REFERENCIA em data_json e
 * pra ModuloConteudoPrerequisito::prerequisito_conteudo_id) -- essas
 * referências podem apontar pra um item de OUTRO módulo que ainda não foi
 * criado na hora, por isso só são resolvidas numa passada final, depois
 * que TODO conteúdo de TODO módulo já existe. Ver docs/decisoes-
 * estruturais.md.
 */
class ImportadorDeSistema
{
    public static function importar(array $dados, Criador $criador): Sistema
    {
        self::validar($dados);

        $sistema = $criador->sistemas()->create([
            'nome' => (string) $dados['sistema']['nome'],
            'descricao' => $dados['sistema']['descricao'] ?? null,
            'publico' => false,
        ]);

        $mapaModulos = [];        // id no arquivo => id criado
        $mapaCampos = [];         // id no arquivo => id criado
        $mapaConteudos = [];      // id no arquivo => id criado
        $camposPorIdNovo = [];    // id criado => dados do arquivo (2ª passada de Campo)
        $conteudosPorIdNovo = []; // id criado => [dados do arquivo, modulo_id novo] (2ª passada de conteúdo)

        foreach ($dados['modulos'] as $moduloDados) {
            $moduloNovo = Modulo::create([
                'sistema_id' => $sistema->id,
                'nome' => (string) $moduloDados['nome'],
                'ordem' => (int) ($moduloDados['ordem'] ?? 0),
                'papel' => $moduloDados['papel'] ?? Modulo::PAPEL_CATALOGO,
                'papel_catalogo' => $moduloDados['papel_catalogo'] ?? null,
                'ativo' => (bool) ($moduloDados['ativo'] ?? true),
                'visivel_para_jogador' => (bool) ($moduloDados['visivel_para_jogador'] ?? true),
                'selecao_unica' => (bool) ($moduloDados['selecao_unica'] ?? false),
                'config_json' => $moduloDados['config_json'] ?? null,
                'layout_x' => (int) ($moduloDados['layout_x'] ?? 0),
                'layout_y' => (int) ($moduloDados['layout_y'] ?? 0),
                'layout_largura' => (int) ($moduloDados['layout_largura'] ?? 12),
                'layout_altura' => (int) ($moduloDados['layout_altura'] ?? 3),
            ]);

            $mapaModulos[$moduloDados['_id']] = $moduloNovo->id;
        }

        foreach ($dados['modulos'] as $moduloDados) {
            $moduloIdNovo = $mapaModulos[$moduloDados['_id']];

            foreach ($moduloDados['campos'] ?? [] as $campoDados) {
                $campoNovo = Campo::create([
                    'modulo_id' => $moduloIdNovo,
                    'nome' => (string) $campoDados['nome'],
                    'tipo' => $campoDados['tipo'],
                    'opcoes_json' => $campoDados['opcoes_json'] ?? null,
                    'multiplo' => (bool) ($campoDados['multiplo'] ?? false),
                    'necessario' => (bool) ($campoDados['necessario'] ?? false),
                    'ordem' => (int) ($campoDados['ordem'] ?? 0),
                    'largura' => $campoDados['largura'] ?? null,
                    'posicao_x' => $campoDados['posicao_x'] ?? null,
                    'posicao_y' => $campoDados['posicao_y'] ?? null,
                    'altura' => $campoDados['altura'] ?? null,
                    'modo' => $campoDados['modo'] ?? Campo::MODO_LIVRE,
                    'formula' => $campoDados['formula'] ?? null,
                    'formula_travada' => (bool) ($campoDados['formula_travada'] ?? false),
                    'orcamento_maximo' => $campoDados['orcamento_maximo'] ?? null,
                    'rastreia_atual' => (bool) ($campoDados['rastreia_atual'] ?? false),
                    'quantificavel' => (bool) ($campoDados['quantificavel'] ?? false),
                    // referencia_modulo_id / orcamento_campo_custo_id /
                    // dado_combinado_id apontam pra ids do ARQUIVO -- 2ª
                    // passada abaixo traduz pelos mapas, igual ClonadorDeSistema.
                ]);

                $mapaCampos[$campoDados['_id']] = $campoNovo->id;
                $camposPorIdNovo[$campoNovo->id] = $campoDados;
            }
        }

        foreach ($camposPorIdNovo as $idCampoNovo => $campoDados) {
            $atualizacoes = [];

            if (! empty($campoDados['referencia_modulo_id']) && isset($mapaModulos[$campoDados['referencia_modulo_id']])) {
                $atualizacoes['referencia_modulo_id'] = $mapaModulos[$campoDados['referencia_modulo_id']];
            }

            if (! empty($campoDados['orcamento_campo_custo_id']) && isset($mapaCampos[$campoDados['orcamento_campo_custo_id']])) {
                $atualizacoes['orcamento_campo_custo_id'] = $mapaCampos[$campoDados['orcamento_campo_custo_id']];
            }

            if (! empty($campoDados['dado_combinado_id']) && isset($mapaCampos[$campoDados['dado_combinado_id']])) {
                $atualizacoes['dado_combinado_id'] = $mapaCampos[$campoDados['dado_combinado_id']];
            }

            if ($atualizacoes !== []) {
                Campo::whereKey($idCampoNovo)->update($atualizacoes);
            }
        }

        foreach ($dados['modulos'] as $moduloDados) {
            if (! empty($moduloDados['ordenar_conteudo_por_campo_id']) && isset($mapaCampos[$moduloDados['ordenar_conteudo_por_campo_id']])) {
                Modulo::whereKey($mapaModulos[$moduloDados['_id']])
                    ->update(['ordenar_conteudo_por_campo_id' => $mapaCampos[$moduloDados['ordenar_conteudo_por_campo_id']]]);
            }
        }

        // conteúdo de catálogo -- 1ª passada cria tudo com data_json já
        // traduzido pra campo_id NOVO (isso não depende de outro conteúdo
        // existir), mas ainda guarda o valor de TIPO_REFERENCIA (aponta
        // pra outro CONTEÚDO, não campo) com o id do ARQUIVO -- só dá pra
        // traduzir esse na 2ª passada, depois que todo conteúdo de todo
        // módulo já tem id novo (uma Classe pode referenciar uma Magia de
        // outro módulo criado só depois dela, por exemplo).
        foreach ($dados['modulos'] as $moduloDados) {
            $moduloIdNovo = $mapaModulos[$moduloDados['_id']];

            foreach ($moduloDados['conteudos'] ?? [] as $conteudoDados) {
                $conteudoNovo = ModuloConteudo::create([
                    'modulo_id' => $moduloIdNovo,
                    'criador_id' => $criador->id,
                    'nome' => (string) $conteudoDados['nome'],
                    'descricao' => $conteudoDados['descricao'] ?? null,
                    'visibilidade' => $conteudoDados['visibilidade'] ?? ModuloConteudo::VISIBILIDADE_PRIVADO,
                    'data_json' => self::remapearDataJson($conteudoDados['data_json'] ?? [], $mapaCampos),
                ]);

                $mapaConteudos[$conteudoDados['_id']] = $conteudoNovo->id;
                $conteudosPorIdNovo[$conteudoNovo->id] = $conteudoDados;
            }
        }

        foreach ($conteudosPorIdNovo as $idConteudoNovo => $conteudoDados) {
            $conteudoNovo = ModuloConteudo::find($idConteudoNovo);

            $dataJsonTraduzido = self::remapearReferenciasDeConteudo(
                $conteudoNovo->data_json ?? [],
                $conteudoNovo->modulo->campos,
                $mapaConteudos
            );

            if ($dataJsonTraduzido !== $conteudoNovo->data_json) {
                $conteudoNovo->update(['data_json' => $dataJsonTraduzido]);
            }

            foreach ($conteudoDados['prerequisitos'] ?? [] as $ordem => $prereqDados) {
                ModuloConteudoPrerequisito::create([
                    'conteudo_id' => $idConteudoNovo,
                    'tipo' => $prereqDados['tipo'],
                    'texto' => $prereqDados['texto'] ?? null,
                    'prerequisito_conteudo_id' => ! empty($prereqDados['prerequisito_conteudo_id'])
                        ? ($mapaConteudos[$prereqDados['prerequisito_conteudo_id']] ?? null)
                        : null,
                    'atributo' => $prereqDados['atributo'] ?? null,
                    'valor_minimo' => $prereqDados['valor_minimo'] ?? null,
                    'ordem' => $prereqDados['ordem'] ?? $ordem,
                ]);
            }
        }

        return $sistema;
    }

    /**
     * data_json é [campo_id_do_arquivo => valor] -- troca as CHAVES pelo
     * campo_id novo. Chave sem correspondência no mapa (campo que por
     * algum motivo não foi recriado) é descartada, nunca mantém o id
     * antigo pendurado apontando pra nada.
     */
    protected static function remapearDataJson(array $dataJson, array $mapaCampos): array
    {
        $traduzido = [];

        foreach ($dataJson as $campoIdAntigo => $valor) {
            if (isset($mapaCampos[$campoIdAntigo])) {
                $traduzido[$mapaCampos[$campoIdAntigo]] = $valor;
            }
        }

        return $traduzido;
    }

    /**
     * 2ª passada de data_json -- só os campos TIPO_REFERENCIA, cujo VALOR
     * (não a chave, já traduzida acima) é um id (ou lista de ids) de
     * ModuloConteudo do arquivo original. Precisa rodar depois que todo
     * conteúdo já tem id novo (ver mapaConteudos em importar()).
     */
    protected static function remapearReferenciasDeConteudo(array $dataJson, $campos, array $mapaConteudos): array
    {
        foreach ($campos as $campo) {
            if ($campo->tipo !== Campo::TIPO_REFERENCIA || ! array_key_exists($campo->id, $dataJson)) {
                continue;
            }

            $valor = $dataJson[$campo->id];

            $dataJson[$campo->id] = $campo->multiplo
                ? collect((array) $valor)->map(fn ($id) => $mapaConteudos[$id] ?? null)->filter()->values()->all()
                : ($mapaConteudos[$valor] ?? null);
        }

        return $dataJson;
    }

    protected static function validar(array $dados): void
    {
        if ((int) ($dados['versao'] ?? 0) !== ExportadorDeSistema::VERSAO) {
            throw new InvalidArgumentException('Arquivo de versão desconhecida ou incompatível.');
        }

        if (empty($dados['sistema']['nome']) || ! is_string($dados['sistema']['nome'])) {
            throw new InvalidArgumentException('Arquivo inválido: falta o nome do sistema.');
        }

        if (! isset($dados['modulos']) || ! is_array($dados['modulos'])) {
            throw new InvalidArgumentException('Arquivo inválido: lista de módulos ausente.');
        }

        foreach ($dados['modulos'] as $modulo) {
            if (! is_array($modulo) || ! isset($modulo['_id'], $modulo['nome'])) {
                throw new InvalidArgumentException('Arquivo inválido: módulo mal formado.');
            }

            foreach (($modulo['campos'] ?? []) as $campo) {
                if (! is_array($campo) || ! isset($campo['_id'], $campo['nome'], $campo['tipo'])) {
                    throw new InvalidArgumentException('Arquivo inválido: campo mal formado.');
                }
            }

            foreach (($modulo['conteudos'] ?? []) as $conteudo) {
                if (! is_array($conteudo) || ! isset($conteudo['_id'], $conteudo['nome'])) {
                    throw new InvalidArgumentException('Arquivo inválido: item de catálogo mal formado.');
                }
            }
        }
    }
}
