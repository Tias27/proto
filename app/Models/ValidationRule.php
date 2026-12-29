<?php

namespace App\Models;

use App\Enums\FindingClass;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ValidationRule extends Model
{
    protected $fillable = ['code', 'version', 'category', 'description', 'condition', 'default_class', 'is_enabled',
        'is_current', 'is_proposal', 'changed_by'];

    protected function casts(): array
    {
        return [
            'condition' => 'array',
            'default_class' => FindingClass::class,
            'is_enabled' => 'boolean',
            'is_current' => 'boolean',
            'is_proposal' => 'boolean',
        ];
    }

    public function scopeCurrent(Builder $q): Builder
    {
        return $q->where('is_current', true);
    }
}
