<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mesas_virtuais', function (Blueprint $table) {
            $table->boolean('fog_ativo')->default(false)->after('combate_turno_token_id');
        });
    }

    public function down(): void
    {
        Schema::table('mesas_virtuais', function (Blueprint $table) {
            $table->dropColumn('fog_ativo');
        });
    }
};
