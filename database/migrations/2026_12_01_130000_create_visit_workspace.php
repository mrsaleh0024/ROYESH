<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('greenhouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('expert_id')->constrained('users')->restrictOnDelete();
            $table->string('type', 20);
            $table->string('status', 20);
            $table->dateTime('scheduled_at')->nullable();
            $table->dateTime('visited_at')->nullable();
            $table->text('urgency_reason')->nullable();
            $table->text('summary')->nullable();
            $table->text('recommendation')->nullable();
            $table->timestamp('finalized_at')->nullable();
            $table->timestamps();
            $table->index(['greenhouse_id', 'status', 'visited_at']);
        });

        foreach (['zone' => 'zones', 'cycle' => 'cultivation_cycles'] as $name => $parent) {
            Schema::create($name.'_visit', function (Blueprint $table) use ($name, $parent): void {
                $table->foreignId('visit_id')->constrained()->cascadeOnDelete();
                $table->foreignId($name.'_id')->constrained($parent)->restrictOnDelete();
                $table->primary(['visit_id', $name.'_id']);
            });
        }

        Schema::create('visit_issues', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('visit_id')->constrained()->restrictOnDelete();
            $table->foreignId('greenhouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('zone_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('cycle_id')->nullable()->constrained('cultivation_cycles')->restrictOnDelete();
            $table->string('title', 160);
            $table->text('description');
            $table->string('status', 20)->default('open');
            $table->timestamps();
            $table->index(['greenhouse_id', 'status']);
            $table->index('visit_id');
        });

        Schema::create('visit_actions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('visit_issue_id')->constrained()->restrictOnDelete();
            $table->foreignId('expert_id')->constrained('users')->restrictOnDelete();
            $table->string('title', 160);
            $table->text('description')->nullable();
            $table->date('due_on')->nullable();
            $table->string('status', 20)->default('pending');
            $table->text('result')->nullable();
            $table->timestamps();
            $table->index(['visit_issue_id', 'status']);
        });

        Schema::table('visits', function (Blueprint $table): void {
            $table->foreignId('follow_up_issue_id')->nullable()->constrained('visit_issues')->restrictOnDelete();
            $table->foreignId('follow_up_action_id')->nullable()->constrained('visit_actions')->restrictOnDelete();
        });

        Schema::create('visit_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('visit_id')->constrained()->restrictOnDelete();
            $table->foreignId('zone_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('cycle_id')->nullable()->constrained('cultivation_cycles')->restrictOnDelete();
            $table->string('kind', 20);
            $table->string('title', 160);
            $table->string('sample_code', 80)->nullable();
            $table->text('description')->nullable();
            $table->timestamps();
            $table->index(['visit_id', 'kind']);
        });

        Schema::create('visit_photos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('visit_id')->constrained()->restrictOnDelete();
            $table->foreignId('visit_issue_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('visit_entry_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('path')->unique();
            $table->string('mime', 32);
            $table->timestamps();
            $table->index('visit_issue_id');
            $table->index('visit_entry_id');
        });

        Schema::create('visit_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('visit_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('event', 32);
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['visit_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visit_revisions');
        Schema::dropIfExists('visit_photos');
        Schema::dropIfExists('visit_entries');
        Schema::table('visits', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('follow_up_action_id');
            $table->dropConstrainedForeignId('follow_up_issue_id');
        });
        Schema::dropIfExists('visit_actions');
        Schema::dropIfExists('visit_issues');
        Schema::dropIfExists('cycle_visit');
        Schema::dropIfExists('zone_visit');
        Schema::dropIfExists('visits');
    }
};
