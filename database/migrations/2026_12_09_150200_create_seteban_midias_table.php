<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seteban_midias', function (Blueprint $table): void {
            $table->id();
            $table->string('titulo', 150)->nullable();
            $table->string('pasta', 60)->default('geral')->index();
            $table->string('caminho', 255);
            $table->string('caminho_original', 255)->nullable();
            $table->string('texto_alternativo', 255);
            $table->unsignedInteger('largura');
            $table->unsignedInteger('altura');
            $table->string('mime_type', 50);
            $table->unsignedInteger('tamanho_bytes');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seteban_midias');
    }
};
