<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assistant_settings', function (Blueprint $table): void {
            $table->json('connections')->nullable();
            $table->string('active_embedding_profile', 64)->nullable();
            $table->timestamp('last_sync_at')->nullable();
        });
        Schema::table('assistant_sources', function (Blueprint $table): void {
            $table->json('pending_embedding')->nullable();
            $table->string('embedding_profile', 64)->nullable();
            $table->string('pending_profile', 64)->nullable();
            $table->string('embedding_error', 100)->nullable();
            $table->timestamp('embedding_recovered_at')->nullable();
        });
        Schema::table('assistant_usage', function (Blueprint $table): void {
            $table->string('error_code', 100)->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS assistant_sources_embedding_hnsw');
        }
    }

    public function down(): void
    {
        Schema::table('assistant_usage', fn (Blueprint $table) => $table->dropColumn(['error_code', 'duration_ms']));
        Schema::table('assistant_sources', fn (Blueprint $table) => $table->dropColumn(['pending_embedding', 'embedding_profile', 'pending_profile', 'embedding_error', 'embedding_recovered_at']));
        Schema::table('assistant_settings', fn (Blueprint $table) => $table->dropColumn(['connections', 'active_embedding_profile', 'last_sync_at']));
    }
};
