<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class AssistantSource extends Model
{
    public const VECTOR_EXPRESSION = 'CASE WHEN json_array_length(embedding) = 1536 THEN CAST(CAST(embedding AS text) AS vector(1536)) END';

    public const LABELS = ['issue' => 'مشکل و اقدامات', 'visit' => 'بازدید', 'report' => 'گزارش نهایی', 'lab' => 'آزمایش'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['facts' => 'array', 'embedding' => 'array', 'pending_embedding' => 'array', 'embedding_recovered_at' => 'datetime', 'retry_after' => 'datetime', 'eligible' => 'boolean', 'excluded' => 'boolean'];
    }

    public function greenhouse(): BelongsTo
    {
        return $this->belongsTo(Greenhouse::class);
    }

    public function scopeSearchable(Builder $query): Builder
    {
        return $query->where('eligible', true)->where('excluded', false)->whereHas('greenhouse');
    }

    public static function hasNativeVectors(): bool
    {
        return DB::getDriverName() === 'pgsql'
            && (bool) DB::scalar("SELECT to_regtype('vector') IS NOT NULL");
    }
}
