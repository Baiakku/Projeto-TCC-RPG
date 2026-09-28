<?php

namespace App\Support;

use App\Models\Campo;
use App\Models\Modulo;
use App\Models\ModuloConteudo;
use App\Models\ModuloConteudoPrerequisito;
use App\Models\Sistema;
use Illuminate\Support\Facades\DB;

/**
 * Exclui um Sistema por completo -- inclui TODOS os módulos, campos e itens
 * de catálogo cadastrados nele. Antes desta classe, `SistemaController::
 * destroy()`/`SistemasIndex::excluir()` bloqueavam a exclusão inteira se o
 * sistema já tivesse qualquer módulo (`modulo_conteudos.modulo_id` é
 * restrictOnDelete -- é o mesmo motivo que ainda bloqueia excluir um MÓDULO
 * individual em `ModuloController::destroy()`, mas aqui o usuário já
 * confirmou explicitamente que quer levar tudo junto).
 *
 * Continua bloqueando se o sistema tiver CAMPANHA ou FICHA de verdade
 * vinculada -- isso é dado de jogo jogado, não estrutura/conteúdo de
 * catálogo, e `campanhas.sistema_id`/`fichas.sistema_id` são
 * restrictOnDelete de propósito. Nunca cascateia por cima disso.
 *
 * A ordem de apagar respeita as FKs restrictOnDelete que existem pra
 * proteger contra exclusão ACIDENTAL de módulo/campo/conteúdo individual:
 * `campos.referencia_modulo_id`, `campos.orcamento_campo_custo_id` e
 * `modulo_conteudo_prerequisitos.prerequisito_conteudo_id`. Todas as 3 só
 * podem apontar pra dentro do MESMO sistema (confirmado em
 * CamposManager::modulosDisponiveis() e em
 * ConteudoController::regrasPrerequisitos(), que travam o picker/validação
 * ao sistema atual) -- por isso zerar essas colunas pra todo mundo do
 * próprio sistema, antes de apagar as linhas, é suficiente: nunca existe
 * uma referência vindo de FORA do sistema que precise ser preservada.
 */
class ExcluidorDeSistema
{
    /**
     * @return string|null null se excluiu com sucesso, ou uma mensagem de
     *                      erro amigável se bloqueou por causa de campanha
     *                      ou ficha vinculada.
     */
    public static function excluir(Sistema $sistema): ?string
    {
        if ($sistema->campanhas()->exists()) {
            return 'Não é possível excluir um sistema que já tem campanha vinculada.';
        }

        if ($sistema->fichas()->exists()) {
            return 'Não é possível excluir um sistema que já tem ficha de personagem vinculada.';
        }

        DB::transaction(function () use ($sistema) {
            $moduloIds = $sistema->modulos()->pluck('id');
            $conteudoIds = ModuloConteudo::whereIn('modulo_id', $moduloIds)->pluck('id');

            // zera as autorreferências restrictOnDelete antes de apagar em
            // massa -- assim a ordem/atomicidade de cada DELETE não depende
            // de nenhum comportamento específico do motor de banco pra
            // autorreferência dentro do mesmo conjunto de linhas.
            Campo::whereIn('modulo_id', $moduloIds)->update([
                'referencia_modulo_id'     => null,
                'orcamento_campo_custo_id' => null,
            ]);

            ModuloConteudoPrerequisito::whereIn('conteudo_id', $conteudoIds)
                ->orWhereIn('prerequisito_conteudo_id', $conteudoIds)
                ->delete();

            ModuloConteudo::whereIn('id', $conteudoIds)->delete();
            Modulo::whereIn('id', $moduloIds)->delete(); // campos vão junto (cascadeOnDelete)

            $sistema->delete(); // sistema_colaboradores vai junto (cascadeOnDelete)
        });

        return null;
    }
}
