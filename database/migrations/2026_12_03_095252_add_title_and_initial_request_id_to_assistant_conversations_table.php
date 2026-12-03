<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('assistant_conversations', function (Blueprint $table) {
            $table->string('title', 100)->nullable();
            $table->uuid('initial_request_id')->nullable();
            $table->unique(['user_id', 'initial_request_id'], 'assistant_initial_request_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('assistant_conversations', function (Blueprint $table) {
            $table->dropUnique('assistant_initial_request_unique');
            $table->dropColumn(['title', 'initial_request_id']);
        });
    }
};
