<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kb_document_chunks', function (Blueprint $table): void {
            $table->jsonb('embedding')->nullable()->after('token_estimate');
            $table->string('embedding_model', 80)->nullable()->after('embedding');
            $table->integer('embedding_dimensions')->nullable()->after('embedding_model');
            $table->timestamp('embedded_at')->nullable()->after('embedding_dimensions');

            $table->index('embedded_at', 'kb_document_chunks_embedded_at_idx');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                CREATE INDEX IF NOT EXISTS kb_document_chunks_fts_gin_idx
                ON kb_document_chunks
                USING GIN (
                    to_tsvector('portuguese', coalesce(article_title, '') || ' ' || coalesce(content, ''))
                );

                DO $$
                BEGIN
                    IF EXISTS (SELECT 1 FROM pg_available_extensions WHERE name = 'vector') THEN
                        CREATE EXTENSION IF NOT EXISTS vector;
                        IF NOT EXISTS (
                            SELECT 1 FROM information_schema.columns
                            WHERE table_name = 'kb_document_chunks' AND column_name = 'embedding_vector'
                        ) THEN
                            ALTER TABLE kb_document_chunks ADD COLUMN embedding_vector vector(384);
                        END IF;
                    END IF;
                END $$;
            SQL);
        }

        Schema::create('ai_requests', function (Blueprint $table): void {
            $table->id();
            $table->bigInteger('user_id')->nullable();
            $table->bigInteger('ticket_id')->nullable();
            $table->string('action', 40);
            $table->string('requested_provider', 30)->nullable();
            $table->string('provider', 30);
            $table->string('model', 100);
            $table->integer('prompt_tokens')->default(0);
            $table->integer('completion_tokens')->default(0);
            $table->integer('total_tokens')->default(0);
            $table->integer('cached_tokens')->default(0);
            $table->boolean('cache_hit')->default(false);
            $table->boolean('fallback_used')->default(false);
            $table->integer('latency_ms')->default(0);
            $table->decimal('estimated_cost_usd', 12, 8)->default(0);
            $table->integer('sources_count')->default(0);
            $table->string('status', 20)->default('success');
            $table->text('error_message')->nullable();
            $table->jsonb('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'created_at'], 'ai_requests_user_created_idx');
            $table->index(['ticket_id', 'created_at'], 'ai_requests_ticket_created_idx');
            $table->index(['provider', 'model', 'created_at'], 'ai_requests_provider_model_created_idx');
            $table->index(['action', 'created_at'], 'ai_requests_action_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_requests');

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP INDEX IF EXISTS kb_document_chunks_fts_gin_idx;');
            DB::unprepared('ALTER TABLE kb_document_chunks DROP COLUMN IF EXISTS embedding_vector;');
        }

        Schema::table('kb_document_chunks', function (Blueprint $table): void {
            $table->dropIndex('kb_document_chunks_embedded_at_idx');
            $table->dropColumn([
                'embedding',
                'embedding_model',
                'embedding_dimensions',
                'embedded_at',
            ]);
        });
    }
};
