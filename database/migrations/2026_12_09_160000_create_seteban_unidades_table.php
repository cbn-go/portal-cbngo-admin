<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seteban_unidades', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 60)->unique();
            $table->string('nome', 150);
            $table->string('tipo', 20)->default('extensao');
            $table->string('vinculada_a', 60)->nullable()->index();
            $table->string('igreja', 150)->nullable();
            $table->string('logradouro', 200);
            $table->string('bairro', 100)->nullable();
            $table->string('cidade', 100);
            $table->char('uf', 2)->default('GO');
            $table->string('cep', 9)->nullable();
            $table->string('direcao', 150)->nullable();
            $table->string('telefone', 20)->nullable();
            $table->string('whatsapp', 20)->nullable();
            $table->string('email', 190)->nullable();
            $table->string('foto_caminho', 255)->nullable();
            $table->string('foto_original', 255)->nullable();
            $table->string('foto_alt', 255)->nullable();
            $table->unsignedInteger('foto_largura')->nullable();
            $table->unsignedInteger('foto_altura')->nullable();
            $table->unsignedInteger('ordem')->default(0)->index();
            $table->boolean('ativa')->default(true);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent();

            $table->index(['ativa', 'ordem']);
        });

        // A FK autorreferenciada em `slug` deve rodar após o `Schema::create` para que o índice
        // UNIQUE em `slug` já exista no MySQL 8.0 antes de adicionar a constraint (evita erro 1822).
        Schema::table('seteban_unidades', function (Blueprint $table): void {
            $table->foreign('vinculada_a')
                ->references('slug')
                ->on('seteban_unidades')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seteban_unidades');
    }
};
