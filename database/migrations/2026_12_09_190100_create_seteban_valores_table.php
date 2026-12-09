<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seteban_valores', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('curso_id')->constrained('seteban_cursos')->cascadeOnDelete();
            $table->foreignId('unidade_id')->nullable()->constrained('seteban_unidades')->cascadeOnDelete();
            $table->string('descricao', 120);
            $table->unsignedBigInteger('valor_centavos');
            $table->unsignedSmallInteger('parcelas')->nullable();
            $table->string('observacao', 255)->nullable();
            $table->date('vigencia_inicio');
            $table->date('vigencia_fim')->nullable();
            $table->unsignedInteger('ordem')->default(0)->index();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent();

            $table->index(['curso_id', 'unidade_id', 'vigencia_inicio', 'vigencia_fim'], 'seteban_valores_vigencia_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seteban_valores');
    }
};
