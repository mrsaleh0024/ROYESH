<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Report extends Model
{
    protected $fillable = ['greenhouse_id', 'customer_id', 'author_id'];

    public function greenhouse(): BelongsTo
    {
        return $this->belongsTo(Greenhouse::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(ReportVersion::class);
    }

    public function latestVersion(): HasOne
    {
        return $this->hasOne(ReportVersion::class)->latestOfMany('number');
    }

    public function getNumberAttribute(): string
    {
        return 'RPT-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }
}
