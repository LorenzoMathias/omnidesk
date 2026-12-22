<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tickets', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('title', 200);
            $table->text('description');
            $table->string('status', 30)->default('open');
            $table->string('priority', 20)->default('medium');
            $table->string('category', 30)->default('other');
            $table->foreignId('requester_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'priority', 'created_at'], 'tickets_status_priority_created_idx');
            $table->index(['requester_id', 'status'], 'tickets_requester_status_idx');
            $table->index(['assignee_id', 'status'], 'tickets_assignee_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tickets');
    }
};
