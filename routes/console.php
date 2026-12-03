<?php

use App\Models\AssistantSource;
use App\Services\AssistantKnowledge;
use App\Services\GreenhouseScheduler;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('assistant:sync', function (AssistantKnowledge $knowledge): void {
    $knowledge->sync();
})->purpose('Prepare eligible assistant sources and embeddings');

Schedule::command('assistant:sync')->everyMinute()->withoutOverlapping(15)->runInBackground();

Artisan::command('greenhouses:send-reminders', function (GreenhouseScheduler $scheduler): void {
    $scheduler->processDue();
})->purpose('Process due greenhouse messages');

Schedule::command('greenhouses:send-reminders')->everyMinute()->withoutOverlapping(10);

Artisan::command('assistant:vector-index', function (): int {
    if (! AssistantSource::hasNativeVectors()) {
        $this->error('Enable the pgvector extension in this PostgreSQL database first.');

        return 1;
    }

    DB::statement('CREATE INDEX CONCURRENTLY IF NOT EXISTS assistant_sources_embedding_hnsw ON assistant_sources USING hnsw (('
        .AssistantSource::VECTOR_EXPRESSION.') vector_cosine_ops) WHERE embedding IS NOT NULL');

    return 0;
})->purpose('Create the assistant similarity index when pgvector is enabled');
