<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seteban_cursos', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 80)->unique();
            $table->string('nome', 150);
            $table->string('tipo', 60)->nullable();
            $table->string('modalidade', 40)->default('Presencial');
            $table->string('duracao', 80)->nullable();
            $table->unsignedInteger('carga_horaria_total')->nullable();
            $table->text('objetivo')->nullable();
            $table->json('publico')->nullable();
            $table->text('requisitos_admissao')->nullable();
            $table->boolean('inclui_projeto_final')->default(false);
            $table->unsignedInteger('ordem')->default(0)->index();
            $table->boolean('ativo')->default(true);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent();

            $table->index(['ativo', 'ordem']);
        });

        Schema::create('seteban_curso_unidade', function (Blueprint $table): void {
            $table->foreignId('curso_id')->constrained('seteban_cursos')->cascadeOnDelete();
            $table->foreignId('unidade_id')->constrained('seteban_unidades')->cascadeOnDelete();

            $table->primary(['curso_id', 'unidade_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seteban_curso_unidade');
        Schema::dropIfExists('seteban_cursos');
    }
};
