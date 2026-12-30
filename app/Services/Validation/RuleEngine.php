<?php

namespace App\Services\Validation;

use App\Enums\FindingClass;
use App\Models\Setting;
use App\Models\ValidationRule;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * FR-CLS-01, FR-CLS-03, PRD 15: klasifikasi finding dari sinyal pemeriksaan dengan aturan yang dapat diatur Admin.
 *
 * - Klasifikasi = kelas tertinggi dari aturan aktif yang terpicu, selalu disertai kode aturannya.
 * - BR-04: finding dengan penanda review manusia minimal MINOR, apa pun aturannya.
 * - Run memakai snapshot aturan saat run dimulai (BR-15); klasifikasi dapat dihitung ulang dari sinyal + snapshot.
 * - Setiap perubahan aturan membentuk versi baru dan menaikkan versi himpunan aturan.
 */
class RuleEngine
{
    public const SET_VERSION_KEY = 'validation.rule_set_version';

    public function __construct(private readonly AuditLogger $audit) {}

    public function setVersion(): int
    {
        return (int) Setting::get(self::SET_VERSION_KEY, 0);
    }

    /** @return list<array{code: string, version: int, category: string, default_class: string, is_enabled: bool, is_proposal: bool, condition: array<string, mixed>}> */
    public function snapshot(): array
    {
        return ValidationRule::current()->orderBy('id')->get()->map(fn (ValidationRule $r) => [
            'code' => $r->code, 'version' => $r->version, 'category' => $r->category, 'default_class' => $r->default_class->value,
            'is_enabled' => $r->is_enabled, 'is_proposal' => $r->is_proposal, 'condition' => $r->condition,
        ])->all();
    }

    /**
     * @param  list<array<string, mixed>>  $snapshot
     * @param  list<string>  $signals
     * @return array{class: FindingClass, rule_codes: list<string>, unmatched: list<string>}
     */
    public static function classify(array $snapshot, array $signals, bool $needsHumanReview): array
    {
        $class = FindingClass::Pass;
        $codes = [];
        $matched = [];
        foreach ($snapshot as $rule) {
            $hits = array_values(array_filter($signals, fn ($s) => self::matches($rule['condition'], $s)));
            if ($hits === []) {
                continue;
            }
            $matched = array_merge($matched, $hits);
            if ($rule['is_enabled']) {
                $codes[] = $rule['code'];
                $class = FindingClass::max($class, FindingClass::from($rule['default_class']));
            }
        }
        if ($needsHumanReview) {
            $class = FindingClass::max($class, FindingClass::Minor);
        }

        return ['class' => $class, 'rule_codes' => $codes, 'unmatched' => array_values(array_diff(array_unique($signals), $matched))];
    }

    /** @param array<string, mixed> $condition */
    public static function matches(array $condition, string $signal): bool
    {
        if (in_array($signal, (array) ($condition['signals'] ?? []), true)) {
            return true;
        }
        $prefix = (string) ($condition['signal_prefix'] ?? '');

        return $prefix !== '' && str_starts_with($signal, $prefix);
    }

    /** Pasang aturan default PRD 15.1 bila belum ada (idempoten). */
    public function seedDefaults(?int $actorId = null): int
    {
        return DB::transaction(function () use ($actorId) {
            $created = 0;
            foreach (DefaultRules::all() as $rule) {
                if (ValidationRule::where('code', $rule['code'])->exists()) {
                    continue;
                }
                ValidationRule::create($rule + ['version' => 1, 'is_enabled' => true, 'is_current' => true, 'is_proposal' => true, 'changed_by' => $actorId]);
                $created++;
            }
            if ($created > 0) {
                $this->bumpSetVersion($actorId);
            }

            return $created;
        });
    }

    /**
     * FR-CLS-03: aktifkan/nonaktifkan dan ubah klasifikasi default. Versi lama tetap tersimpan.
     *
     * @param  array{is_enabled: bool, default_class: string}  $changes
     */
    public function update(ValidationRule $rule, array $changes, int $actorId): ?ValidationRule
    {
        return DB::transaction(function () use ($rule, $changes, $actorId) {
            $current = ValidationRule::where('code', $rule->code)->where('is_current', true)->lockForUpdate()->firstOrFail();
            $before = ['is_enabled' => $current->is_enabled, 'default_class' => $current->default_class->value];
            $after = ['is_enabled' => (bool) $changes['is_enabled'], 'default_class' => $changes['default_class']];
            if ($before === $after) {
                return null;
            }
            $current->forceFill(['is_current' => false])->save();
            $new = ValidationRule::create([
                'code' => $current->code, 'version' => $current->version + 1, 'category' => $current->category,
                'description' => $current->description, 'condition' => $current->condition, 'default_class' => $after['default_class'],
                'is_enabled' => $after['is_enabled'], 'is_current' => true, 'is_proposal' => $current->is_proposal, 'changed_by' => $actorId,
            ]);
            $set = $this->bumpSetVersion($actorId);
            $this->audit->log('rule.updated', $new, before: $before + ['version' => $current->version],
                after: $after + ['version' => $new->version, 'rule_set_version' => $set], actorId: $actorId);

            return $new;
        });
    }

    private function bumpSetVersion(?int $actorId): int
    {
        $next = (int) (Setting::where('key', self::SET_VERSION_KEY)->lockForUpdate()->first()?->value['v'] ?? 0) + 1;
        Setting::put(self::SET_VERSION_KEY, $next, $actorId);

        return $next;
    }
}
