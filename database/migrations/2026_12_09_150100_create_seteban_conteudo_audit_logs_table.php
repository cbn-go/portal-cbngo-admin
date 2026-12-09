<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seteban_conteudo_audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->string('recurso', 60);
            $table->unsignedBigInteger('registro_id');
            $table->string('acao', 20);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('valores_anteriores')->nullable();
            $table->json('valores_novos')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->dateTime('created_at')->useCurrent()->index();

            $table->index(['recurso', 'registro_id', 'created_at']);
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seteban_conteudo_audit_logs');
    }
};
