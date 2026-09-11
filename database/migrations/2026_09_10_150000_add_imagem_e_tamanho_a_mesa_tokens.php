<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * tamanho: múltiplo de célula que o token ocupa visualmente (1 =
     * normal, 2 = grande, 3 = enorme, 4 = descomunal -- categorias de
     * tamanho de criatura tipo D&D). Só afeta o tamanho renderizado do
     * token, não muda a matemática de encaixe na grade.
     */
    public function up(): void
    {
        Schema::table('mesa_tokens', function (Blueprint $table) {
            $table->unsignedTinyInteger('tamanho')->default(1)->after('cor');
            $table->string('imagem')->nullable()->after('tamanho');
        });
    }

    public function down(): void
    {
        Schema::table('mesa_tokens', function (Blueprint $table) {
            $table->dropColumn(['tamanho', 'imagem']);
        });
    }
};
