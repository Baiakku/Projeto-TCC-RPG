<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Referência VISUAL opcional de tamanho do mapa -- um contorno
     * marcando onde ele "deveria" acabar, em células (mesma unidade de
     * mundo de sempre, não porcentagem como o antigo largura/altura
     * removido em 2026_09_10_130000_mesa_virtual_infinita.php). Nula por
     * padrão (sem limite nenhum, mesmo comportamento de hoje) -- não
     * trava token nem câmera, que continuam podendo passar dela; a mesa
     * continua genuinamente infinita por baixo.
     */
    public function up(): void
    {
        Schema::table('mesas_virtuais', function (Blueprint $table) {
            $table->unsignedInteger('largura')->nullable()->after('grid_tipo');
            $table->unsignedInteger('altura')->nullable()->after('largura');
        });
    }

    public function down(): void
    {
        Schema::table('mesas_virtuais', function (Blueprint $table) {
            $table->dropColumn(['largura', 'altura']);
        });
    }
};
