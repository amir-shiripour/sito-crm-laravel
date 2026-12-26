<?php

namespace Modules\FieldService\App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class Category extends Model
{
    use HasFactory;

    protected $table = 'field_service_categories';

    public const QUESTION_TYPES = [
        'text'     => 'متن کوتاه',
        'number'   => 'عدد',
        'textarea' => 'متن بلند / توضیحات',
        'select'   => 'لیست کشویی (تک‌انتخابی)',
        'radio'    => 'گزینه‌های انتخابی (تک‌انتخابی)',
        'checkbox' => 'چندانتخابی',
        'boolean'  => 'بله / خیر',
    ];

    protected $fillable = [
        'section_id',
        'group_id',
        'name',
        'slug',
        'icon',
        'base_labor_fee',
        'warranty_days',
        'is_active',
        'sort_order',
        'description',
        'custom_questions',
    ];

    protected $casts = [
        'section_id'       => 'integer',
        'group_id'         => 'integer',
        'base_labor_fee'   => 'float',
        'warranty_days'    => 'integer',
        'is_active'        => 'boolean',
        'sort_order'       => 'integer',
        'custom_questions' => 'array',
    ];

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class, 'section_id');
    }

    public function sections(): BelongsToMany
    {
        return $this->belongsToMany(
            Section::class,
            'field_service_category_section',
            'category_id',
            'section_id'
        )->withTimestamps();
    }

    /**
     * Resolve all active sections linked to this service (pivot first, then legacy section_id / group.section_id).
     */
    public function resolveActiveSections(): Collection
    {
        $pivotSections = $this->relationLoaded('sections')
            ? $this->sections
            : $this->sections()->get();

        $activeFromPivot = $pivotSections
            ->where('is_active', true)
            ->sortBy([
                ['sort_order', 'asc'],
                ['id', 'asc'],
            ])
            ->values();

        if ($activeFromPivot->isNotEmpty()) {
            return $activeFromPivot;
        }

        $fallbackSection = null;
        if ($this->section_id) {
            $fallbackSection = $this->relationLoaded('section')
                ? $this->section
                : $this->section()->first();
        } elseif ($this->group_id) {
            $group = $this->relationLoaded('group')
                ? $this->group
                : $this->group()->with('section')->first();
            $fallbackSection = $group?->section;
        }

        if ($fallbackSection && $fallbackSection->is_active) {
            return collect([$fallbackSection]);
        }

        return collect();
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(ServiceGroup::class, 'group_id');
    }

    public function technicians(): BelongsToMany
    {
        return $this->belongsToMany(
            Technician::class,
            'field_service_technician_skills',
            'category_id',
            'technician_id'
        )->withPivot(['is_verified', 'certificate_number', 'experience_years'])->withTimestamps();
    }

    public function skills(): HasMany
    {
        return $this->hasMany(TechnicianSkill::class, 'category_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(ServiceOrder::class, 'category_id');
    }

    /**
     * Normalize and return custom questions defined for this service category.
     *
     * @return array<int, array{id:string,label:string,type:string,required:bool,placeholder:string,options:array<int,string>}>
     */
    public function getNormalizedCustomQuestions(): array
    {
        $raw = is_array($this->custom_questions) ? $this->custom_questions : [];
        $allowedTypes = array_keys(self::QUESTION_TYPES);
        $normalized = [];

        foreach ($raw as $idx => $q) {
            if (!is_array($q)) {
                continue;
            }

            $label = trim((string) ($q['label'] ?? ''));
            if ($label === '') {
                continue;
            }

            $type = (string) ($q['type'] ?? 'text');
            if (!in_array($type, $allowedTypes, true)) {
                $type = 'text';
            }

            $id = trim((string) ($q['id'] ?? ''));
            if ($id === '') {
                $id = 'q_' . ($idx + 1);
            }

            $options = [];
            if (in_array($type, ['select', 'radio', 'checkbox'], true)) {
                $rawOptions = $q['options'] ?? [];
                if (is_string($rawOptions)) {
                    $rawOptions = preg_split('/\r\n|\r|\n/', $rawOptions) ?: [];
                }
                if (is_array($rawOptions)) {
                    foreach ($rawOptions as $opt) {
                        $trimmed = trim((string) $opt);
                        if ($trimmed !== '' && !in_array($trimmed, $options, true)) {
                            $options[] = $trimmed;
                        }
                    }
                }
                if (empty($options)) {
                    continue;
                }
            }

            $normalized[] = [
                'id'          => $id,
                'label'       => $label,
                'type'        => $type,
                'required'    => (bool) ($q['required'] ?? false),
                'placeholder' => trim((string) ($q['placeholder'] ?? '')),
                'options'     => $options,
            ];
        }

        return array_values($normalized);
    }

    /**
     * Check whether a question type requires predefined options.
     */
    public static function questionTypeHasOptions(string $type): bool
    {
        return in_array($type, ['select', 'radio', 'checkbox'], true);
    }
}
