<?php

namespace App\Models;

use App\Models\Builders\ActivityBuilder;
use App\Models\Concerns\VisibleToUser;
use App\Support\ActivityChangeRedactor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;

class Activity extends Model
{
    use VisibleToUser;

    public $timestamps = false;

    protected $fillable = [
        'occurred_at',
        'actor_id',
        'actor_role',
        'event',
        'subject_type',
        'subject_id',
        'customer_id',
        'greenhouse_id',
        'description',
        'changes',
        'ip_address',
    ];

    /**
     * Raw change payloads and IP addresses are internal/PII. Keep them out
     * of default array/JSON serialization so future consumers (including AI
     * services) cannot leak them accidentally. Use redactedChanges() for a
     * safe representation.
     */
    protected $hidden = ['changes', 'ip_address'];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime', 'changes' => 'array'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('رویدادها تغییرناپذیرند.'));
        static::deleting(fn () => throw new \LogicException('رویدادها حذف‌پذیر نیستند.'));
    }

    public function newEloquentBuilder($query): ActivityBuilder
    {
        return new ActivityBuilder($query);
    }

    /**
     * Allow legitimate model inserts without exposing raw insert
     * operations through the public Eloquent activity builder.
     */
    protected function insertAndSetId(
        Builder $query,
        $attributes
    ) {
        $keyName = $this->getKeyName();

        $id = $query->getQuery()->insertGetId(
            $attributes,
            $keyName
        );

        $this->setAttribute($keyName, $id);
    }

    public function label(): string
    {
        return match ($this->event) {
            'permissions_changed' => 'تغییر دسترسی کارشناس',
            'expert_suspended' => 'مسدود کردن حساب کارشناس',
            'expert_reactivated' => 'رفع مسدودی حساب کارشناس',
            'expert_deleted' => 'حذف حساب کارشناس',
            'greenhouse_assigned' => 'ارجاع گلخانه',
            'greenhouse_unassigned' => 'لغو ارجاع گلخانه',
            'record_viewed' => 'مشاهده پرونده',
            'invitation_created' => 'ساخت لینک دعوت',
            'invitation_revoked' => 'لغو لینک دعوت',
            'invitation_opened' => 'باز شدن لینک دعوت',
            'invitation_accepted' => 'پذیرش دعوت',
            'report_draft_saved' => 'ذخیره پیش‌نویس گزارش',
            'report_revision_started' => 'ساخت نسخه اصلاحی گزارش',
            'report_viewed' => 'مشاهده گزارش',
            'report_finalized' => 'نهایی‌سازی گزارش',
            'report_link_issued' => 'صدور لینک گزارش',
            'report_link_revoked' => 'لغو لینک گزارش',
            'report_link_opened' => 'باز شدن لینک گزارش',
            'report_attachment_downloaded' => 'دریافت فایل گزارش',
            'report_sms_sent' => 'ارسال پیامک گزارش',
            'report_sms_logged' => 'ثبت پیامک آزمایشی گزارش',
            'report_sms_failed' => 'ارسال ناموفق پیامک گزارش',
            'greenhouse_schedule_updated' => 'ویرایش برنامه گلخانه',
            'greenhouse_schedule_cancelled' => 'لغو برنامه گلخانه',
            'greenhouse_event_recorded' => 'ثبت رویداد گلخانه',
            'greenhouse_reminder_scheduled' => 'تنظیم یادآوری گلخانه',
            'greenhouse_sms_requested' => 'درخواست ارسال پیامک گلخانه',
            'greenhouse_sms_simulated' => 'ارسال آزمایشی پیامک گلخانه',
            'greenhouse_sms_failed' => 'ارسال ناموفق پیامک گلخانه',
            'greenhouse_sms_cancelled' => 'لغو ارسال پیامک گلخانه',
            'visit_created' => 'ثبت بازدید',
            'visit_updated' => 'ویرایش بازدید',
            'visit_completed' => 'نهایی‌سازی بازدید',
            'visit_cancelled' => 'لغو برنامه بازدید',
            'issue_created', 'issue_updated' => 'ثبت یا تغییر مشکل بازدید',
            'action_created', 'action_updated' => 'ثبت یا تغییر اقدام مشکل',
            'observation_created', 'observation_updated' => 'ثبت یا تغییر مشاهده',
            'sample_created', 'sample_updated' => 'ثبت یا تغییر نمونه',
            'created' => 'ثبت اطلاعات',
            'updated' => 'ویرایش پرونده',
            'status_changed' => 'تغییر وضعیت پرونده',
            'owner_added' => 'افزودن مالک گلخانه',
            'owner_removed' => 'حذف ارتباط مالک با گلخانه',
            'deleted' => 'بایگانی',
            'restored' => 'بازیابی',
            default => 'ثبت فعالیت پرونده',
        };
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id')->withTrashed();
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /** Resolve the subject table from the stored morph alias or class. */
    public function subjectTable(): string
    {
        $type = (string) $this->subject_type;
        $class = Relation::getMorphedModel($type);

        if ($class === null && class_exists($type) && is_subclass_of($type, Model::class)) {
            $class = $type;
        }

        return $class ? (new $class)->getTable() : $type;
    }

    /**
     * Return a safe view of the change payload, including for historical
     * records that were written before redaction was introduced.
     *
     * @return array<string, mixed>
     */
    public function redactedChanges(): array
    {
        return app(ActivityChangeRedactor::class)->redact($this->subjectTable(), $this->getAttribute('changes') ?? []);
    }
}
