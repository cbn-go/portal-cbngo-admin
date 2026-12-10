<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seteban_categorias_blog', function (Blueprint $table): void {
            $table->id();
            $table->string('nome', 80);
            $table->string('slug', 80)->unique();
            $table->unsignedInteger('ordem')->default(0)->index();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seteban_categorias_blog');
    }
};
