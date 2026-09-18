<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Parede tipo "porta" -- pode alternar entre bloquear (fechada) e não
     * bloquear (aberta) linha de visão. `aberta` só tem sentido quando
     * `eh_porta=true`; parede comum sempre fica com os dois em false.
     */
    public function up(): void
    {
        Schema::table('mesa_paredes', function (Blueprint $table) {
            $table->boolean('eh_porta')->default(false)->after('y2');
            $table->boolean('aberta')->default(false)->after('eh_porta');
        });
    }

    public function down(): void
    {
        Schema::table('mesa_paredes', function (Blueprint $table) {
            $table->dropColumn(['eh_porta', 'aberta']);
        });
    }
};
