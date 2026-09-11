<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mesas_virtuais', function (Blueprint $table) {
            $table->boolean('combate_ativo')->default(false)->after('config_json');
            $table->unsignedInteger('combate_rodada')->default(1)->after('combate_ativo');
            $table->foreignId('combate_turno_token_id')->nullable()->after('combate_rodada')
                ->constrained('mesa_tokens')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('mesas_virtuais', function (Blueprint $table) {
            $table->dropConstrainedForeignId('combate_turno_token_id');
            $table->dropColumn(['combate_ativo', 'combate_rodada']);
        });
    }
};
