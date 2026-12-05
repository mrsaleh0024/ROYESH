<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReportLink extends Model
{
    protected $fillable = ['token', 'code', 'code_fingerprint', 'mobile', 'recipient_id', 'expires_at', 'revoked_at', 'last_sms_at'];

    protected $hidden = ['token', 'code', 'code_fingerprint', 'mobile'];

    protected function casts(): array
    {
        return ['code' => 'encrypted', 'mobile' => 'encrypted', 'expires_at' => 'datetime', 'revoked_at' => 'datetime', 'last_sms_at' => 'datetime'];
    }

    public function scopeAvailable(Builder $query): Builder
    {
        return $query->whereNull('revoked_at')->where(fn (Builder $query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    public function publicUrl(): string
    {
        return rtrim((string) config('app.url'), '/').route('public-reports.show', $this->token, false);
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(ReportVersion::class, 'report_version_id');
    }
}
