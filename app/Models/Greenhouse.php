<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use App\Models\Concerns\TracksActors;
use App\Models\Concerns\VisibleToUser;
use App\Services\GreenhouseCompleteness;
use App\Support\PersianText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Greenhouse extends Model
{
    use LogsActivity, SoftDeletes, TracksActors, VisibleToUser;

    protected $fillable = ['customer_id', 'responsible_expert_id', 'name', 'province_id', 'city_id', 'address', 'contact_mobile', 'altitude_m', 'area_m2', 'structure_type_id', 'cultivation_type_id', 'commissioned_on', 'status', 'notes'];

    protected function casts(): array
    {
        return ['commissioned_on' => 'date'];
    }

    protected static function booted(): void
    {
        static::saved(fn (self $greenhouse) => app(GreenhouseCompleteness::class)->update($greenhouse));
        static::deleting(function (self $greenhouse) {
            if (! $greenhouse->isForceDeleting() && ($greenhouse->zones()->exists() || $greenhouse->cycles()->whereNotIn('status', ['completed', 'aborted'])->exists())) {
                throw new \LogicException('گلخانه دارای ناحیه یا دوره کشت فعال را نمی‌توان حذف کرد.');
            }
        });
        static::creating(fn (self $m) => $m->greenhouse_code ??= app(CodeGenerator::class)->next('greenhouse', 'GH'));
        static::saving(function (self $m) {
            if ($m->isDirty('greenhouse_code') && $m->exists) {
                throw new \LogicException('کد گلخانه قابل تغییر نیست.');
            }$m->search_text = PersianText::normalize($m->name.' '.$m->greenhouse_code);
        });
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function additionalOwners(): BelongsToMany
    {
        return $this->belongsToMany(Customer::class);
    }

    public function scopeForCustomer(Builder $query, Customer $customer): Builder
    {
        return $query->where(fn (Builder $owners) => $owners
            ->where('greenhouses.customer_id', $customer->id)
            ->orWhereAttachedTo($customer, 'additionalOwners'));
    }

    public function province(): BelongsTo
    {
        return $this->belongsTo(CatalogItem::class);
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(CatalogItem::class);
    }

    public function zones(): HasMany
    {
        return $this->hasMany(Zone::class);
    }

    public function cycles(): HasMany
    {
        return $this->hasMany(CultivationCycle::class);
    }

    public function visits(): HasMany
    {
        return $this->hasMany(Visit::class);
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(GreenhouseSchedule::class);
    }

    public function visitIssues(): HasMany
    {
        return $this->hasMany(VisitIssue::class);
    }
}
