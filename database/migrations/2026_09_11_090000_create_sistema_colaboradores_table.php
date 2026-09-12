<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sistemas', function (Blueprint $table) {
            $table->string('codigo_colaboracao', 12)->nullable()->unique()->after('sistema_base_id');
        });

        Schema::create('sistema_colaboradores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sistema_id')->constrained('sistemas')->cascadeOnDelete();
            $table->foreignId('criador_id')->constrained('criadores')->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->unique(['sistema_id', 'criador_id']);
        });

        // sistemas que já existiam antes dessa coluna nascem sem código --
        // Sistema::booted()/creating() só gera um pra registro NOVO. Preenche
        // os antigos aqui pra não ter que lembrar de fazer isso na mão em
        // cada banco onde essa migration rodar.
        DB::table('sistemas')->whereNull('codigo_colaboracao')->pluck('id')->each(function ($id) {
            DB::table('sistemas')->where('id', $id)->update([
                'codigo_colaboracao' => strtoupper(Str::random(8)),
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sistema_colaboradores');

        Schema::table('sistemas', function (Blueprint $table) {
            $table->dropColumn('codigo_colaboracao');
        });
    }
};
