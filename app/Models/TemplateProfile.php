<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TemplateProfile extends Model
{
    protected $fillable = ['name', 'version', 'config', 'is_active', 'is_dummy', 'created_by'];

    protected function casts(): array
    {
        return ['config' => 'array', 'is_active' => 'boolean', 'is_dummy' => 'boolean'];
    }

    public static function active(): ?self
    {
        return static::where('is_active', true)->orderByDesc('version')->first();
    }
}
