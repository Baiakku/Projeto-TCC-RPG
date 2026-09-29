<?php

namespace App\Support;

use App\Models\Campo;
use App\Models\Modulo;
use App\Models\Sistema;

/**
 * Clona a ESTRUTURA (Modulo + Campo) de um Sistema BASE pra um Sistema
 * novo recém-criado -- usado quando o criador escolhe "Baseado em" ao
 * criar um Sistema (ver SistemaController::store()). Só a estrutura,
 * NENHUM ModuloConteudo é copiado -- catálogo de verdade, tipo "Bola de
 * Fogo" ou uma criatura específica, é conteúdo autoral de cada sistema,
 * não faz sentido herdar de outro criador só por ter escolhido a mesma
 * base.
 *
 * Antes desta classe, "Baseado em" só gravava `sistema_base_id` como
 * rótulo/linhagem (pra mostrar "Baseado em: X" depois) -- nenhum
 * Módulo/Campo era copiado, apesar do texto da tela de criação
 * prometer "sua estrutura vai herdar a estrutura de X". Existia também
 * uma picker de templates ESTÁTICOS embutidos no app
 * (App\Support\ModelosDeConteudo, removida -- ver docs/
 * decisoes-estruturais.md) que fazia algo parecido só que sem vínculo
 * com nenhum Sistema de verdade; virou redundante depois desta classe
 * existir e foi removida a pedido do usuário.
 */
class ClonadorDeSistema
{
    /**
     * Só chamar com $novo recém-criado (sem nenhum módulo ainda) -- não
     * verifica duplicidade nem faz merge, sempre cria do zero.
     *
     * @return array{modulos: int, campos: int}
     */
    public static function clonarEstrutura(Sistema $base, Sistema $novo): array
    {
        $modulosBase = $base->modulos()->get();

        $mapaModulos = []; // id do módulo NO SISTEMA BASE => id do módulo clonado
        $mapaCampos = [];  // id do campo NO SISTEMA BASE => id do campo clonado
        $camposBasePorIdNovo = []; // id do campo clonado => Campo original (pra 2ª passada)

        foreach ($modulosBase as $moduloBase) {
            $moduloNovo = Modulo::create([
                'sistema_id' => $novo->id,
                'nome' => $moduloBase->nome,
                'ordem' => $moduloBase->ordem,
                'papel' => $moduloBase->papel,
                'papel_catalogo' => $moduloBase->papel_catalogo,
                'ativo' => $moduloBase->ativo,
                'visivel_para_jogador' => $moduloBase->visivel_para_jogador,
                'config_json' => $moduloBase->config_json,
                'layout_x' => $moduloBase->layout_x,
                'layout_y' => $moduloBase->layout_y,
                'layout_largura' => $moduloBase->layout_largura,
                'layout_altura' => $moduloBase->layout_altura,
            ]);

            $mapaModulos[$moduloBase->id] = $moduloNovo->id;
        }

        foreach ($modulosBase as $moduloBase) {
            foreach ($moduloBase->campos as $campoBase) {
                $campoNovo = Campo::create([
                    'modulo_id' => $mapaModulos[$moduloBase->id],
                    'nome' => $campoBase->nome,
                    'tipo' => $campoBase->tipo,
                    'opcoes_json' => $campoBase->opcoes_json,
                    'multiplo' => $campoBase->multiplo,
                    'necessario' => $campoBase->necessario,
                    'ordem' => $campoBase->ordem,
                    'modo' => $campoBase->modo,
                    'formula' => $campoBase->formula,
                    'formula_travada' => $campoBase->formula_travada,
                    'orcamento_maximo' => $campoBase->orcamento_maximo,
                    'rastreia_atual' => $campoBase->rastreia_atual,
                    'quantificavel' => $campoBase->quantificavel,
                    // referencia_modulo_id / orcamento_campo_custo_id /
                    // dado_combinado_id ficam de fora aqui de propósito --
                    // apontam pra IDs do sistema BASE, que não existem no
                    // novo. Preenchidos na 2ª passada abaixo, já
                    // traduzidos pelos mapas.
                ]);

                $mapaCampos[$campoBase->id] = $campoNovo->id;
                $camposBasePorIdNovo[$campoNovo->id] = $campoBase;
            }
        }

        // 2ª passada: só agora que TODO módulo/campo novo já existe dá
        // pra traduzir as 3 referências cruzadas de Campo pelos mapas
        // montados acima.
        foreach ($camposBasePorIdNovo as $idCampoNovo => $campoBase) {
            $atualizacoes = [];

            if ($campoBase->referencia_modulo_id && isset($mapaModulos[$campoBase->referencia_modulo_id])) {
                $atualizacoes['referencia_modulo_id'] = $mapaModulos[$campoBase->referencia_modulo_id];
            }

            if ($campoBase->orcamento_campo_custo_id && isset($mapaCampos[$campoBase->orcamento_campo_custo_id])) {
                $atualizacoes['orcamento_campo_custo_id'] = $mapaCampos[$campoBase->orcamento_campo_custo_id];
            }

            if ($campoBase->dado_combinado_id && isset($mapaCampos[$campoBase->dado_combinado_id])) {
                $atualizacoes['dado_combinado_id'] = $mapaCampos[$campoBase->dado_combinado_id];
            }

            if ($atualizacoes !== []) {
                Campo::whereKey($idCampoNovo)->update($atualizacoes);
            }
        }

        return ['modulos' => count($mapaModulos), 'campos' => count($mapaCampos)];
    }
}
