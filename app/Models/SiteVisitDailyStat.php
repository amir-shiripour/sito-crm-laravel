<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SiteVisitDailyStat extends Model
{
    protected $table = 'site_visit_daily_stats';

    protected $fillable = [
        'visit_date',
        'total_views',
        'unique_visitors',
        'single_page_visitors',
        'desktop_views',
        'mobile_views',
        'tablet_views',
        'desktop_unique',
        'mobile_unique',
        'tablet_unique',
        'top_pages',
    ];

    protected $casts = [
        'visit_date' => 'date:Y-m-d',
        'total_views' => 'integer',
        'unique_visitors' => 'integer',
        'single_page_visitors' => 'integer',
        'desktop_views' => 'integer',
        'mobile_views' => 'integer',
        'tablet_views' => 'integer',
        'desktop_unique' => 'integer',
        'mobile_unique' => 'integer',
        'tablet_unique' => 'integer',
        'top_pages' => 'array',
    ];
}
