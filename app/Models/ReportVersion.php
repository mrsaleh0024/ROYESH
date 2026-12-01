<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReportVersion extends Model
{
    protected $fillable = ['number', 'visit_id', 'report_date', 'content', 'finalized_at', 'finalized_by'];

    protected function casts(): array
    {
        return ['content' => 'array', 'report_date' => 'date', 'finalized_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $version): void {
            if ($version->getRawOriginal('finalized_at') !== null) {
                throw new \LogicException('نسخه نهایی گزارش تغییرپذیر نیست.');
            }
        });
        static::deleting(fn () => throw new \LogicException('نسخه گزارش حذف‌پذیر نیست.'));
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(Report::class);
    }

    public function links(): HasMany
    {
        return $this->hasMany(ReportLink::class);
    }
}
