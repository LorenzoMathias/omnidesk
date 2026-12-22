<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('processed_events', function (Blueprint $table): void {
            $table->id();
            $table->string('consumer_group', 80);
            $table->string('event_id', 180);
            $table->string('topic', 120);
            $table->integer('partition');
            $table->bigInteger('offset');
            $table->timestamp('processed_at')->useCurrent();

            $table->unique(['consumer_group', 'event_id'], 'processed_events_group_event_unique');
            $table->index(['topic', 'partition', 'offset'], 'processed_events_topic_offset_idx');
        });

        Schema::create('notifications', function (Blueprint $table): void {
            $table->id();
            $table->string('event_id', 180)->unique();
            $table->string('event_type', 60);
            $table->bigInteger('ticket_id');
            $table->bigInteger('recipient_user_id')->nullable();
            $table->string('channel', 30)->default('in_app');
            $table->string('title', 255);
            $table->text('message');
            $table->jsonb('payload');
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['recipient_user_id', 'read_at'], 'notifications_recipient_read_idx');
            $table->index(['ticket_id', 'created_at'], 'notifications_ticket_created_idx');
        });

        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->string('event_id', 180)->unique();
            $table->string('entity_type', 60);
            $table->bigInteger('entity_id');
            $table->string('operation', 20);
            $table->bigInteger('actor_id')->nullable();
            $table->jsonb('before_data')->nullable();
            $table->jsonb('after_data')->nullable();
            $table->jsonb('changed_fields')->nullable();
            $table->bigInteger('source_lsn')->nullable();
            $table->bigInteger('source_tx_id')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamp('recorded_at')->useCurrent();

            $table->index(['entity_type', 'entity_id', 'occurred_at'], 'audit_logs_entity_occurred_idx');
            $table->index(['operation', 'recorded_at'], 'audit_logs_operation_recorded_idx');
        });

        Schema::create('kb_document_chunks', function (Blueprint $table): void {
            $table->id();
            $table->bigInteger('article_id');
            $table->string('article_slug', 180);
            $table->string('article_title', 200);
            $table->string('article_category', 50);
            $table->string('article_status', 20);
            $table->integer('chunk_index');
            $table->text('content');
            $table->string('content_hash', 64);
            $table->integer('token_estimate');
            $table->string('last_event_id', 180);
            $table->jsonb('metadata');
            $table->timestamps();

            $table->unique(['article_id', 'chunk_index'], 'kb_document_chunks_article_chunk_unique');
            $table->index(['article_status', 'article_category'], 'kb_document_chunks_status_category_idx');
            $table->index('content_hash', 'kb_document_chunks_hash_idx');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                CREATE OR REPLACE FUNCTION prevent_audit_logs_mutation()
                RETURNS trigger AS $$
                BEGIN
                    RAISE EXCEPTION 'audit_logs is immutable: % operations are forbidden', TG_OP;
                END;
                $$ LANGUAGE plpgsql;

                CREATE TRIGGER audit_logs_immutable_trg
                BEFORE UPDATE OR DELETE ON audit_logs
                FOR EACH ROW
                EXECUTE FUNCTION prevent_audit_logs_mutation();
            SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS audit_logs_immutable_trg ON audit_logs;');
            DB::unprepared('DROP FUNCTION IF EXISTS prevent_audit_logs_mutation();');
        }

        Schema::dropIfExists('kb_document_chunks');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('processed_events');
    }
};
