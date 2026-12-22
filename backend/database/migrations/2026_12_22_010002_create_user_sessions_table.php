<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_sessions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->uuid('family_id')->unique();
            $table->foreignUuid('client_id')->index();
            $table->char('current_access_token_id', 80)->index();
            $table->char('current_refresh_token_id', 80)->nullable()->index();
            $table->string('device_name', 120);
            $table->text('user_agent')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('last_active_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'revoked_at'], 'user_sessions_user_revoked_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_sessions');
    }
};
