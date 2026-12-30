<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class KbDocument extends Model
{
    public const CATEGORIES = [
        'naming' => 'Penamaan finding',
        'description' => 'Deskripsi',
        'severity_cvss' => 'Severity dan CVSS',
        'references' => 'Standar dan referensi',
        'evidence' => 'Bukti dan screenshot',
        'template' => 'Struktur laporan',
    ];

    protected $fillable = ['title', 'category', 'effective_date', 'is_active', 'is_dummy', 'created_by'];

    protected function casts(): array
    {
        return ['effective_date' => 'date', 'is_active' => 'boolean', 'is_dummy' => 'boolean'];
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? $this->category;
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(KbVersion::class)->orderByDesc('version_no');
    }

    public function activeVersion(): HasOne
    {
        return $this->hasOne(KbVersion::class)->where('status', 'active');
    }

    public function latestVersion(): HasOne
    {
        return $this->hasOne(KbVersion::class)->latestOfMany('version_no');
    }
}
