<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_mensagens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sessao_id')->constrained('sessoes')->cascadeOnDelete();
            // nullOnDelete (não cascade) -- se o usuário for removido, o
            // histórico do chat da sessão continua existindo, só perde o
            // vínculo; autor_nome guarda o nome de quem mandou pra sempre.
            $table->foreignId('autor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('autor_nome', 100);
            $table->string('autor_tipo', 20); // 'mestre' | 'jogador'
            $table->string('tipo', 20)->default('mensagem'); // 'mensagem' | 'rolagem'
            $table->text('texto');
            $table->integer('rolagem_total')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_mensagens');
    }
};
