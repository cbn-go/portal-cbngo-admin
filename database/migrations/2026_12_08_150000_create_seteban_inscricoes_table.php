<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seteban_inscricoes', function (Blueprint $table) {
            $table->id();
            $table->string('nome', 150);
            $table->string('email', 190);
            $table->string('whatsapp', 20);
            $table->string('whatsapp_digits', 15)->index();
            $table->string('cidade_uf', 120)->nullable();
            $table->string('igreja', 150)->nullable();
            $table->string('pastor', 150)->nullable();
            $table->string('curso', 80);
            $table->string('modalidade', 30)->nullable();
            $table->string('unidade', 30)->index();
            $table->text('observacoes')->nullable();
            $table->dateTime('lgpd_consentimento_em');
            $table->string('origem', 40)->default('site-seteban');
            $table->dateTime('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seteban_inscricoes');
    }
};
