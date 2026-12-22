<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kb_articles', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 180)->unique();
            $table->string('title', 200);
            $table->text('content');
            $table->string('category', 50)->default('general');
            $table->string('status', 20)->default('draft');
            $table->foreignId('author_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'category'], 'kb_articles_status_category_idx');
            $table->index(['author_id', 'status'], 'kb_articles_author_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kb_articles');
    }
};
