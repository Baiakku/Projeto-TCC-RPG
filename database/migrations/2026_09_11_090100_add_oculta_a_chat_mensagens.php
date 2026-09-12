<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_mensagens', function (Blueprint $table) {
            $table->boolean('oculta')->default(false)->after('rolagem_total');
        });
    }

    public function down(): void
    {
        Schema::table('chat_mensagens', function (Blueprint $table) {
            $table->dropColumn('oculta');
        });
    }
};
