<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VisitEntry extends Model
{
    public const KINDS = ['observation' => 'مشاهده', 'sample' => 'نمونه'];

    public const LAB_TESTS = ['ph' => 'اسیدیته', 'ec' => 'شوری', 'nutrient' => 'عناصر غذایی', 'pathogen' => 'عامل بیماری‌زا'];

    public const LAB_RESULTS = ['normal' => 'در محدوده', 'low' => 'کمتر از محدوده', 'high' => 'بیشتر از محدوده', 'detected' => 'شناسایی شد', 'not_detected' => 'شناسایی نشد'];

    protected $fillable = ['kind', 'title', 'description', 'sample_code', 'zone_id', 'cycle_id', 'lab_test', 'lab_result'];

    public function photos(): HasMany
    {
        return $this->hasMany(VisitPhoto::class);
    }
}
