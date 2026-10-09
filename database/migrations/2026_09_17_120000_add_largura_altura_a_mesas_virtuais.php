<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Limite opcional de tamanho do mapa, em células (mesma unidade de
     * mundo de sempre, não porcentagem como o antigo largura/altura
     * removido em 2026_09_10_130000_mesa_virtual_infinita.php). Nula por
     * padrão (sem limite nenhum, mesa infinita). Quando definido, passou
     * a travar de verdade criar/mover/redimensionar token (ver
     * App\Models\MesaVirtual::clampDentroDoLimite(), docs/decisoes-
     * estruturais.md, 2026-10-09) -- a câmera continua livre pra passar
     * do contorno, só não tem pra onde arrastar um token até lá.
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
