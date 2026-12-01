<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AssistantSetting extends Model
{
    public $timestamps = false;

    protected $fillable = ['api_key', 'embedding_api_key'];

    protected $hidden = ['api_key', 'embedding_api_key'];

    protected function casts(): array
    {
        return ['api_key' => 'encrypted', 'embedding_api_key' => 'encrypted', 'connections' => 'array', 'last_sync_at' => 'datetime'];
    }
}
