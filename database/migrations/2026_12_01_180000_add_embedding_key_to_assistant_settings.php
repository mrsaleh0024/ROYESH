<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assistant_settings', function (Blueprint $table): void {
            $table->text('embedding_api_key')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('assistant_settings', function (Blueprint $table): void {
            $table->dropColumn('embedding_api_key');
        });
    }
};
