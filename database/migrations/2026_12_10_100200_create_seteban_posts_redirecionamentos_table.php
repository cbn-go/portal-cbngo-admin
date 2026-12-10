<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seteban_posts_redirecionamentos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('post_id')->constrained('seteban_posts')->cascadeOnDelete();
            $table->string('slug_antigo', 180)->unique();
            $table->dateTime('created_at')->useCurrent();

            $table->index('post_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seteban_posts_redirecionamentos');
    }
};
