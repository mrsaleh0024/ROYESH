<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('greenhouse_id')->constrained();
            $table->foreignId('customer_id')->constrained();
            $table->foreignId('author_id')->constrained('users');
            $table->timestamps();
            $table->index(['greenhouse_id', 'id']);
        });

        Schema::create('report_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('report_id')->constrained();
            $table->unsignedInteger('number');
            $table->foreignId('visit_id')->nullable()->constrained();
            $table->foreignId('finalized_by')->nullable()->constrained('users');
            $table->date('report_date');
            $table->json('content');
            $table->timestamp('finalized_at')->nullable();
            $table->timestamps();
            $table->unique(['report_id', 'number']);
        });

        Schema::create('report_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('report_version_id')->constrained()->index();
            $table->string('token', 64)->unique();
            $table->string('code_fingerprint', 64)->unique();
            $table->text('code');
            $table->text('mobile');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('last_sms_at')->nullable();
            $table->timestamps();
        });

        Schema::create('report_branding', function (Blueprint $table) {
            $table->unsignedInteger('id')->primary();
            $table->json('assets');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_branding');
        Schema::dropIfExists('report_links');
        Schema::dropIfExists('report_versions');
        Schema::dropIfExists('reports');
    }
};
