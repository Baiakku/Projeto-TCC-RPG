<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * A SessaoFactory gravava 'encerrada' (com "a") em vez de 'encerrado',
     * que é o valor usado de verdade em todo o resto do código (constante
     * Sessao::STATUS_ENCERRADO). Isso fazia sessões de dados de exemplo
     * nunca serem reconhecidas como encerradas -- por exemplo, o painel do
     * mestre escolhia uma dessas como "sessão ativa" e mandava pra mesa de
     * uma sessão que já tinha acabado.
     */
    public function up(): void
    {
        DB::table('sessoes')->where('status', 'encerrada')->update(['status' => 'encerrado']);
    }

    public function down(): void
    {
        // Não reverte de propósito -- "encerrada" era só um bug, não um
        // valor válido pra voltar.
    }
};
