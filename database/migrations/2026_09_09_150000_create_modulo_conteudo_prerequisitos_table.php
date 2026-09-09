<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Substitui o antigo prerequisito_id (um só, e só linkando outro item do
     * catálogo) por uma lista de pré-requisitos por conteúdo, com 3 tipos:
     * texto livre, item do catálogo, ou atributo + valor mínimo. Não há dado
     * existente em prerequisito_id (conferido antes de escrever a migration),
     * então não precisa de passo de conversão.
     */
    public function up(): void
    {
        Schema::create('modulo_conteudo_prerequisitos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conteudo_id')
                ->constrained('modulo_conteudos')
                ->cascadeOnDelete()
                ->cascadeOnUpdate();
            $table->enum('tipo', ['texto', 'item', 'atributo']);
            $table->string('texto', 150)->nullable();
            $table->foreignId('prerequisito_conteudo_id')
                ->nullable()
                ->constrained('modulo_conteudos')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
            $table->string('atributo', 60)->nullable();
            $table->integer('valor_minimo')->nullable();
            $table->unsignedInteger('ordem')->default(0);
            $table->timestamps();
        });

        Schema::table('modulo_conteudos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('prerequisito_id');
        });
    }

    public function down(): void
    {
        Schema::table('modulo_conteudos', function (Blueprint $table) {
            $table->foreignId('prerequisito_id')->nullable()
                ->constrained('modulo_conteudos')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
        });

        Schema::dropIfExists('modulo_conteudo_prerequisitos');
    }
};
