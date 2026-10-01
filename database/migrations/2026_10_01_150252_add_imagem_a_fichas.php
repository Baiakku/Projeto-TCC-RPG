<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fichas', function (Blueprint $table) {
            // mesmo padrão de MesaToken.imagem -- caminho no disco "public"
            // (Storage::disk('public')), null = sem foto (mostra as
            // iniciais do nome, ver resources/views/livewire/jogador/
            // ficha-editor.blade.php).
            $table->string('imagem')->nullable()->after('nome');
        });
    }

    public function down(): void
    {
        Schema::table('fichas', function (Blueprint $table) {
            $table->dropColumn('imagem');
        });
    }
};
