<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mesa_desenhos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mesa_id')->constrained('mesas_virtuais')->cascadeOnDelete();
            // nullOnDelete (não cascade) -- mesmo motivo de chat_mensagens:
            // se o usuário for removido, o desenho continua existindo, só
            // perde o vínculo; autor_nome/autor_tipo guardam quem desenhou
            // pra sempre.
            $table->foreignId('autor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('autor_nome', 100);
            $table->string('autor_tipo', 20); // 'mestre' | 'jogador'
            $table->string('tipo', 20); // 'linha' | 'cone' | 'circulo' | 'livre'
            // formato de 'dados' varia por tipo -- ver App\Models\MesaDesenho.
            $table->json('dados');
            // false = "some sozinho" (~5s, controlado pelo navegador de quem
            // desenhou -- ver MesaVirtualBoard::criarDesenho()); true = fica
            // até alguém apagar manualmente (dono ou mestre).
            $table->boolean('persistente')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mesa_desenhos');
    }
};
