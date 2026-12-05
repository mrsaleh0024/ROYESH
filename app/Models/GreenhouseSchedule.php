<?php

namespace App\Models;

use Database\Factories\GreenhouseScheduleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GreenhouseSchedule extends Model
{
    /** @use HasFactory<GreenhouseScheduleFactory> */
    use HasFactory;

    public const KINDS = ['event' => 'رویداد', 'reminder' => 'یادآوری پیامکی', 'sms' => 'پیامک دستی'];

    public const STATUSES = [
        'recorded' => 'ثبت‌شده', 'pending' => 'در انتظار ارسال', 'processing' => 'در حال ارسال',
        'simulated' => 'ارسال آزمایشی', 'sent' => 'ارسال‌شده', 'failed' => 'ارسال ناموفق',
        'cancelled' => 'لغوشده', 'unknown' => 'نتیجه ارسال نامشخص',
    ];

    protected $fillable = ['customer_id', 'actor_id', 'kind', 'status', 'title', 'message', 'scheduled_at', 'processed_at'];

    protected $hidden = ['message'];

    protected function casts(): array
    {
        return ['scheduled_at' => 'datetime', 'processed_at' => 'datetime', 'message' => 'encrypted'];
    }

    public function isManageable(): bool
    {
        return ($this->kind === 'event' && $this->status === 'recorded' && $this->scheduled_at->isFuture())
            || ($this->kind === 'reminder' && $this->status === 'pending');
    }

    public function greenhouse(): BelongsTo
    {
        return $this->belongsTo(Greenhouse::class);
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id')->withTrashed();
    }
}
