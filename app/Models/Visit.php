<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Visit extends Model
{
    public const TYPES = ['initial' => 'اولیه', 'periodic' => 'دوره‌ای', 'follow_up' => 'پیگیری', 'emergency' => 'اضطراری'];

    public const STATUSES = ['scheduled' => 'برنامه‌ریزی‌شده', 'draft' => 'پیش‌نویس', 'completed' => 'انجام‌شده', 'cancelled' => 'لغوشده'];

    protected $fillable = ['expert_id', 'type', 'status', 'scheduled_at', 'schedule_note', 'visited_at', 'urgency_reason', 'summary', 'recommendation', 'follow_up_issue_id', 'follow_up_action_id', 'finalized_at'];

    protected function casts(): array
    {
        return ['scheduled_at' => 'datetime', 'visited_at' => 'datetime', 'finalized_at' => 'datetime'];
    }

    public function greenhouse(): BelongsTo
    {
        return $this->belongsTo(Greenhouse::class);
    }

    public function expert(): BelongsTo
    {
        return $this->belongsTo(User::class, 'expert_id')->withTrashed();
    }

    public function zones(): BelongsToMany
    {
        return $this->belongsToMany(Zone::class, 'zone_visit');
    }

    public function cycles(): BelongsToMany
    {
        return $this->belongsToMany(CultivationCycle::class, 'cycle_visit', 'visit_id', 'cycle_id');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(VisitEntry::class);
    }

    public function issues(): HasMany
    {
        return $this->hasMany(VisitIssue::class);
    }

    public function followUpIssue(): BelongsTo
    {
        return $this->belongsTo(VisitIssue::class);
    }

    public function followUpAction(): BelongsTo
    {
        return $this->belongsTo(VisitAction::class);
    }
}
