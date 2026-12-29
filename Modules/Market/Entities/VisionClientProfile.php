<?php

namespace Modules\Market\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Modules\Clients\Entities\Client;

class VisionClientProfile extends Model
{
    use HasFactory;

    protected $table = 'market_vision_client_profiles';

    protected $fillable = [
        'vendor_id',
        'client_id',
        'buyer_code',
        'is_primary',
        'primary_visitor_code',
        'primary_masir_code',
        'visitor_codes',
        'masir_codes',
        'shop_name',
        'vision_name',
        'first_name',
        'last_name',
        'raw_mobile',
        'normalized_mobile',
        'tel',
        'fax',
        'national_code',
        'com_no',
        'postal_code',
        'city_code',
        'city_name',
        'address',
        'class_name',
        'ghk_name',
        'payment_type',
        'guild_code',
        'credit_limit',
        'cheque_credit',
        'balance',
        'open_cheque_amount',
        'open_cheque_count',
        'returned_cheque_amount',
        'returned_cheque_count',
        'last_invoice_date',
        'is_vision_active',
        'is_taxable',
        'lat',
        'lng',
        'source_data',
        'notes',
        'raw_payload',
        'last_synced_at',
        'last_pushed_at',
    ];

    protected $casts = [
        'is_primary' => 'boolean',
        'visitor_codes' => 'array',
        'masir_codes' => 'array',
        'credit_limit' => 'float',
        'cheque_credit' => 'float',
        'balance' => 'float',
        'open_cheque_amount' => 'float',
        'open_cheque_count' => 'integer',
        'returned_cheque_amount' => 'float',
        'returned_cheque_count' => 'integer',
        'is_vision_active' => 'boolean',
        'is_taxable' => 'boolean',
        'lat' => 'double',
        'lng' => 'double',
        'raw_payload' => 'array',
        'last_synced_at' => 'datetime',
        'last_pushed_at' => 'datetime',
    ];

    public function client()
    {
        return $this->belongsTo(Client::class, 'client_id');
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class, 'vendor_id');
    }

    public function hasReturnedCheque(): bool
    {
        return $this->returned_cheque_count > 0 || $this->returned_cheque_amount > 0;
    }

    public function isVip(): bool
    {
        return $this->class_name !== null && stripos($this->class_name, 'VIP') !== false;
    }
}
