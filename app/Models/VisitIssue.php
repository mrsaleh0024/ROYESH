<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VisitIssue extends Model
{
    public const STATUSES = ['open' => 'باز', 'in_progress' => 'در حال پیگیری', 'closed' => 'بسته'];

    protected $fillable = ['title', 'description', 'status', 'zone_id', 'cycle_id'];

    public function actions(): HasMany
    {
        return $this->hasMany(VisitAction::class);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(VisitPhoto::class);
    }
}
