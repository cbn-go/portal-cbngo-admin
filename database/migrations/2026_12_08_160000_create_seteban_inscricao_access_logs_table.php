<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seteban_inscricao_access_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inscricao_id')
                ->constrained('seteban_inscricoes')
                ->cascadeOnDelete();
            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->dateTime('accessed_at')->useCurrent()->index();

            $table->index(['inscricao_id', 'accessed_at'], 'idx_seteban_access_inscricao_at');
            $table->index(['user_id', 'accessed_at'], 'idx_seteban_access_user_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seteban_inscricao_access_logs');
    }
};
