<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_push_tokens', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('platform', 20);
            $table->text('token');
            $table->string('token_hash', 64)->unique();
            $table->string('device_key', 120)->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('invalidated_at')->nullable()->index();
            $table->timestamps();

            $table->unique(['user_id', 'device_key']);
            $table->index(['user_id', 'invalidated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_push_tokens');
    }
};
