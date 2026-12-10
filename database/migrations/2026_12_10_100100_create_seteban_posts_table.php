<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seteban_posts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('categoria_id')->nullable()->constrained('seteban_categorias_blog')->nullOnDelete();
            $table->string('titulo', 180);
            $table->string('slug', 180)->unique();
            $table->string('resumo', 160)->nullable();
            $table->longText('corpo');
            $table->string('capa_caminho', 255)->nullable();
            $table->string('capa_original', 255)->nullable();
            $table->string('capa_alt', 255)->nullable();
            $table->unsignedInteger('capa_largura')->nullable();
            $table->unsignedInteger('capa_altura')->nullable();
            $table->string('autor_nome', 120);
            $table->string('status', 20)->default('rascunho');
            $table->dateTime('publicado_em')->nullable();
            $table->dateTime('primeira_publicacao_em')->nullable();
            $table->string('seo_titulo', 60)->nullable();
            $table->string('seo_descricao', 155)->nullable();
            $table->boolean('destaque_home')->default(false);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent();

            $table->index(['status', 'publicado_em']);
            $table->index(['destaque_home', 'status', 'publicado_em']);
            $table->index(['categoria_id', 'status', 'publicado_em']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seteban_posts');
    }
};
