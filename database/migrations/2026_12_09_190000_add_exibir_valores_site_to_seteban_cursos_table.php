<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seteban_cursos', function (Blueprint $table): void {
            $table->boolean('exibir_valores_site')
                ->default(false)
                ->after('ativo');
        });
    }

    public function down(): void
    {
        Schema::table('seteban_cursos', function (Blueprint $table): void {
            $table->dropColumn('exibir_valores_site');
        });
    }
};
