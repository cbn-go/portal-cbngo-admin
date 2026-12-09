<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seteban_horarios', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unidade_id')->constrained('seteban_unidades')->cascadeOnDelete();
            $table->string('tipo', 20)->default('aula');
            $table->json('dias_semana');
            $table->char('hora_inicio', 5);
            $table->char('hora_fim', 5);
            $table->string('observacao', 200)->nullable();
            $table->unsignedInteger('ordem')->default(0);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent();

            $table->index(['unidade_id', 'tipo', 'ordem']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seteban_horarios');
    }
};
