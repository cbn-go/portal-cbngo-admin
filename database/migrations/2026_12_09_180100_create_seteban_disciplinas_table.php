<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seteban_disciplinas', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('curso_id')->constrained('seteban_cursos')->cascadeOnDelete();
            $table->unsignedTinyInteger('semestre')->nullable();
            $table->unsignedInteger('ordem')->default(0);
            $table->string('nome', 180);
            $table->string('tipo', 20)->default('disciplina');
            $table->unsignedSmallInteger('carga_horaria')->nullable();
            $table->text('ementa')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent();

            $table->index(['curso_id', 'semestre', 'ordem']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seteban_disciplinas');
    }
};
