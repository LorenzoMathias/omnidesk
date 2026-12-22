<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE tickets REPLICA IDENTITY FULL');
        DB::statement('ALTER TABLE ticket_comments REPLICA IDENTITY FULL');
        DB::statement('ALTER TABLE kb_articles REPLICA IDENTITY FULL');
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE tickets REPLICA IDENTITY DEFAULT');
        DB::statement('ALTER TABLE ticket_comments REPLICA IDENTITY DEFAULT');
        DB::statement('ALTER TABLE kb_articles REPLICA IDENTITY DEFAULT');
    }
};
