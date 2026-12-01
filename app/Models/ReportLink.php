<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReportLink extends Model
{
    protected $fillable = ['token', 'code', 'code_fingerprint', 'mobile', 'revoked_at', 'last_sms_at'];

    protected $hidden = ['token', 'code', 'code_fingerprint', 'mobile'];

    protected function casts(): array
    {
        return ['code' => 'encrypted', 'mobile' => 'encrypted', 'revoked_at' => 'datetime', 'last_sms_at' => 'datetime'];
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
