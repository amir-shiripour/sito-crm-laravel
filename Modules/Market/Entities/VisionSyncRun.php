<?php

namespace Modules\Market\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class VisionSyncRun extends Model
{
    use HasFactory;

    protected $table = 'market_vision_sync_runs';

    protected $fillable = [
        'vendor_id',
        'type',
        'status',
        'total_visitors',
        'processed_visitors',
        'current_visitor_code',
        'total_records',
        'created_count',
        'updated_count',
        'matched_count',
        'shared_phone_count',
        'failed_count',
        'progress_percent',
        'error_message',
        'summary',
        'started_at',
        'finished_at',
    ];

    protected $casts = [
        'total_visitors' => 'integer',
        'processed_visitors' => 'integer',
        'total_records' => 'integer',
        'created_count' => 'integer',
        'updated_count' => 'integer',
        'matched_count' => 'integer',
        'shared_phone_count' => 'integer',
        'failed_count' => 'integer',
        'progress_percent' => 'integer',
        'summary' => 'array',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function vendor()
    {
        return $this->belongsTo(Vendor::class, 'vendor_id');
    }

    public function isRunning(): bool
    {
        return in_array($this->status, ['queued', 'running'], true);
    }
}
