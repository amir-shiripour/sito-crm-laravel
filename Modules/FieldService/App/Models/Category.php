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
    ];

    protected $casts = [
        'section_id'     => 'integer',
        'group_id'       => 'integer',
        'base_labor_fee' => 'float',
        'warranty_days'  => 'integer',
        'is_active'      => 'boolean',
        'sort_order'     => 'integer',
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
}
