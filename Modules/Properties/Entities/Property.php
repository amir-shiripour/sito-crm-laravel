<?php

namespace Modules\Properties\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

class Property extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'properties';

    protected $fillable = [
        'title',
        'code',
        'description',
        'listing_type',
        'property_type',
        'document_type',
        'building_id',
        'registered_at',
        'publication_status',
        'confidential_notes',
        'usage_type',
        'delivery_date',
        'price',
        'min_price',
        'advance_price',
        'deposit_price',
        'rent_price',
        'is_convertible',
        'convertible_with',
        'address',
        'province',
        'city',
        'latitude',
        'longitude',
        'area',
        'cover_image',
        'video',
        'status_id',
        'category_id',
        'owner_id',
        'host_id',
        'approval_status',
        'rejection_reason',
        'created_by',
        'agent_id', // Added agent_id
        'meta',
    ];

    protected $casts = [
        'meta' => 'array',
        'price' => 'decimal:0',
        'min_price' => 'decimal:0',
        'advance_price' => 'decimal:0',
        'deposit_price' => 'decimal:0',
        'rent_price' => 'decimal:0',
        'latitude' => 'decimal:8',
        'longitude' => 'decimal:8',
        'delivery_date' => 'date',
        'registered_at' => 'date',
        'is_convertible' => 'boolean',
    ];

    const DOCUMENT_TYPES = [
        'mosh' => 'سند مشاع',
        'shesh_dang' => 'سند شش دانگ',
        'mafruz' => 'سند مفروز',
        'manguleh_dar' => 'سند منگوله دار',
        'tak_barg' => 'سند تک برگ',
        'ayan' => 'سند اعیان',
        'arseh' => 'سند عرصه',
        'vaghfi' => 'سند وقفی',
        'verasei' => 'سند ورثه‌ای',
        'almosana' => 'سند المثنی',
        'moarez' => 'سند معارض',
        'shoraei' => 'سند شورایی',
        'vekalati' => 'سند وکالتی',
        'bonchagh' => 'سند بنچاق',
        'rahni' => 'سند رهنی',
    ];

    const PUBLICATION_STATUSES = [
        'draft' => 'پیش‌نویس',
        'published' => 'منتشر شده',
    ];

    const DEFAULT_RENTAL_PROPERTY_TYPES = [
        'villa' => [
            'key' => 'villa',
            'label' => 'ویلا',
            'icon' => 'villa',
            'image' => '',
            'is_active' => true,
        ],
        'apartment' => [
            'key' => 'apartment',
            'label' => 'آپارتمان و سوئیت',
            'icon' => 'apartment',
            'image' => '',
            'is_active' => true,
        ],
        'cottage' => [
            'key' => 'cottage',
            'label' => 'کلبه و اقامتگاه چوبی',
            'icon' => 'cottage',
            'image' => '',
            'is_active' => true,
        ],
        'ecolodge' => [
            'key' => 'ecolodge',
            'label' => 'بوم‌گردی و سنتی',
            'icon' => 'ecolodge',
            'image' => '',
            'is_active' => true,
        ],
        'resort' => [
            'key' => 'resort',
            'label' => 'مجتمع اقامتی و هتل‌آپارتمان',
            'icon' => 'resort',
            'image' => '',
            'is_active' => true,
        ],
    ];

    /**
     * استخراج انواع اقامتگاه از تنظیمات یا مقادیر پیش‌فرض
     *
     * @param bool $onlyActive
     * @return array
     */
    public static function getRentalPropertyTypes(bool $onlyActive = false): array
    {
        $raw = PropertySetting::get('rental_property_types');
        $types = null;

        if ($raw) {
            $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
            if (is_array($decoded) && !empty($decoded)) {
                $types = $decoded;
            }
        }

        if ($types === null) {
            $types = self::DEFAULT_RENTAL_PROPERTY_TYPES;
        }

        foreach ($types as $k => &$item) {
            if (empty($item['icon'])) {
                $item['icon'] = $item['key'] ?? $k;
            }
        }
        unset($item);

        if ($onlyActive) {
            $types = array_filter($types, function ($item) {
                return !empty($item['is_active']);
            });
        }

        return $types;
    }

    /**
     * اکسسور برای نمایش برچسب فارسی نوع ملک یا اقامتگاه
     *
     * @return string
     */
    public function getPropertyTypeLabelAttribute(): string
    {
        if ($this->listing_type === 'daily_rental') {
            $rentalTypes = self::getRentalPropertyTypes();
            if (isset($rentalTypes[$this->property_type]['label'])) {
                return $rentalTypes[$this->property_type]['label'];
            }
        }

        return match ($this->property_type) {
            'apartment' => 'خانه و آپارتمان',
            'villa' => 'ویلا و باغچه',
            'land' => 'زمین و کلنگی',
            'office' => 'اداری و تجاری',
            default => $this->property_type ?? '—'
        };
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function agent()
    {
        return $this->belongsTo(User::class, 'agent_id');
    }

    public function status()
    {
        return $this->belongsTo(PropertyStatus::class, 'status_id');
    }

    public function category()
    {
        return $this->belongsTo(PropertyCategory::class, 'category_id');
    }

    public function categories()
    {
        return $this->belongsToMany(PropertyCategory::class, 'property_category_property', 'property_id', 'property_category_id')
            ->withTimestamps();
    }

    /**
     * دریافت تمام دسته‌بندی‌های ملک با پشتیبانی از ستون قدیمی category_id
     */
    public function getAllCategoriesAttribute()
    {
        $cats = $this->relationLoaded('categories') ? $this->categories : $this->categories()->get();
        if ($cats->isEmpty() && $this->category) {
            return collect([$this->category]);
        }

        return $cats;
    }

    /**
     * همگام‌سازی چند دسته‌بندی و نگهداری اولین دسته در category_id جهت سازگاری
     */
    public function syncCategories(array $categoryIds): void
    {
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $categoryIds), fn ($id) => $id > 0)));

        $this->categories()->sync($cleanIds);

        $primaryId = $cleanIds[0] ?? null;
        if ((int) ($this->category_id ?? 0) !== (int) ($primaryId ?? 0)) {
            $this->forceFill(['category_id' => $primaryId])->saveQuietly();
        }
    }

    public function owner()
    {
        return $this->belongsTo(PropertyOwner::class, 'owner_id');
    }

    public function host()
    {
        return $this->belongsTo(PropertyHost::class, 'host_id');
    }

    public function rentalConfig()
    {
        return $this->hasOne(PropertyRentalConfig::class, 'property_id');
    }

    public function seasonalPrices()
    {
        return $this->hasMany(PropertyRentalPrice::class, 'property_id');
    }

    public function rentalBlocks()
    {
        return $this->hasMany(PropertyRentalBlock::class, 'property_id');
    }

    public function building()
    {
        return $this->belongsTo(PropertyBuilding::class, 'building_id');
    }

    public function images()
    {
        return $this->hasMany(PropertyImage::class)->orderBy('sort_order');
    }

    public function primaryImage(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(PropertyImage::class, 'property_id')->oldestOfMany('sort_order');
    }

    public function getPrimaryImageUrlAttribute(): string
    {
        if (!empty($this->cover_image)) {
            return str_starts_with($this->cover_image, 'http')
                ? $this->cover_image
                : asset('storage/' . $this->cover_image);
        }

        return asset('images/property-placeholder.svg');
    }

    public function attributeValues()
    {
        return $this->hasMany(PropertyAttributeValue::class);
    }

    public function getMetaAttribute($value)
    {
        if (is_null($value) || $value === '') {
            return [];
        }

        if (is_array($value)) {
            return $value;
        }

        if (is_string($value)) {
            $decoded = json_decode($value, true);
            if (is_string($decoded)) {
                $decodedAgain = json_decode($decoded, true);
                if (is_array($decodedAgain)) {
                    return $decodedAgain;
                }
            }
            return is_array($decoded) ? $decoded : [];
        }

        return [];
    }

    public function setMetaAttribute($value)
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            if (is_array($decoded)) {
                $value = $decoded;
            }
        }

        $this->attributes['meta'] = is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : (empty($value) ? null : $value);
    }

    public function getBedroomsAttribute($value)
    {
        if ($value !== null) return $value;

        if ($this->relationLoaded('attributeValues')) {
            $attr = $this->attributeValues->first(function($av) {
                return $av->attribute && (str_contains($av->attribute->name, 'اتاق خواب') || str_contains($av->attribute->name, 'تعداد خواب'));
            });
            if ($attr && $attr->value !== null && $attr->value !== '') {
                return $attr->value;
            }
        }

        if (isset($this->meta['details'])) {
            foreach ($this->meta['details'] as $k => $v) {
                $name = is_array($v) ? ($v['key'] ?? $v['name'] ?? $k) : $k;
                $val = is_array($v) ? ($v['value'] ?? null) : $v;
                if ((str_contains($name, 'اتاق خواب') || str_contains($name, 'تعداد خواب')) && $val !== null && $val !== '') {
                    return $val;
                }
            }
        }

        return null;
    }

    public function getBathroomsAttribute($value)
    {
        if ($value !== null) return $value;

        if ($this->relationLoaded('attributeValues')) {
            $attr = $this->attributeValues->first(function($av) {
                return $av->attribute && (str_contains($av->attribute->name, 'سرویس بهداشتی') || str_contains($av->attribute->name, 'تعداد حمام'));
            });
            if ($attr && $attr->value !== null && $attr->value !== '') {
                return $attr->value;
            }
        }

        if (isset($this->meta['details'])) {
            foreach ($this->meta['details'] as $k => $v) {
                $name = is_array($v) ? ($v['key'] ?? $v['name'] ?? $k) : $k;
                $val = is_array($v) ? ($v['value'] ?? null) : $v;
                if ((str_contains($name, 'سرویس بهداشتی') || str_contains($name, 'تعداد حمام')) && $val !== null && $val !== '') {
                    return $val;
                }
            }
        }

        return null;
    }

    public function getAreaFormattedAttribute()
    {
        $val = $this->area;
        if ($val === null || $val === '') {
            if ($this->relationLoaded('attributeValues')) {
                $attr = $this->attributeValues->first(function($av) {
                    return $av->attribute && str_contains($av->attribute->name, 'متراژ');
                });
                if ($attr && $attr->value) {
                    $val = $attr->value;
                }
            }
        }

        if ($val !== null && $val !== '') {
            if (is_numeric($val)) {
                return (floatval($val) == intval($val)) ? (string) intval($val) : rtrim(rtrim((string)$val, '0'), '.');
            }
            return (string) $val;
        }

        return null;
    }

    public function getSlugAttribute()
    {
        // Format: YmdHis-code (e.g., 20231027123045-1001)
        // If code is null, use id as fallback
        $identifier = $this->code ?? $this->id;
        $timestamp = $this->created_at ? $this->created_at->format('YmdHis') : now()->format('YmdHis');

        return "{$timestamp}-{$identifier}";
    }

    /**
     * Scope to filter only published properties.
     *
     * @param Builder $query
     * @return Builder
     */
    public function scopePublished(Builder $query)
    {
        return $query->where('publication_status', 'published');
    }

    /**
     * Scope to filter only approved properties.
     *
     * @param Builder $query
     * @return Builder
     */
    public function scopeApproved(Builder $query)
    {
        return $query->where('approval_status', 'approved');
    }

    /**
     * Scope to filter properties that are published and approved
     * (or currently pending review of an edit while having a previously approved version).
     *
     * @param Builder $query
     * @return Builder
     */
    public function scopePublishedAndApproved(Builder $query): Builder
    {
        return $query->where('publication_status', 'published')
            ->where(function (Builder $q) {
                $q->where('approval_status', 'approved')
                  ->orWhere(function (Builder $sub) {
                      $sub->where('approval_status', 'pending_review')
                          ->whereHas('revisions', function (Builder $rq) {
                              $rq->where('status', 'approved');
                          });
                  });
            })
            ->where(function (Builder $q) {
                $q->whereNull('host_id')
                  ->orWhereHas('host', function (Builder $hq) {
                      $hq->where('status', 'active');
                  });
            });
    }

    /**
     * Check if the property is publicly visible (published & approved or has an approved revision while under edit).
     */
    public function isPubliclyVisible(): bool
    {
        if (($this->publication_status ?? null) !== 'published') {
            return false;
        }

        if ($this->approval_status === 'approved') {
            return true;
        }

        if ($this->approval_status === 'pending_review') {
            if ($this->relationLoaded('revisions')) {
                return $this->revisions->contains('status', 'approved');
            }
            return $this->revisions()->where('status', 'approved')->exists();
        }

        return false;
    }

    /**
     * Scope to filter properties visible to the current user.
     *
     * @param Builder $query
     * @return Builder
     */
    public function scopeVisibleToUser(Builder $query)
    {
        $user = auth()->user();

        if (!$user) {
            // For guests (public view), show all approved published properties
            // If the property belongs to a host, that host must be active
            return $query->where('approval_status', 'approved')
                ->where(function($q) {
                    $q->whereNull('host_id')
                      ->orWhereHas('host', function($hq) {
                          $hq->where('status', 'active');
                      });
                });
        }

        // Super Admin, Admin or users with 'properties.view.all' or 'properties.manage' permission can see everything
        if ($user->hasRole(['super-admin', 'admin']) || $user->can('properties.view.all') || $user->can('properties.manage')) {
            return $query;
        }

        // Users can see properties they created, or where they are the assigned agent, or where they are the host
        return $query->where(function ($q) use ($user) {
            $q->where('created_by', $user->id)
              ->orWhere('agent_id', $user->id);

            // اگر کاربر میزبان ثبت‌شده باشد
            $host = PropertyHost::where('user_id', $user->id)->first();
            if ($host) {
                $q->orWhere('host_id', $host->id);
            }
        });
    }

    public function revisions(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(PropertyRevision::class, 'property_id');
    }

    public function pendingRevision(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(PropertyRevision::class, 'property_id')->where('status', 'pending')->latestOfMany();
    }

    public function latestRevision(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(PropertyRevision::class, 'property_id')->latestOfMany();
    }

    public function rentalBookings(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(PropertyRentalBooking::class, 'property_id');
    }
}
