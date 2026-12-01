<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VisitAction extends Model
{
    public const STATUSES = ['pending' => 'در انتظار اقدام', 'in_progress' => 'در حال انجام', 'completed' => 'انجام‌شده', 'cancelled' => 'لغوشده'];

    public const OUTCOMES = ['improved' => 'بهبود', 'partial' => 'بهبود جزئی', 'unchanged' => 'بدون تغییر', 'worsened' => 'تشدید', 'recurred' => 'عود'];

    protected $fillable = ['expert_id', 'title', 'description', 'due_on', 'status', 'result', 'performed_on', 'evaluated_on', 'outcome'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'performed_on' => 'date', 'evaluated_on' => 'date'];
    }

    public function expert(): BelongsTo
    {
        return $this->belongsTo(User::class, 'expert_id')->withTrashed();
    }
}
