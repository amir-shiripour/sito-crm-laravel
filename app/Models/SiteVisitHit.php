<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SiteVisitHit extends Model
{
    public const DEVICE_DESKTOP = 1;
    public const DEVICE_MOBILE = 2;
    public const DEVICE_TABLET = 3;

    protected $table = 'site_visit_hits';

    public $timestamps = false;

    protected $fillable = [
        'visit_date',
        'visitor_hash',
        'path',
        'device_type',
        'hits_count',
        'first_visited_at',
        'last_visited_at',
    ];

    protected $casts = [
        'visit_date' => 'date:Y-m-d',
        'device_type' => 'integer',
        'hits_count' => 'integer',
        'first_visited_at' => 'datetime',
        'last_visited_at' => 'datetime',
    ];
}
