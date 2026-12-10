<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seteban_contato', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->string('whatsapp_e164', 20);
            $table->string('telefone_fixo', 20)->nullable();
            $table->string('email_secretaria', 190);
            $table->string('email_inscricoes', 190);
            $table->string('email_contato', 190);
            $table->string('horario_atendimento', 200)->nullable();
            $table->string('instagram_url', 255)->nullable();
            $table->string('facebook_url', 255)->nullable();
            $table->string('youtube_url', 255)->nullable();
            $table->string('portal_aluno_url', 255)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seteban_contato');
    }
};
