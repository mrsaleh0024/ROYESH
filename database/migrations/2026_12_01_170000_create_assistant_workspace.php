<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visit_actions', function (Blueprint $table): void {
            $table->date('performed_on')->nullable();
            $table->date('evaluated_on')->nullable();
            $table->string('outcome', 20)->nullable();
        });
        Schema::table('visit_entries', function (Blueprint $table): void {
            $table->string('lab_test', 24)->nullable();
            $table->string('lab_result', 24)->nullable();
        });
        Schema::create('assistant_settings', function (Blueprint $table): void {
            $table->id();
            $table->text('api_key')->nullable();
        });
        Schema::create('assistant_sources', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 20);
            $table->unsignedBigInteger('record_id');
            $table->foreignId('greenhouse_id')->constrained()->cascadeOnDelete();
            $table->json('facts');
            $table->string('fingerprint', 64);
            $table->json('embedding')->nullable();
            $table->boolean('excluded')->default(false);
            $table->boolean('eligible')->default(true);
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('retry_after')->nullable();
            $table->timestamps();
            $table->unique(['kind', 'record_id']);
            $table->index(['eligible', 'excluded', 'kind']);
        });
        Schema::create('assistant_usage', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('operation', 20);
            $table->string('model', 64);
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->boolean('successful');
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assistant_usage');
        Schema::dropIfExists('assistant_sources');
        Schema::dropIfExists('assistant_settings');
        Schema::table('visit_entries', fn (Blueprint $table) => $table->dropColumn(['lab_test', 'lab_result']));
        Schema::table('visit_actions', fn (Blueprint $table) => $table->dropColumn(['performed_on', 'evaluated_on', 'outcome']));
    }
};
