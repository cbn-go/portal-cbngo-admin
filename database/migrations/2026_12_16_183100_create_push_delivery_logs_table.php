<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('push_delivery_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('event_announcement_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('device_push_token_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20);
            $table->string('provider', 40);
            $table->string('error_code', 120)->nullable();
            $table->text('error_message')->nullable();
            $table->json('payload_summary')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['event_announcement_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_delivery_logs');
    }
};
