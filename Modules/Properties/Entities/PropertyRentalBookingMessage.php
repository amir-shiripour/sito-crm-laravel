<?php

namespace Modules\Properties\Entities;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Clients\Entities\Client;

class PropertyRentalBookingMessage extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'property_rental_booking_messages';

    public const SENDER_GUEST = 'guest';
    public const SENDER_HOST  = 'host';
    public const SENDER_ADMIN = 'admin';

    protected $fillable = [
        'booking_id',
        'parent_id',
        'sender_type',
        'sender_user_id',
        'sender_client_id',
        'sender_name',
        'body',
        'meta',
        'read_at',
    ];

    protected $casts = [
        'meta'    => 'array',
        'read_at' => 'datetime',
    ];

    public function booking(): BelongsTo
    {
        return $this->belongsTo(PropertyRentalBooking::class, 'booking_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('created_at');
    }

    public function senderUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_user_id');
    }

    public function senderClient(): BelongsTo
    {
        return $this->belongsTo(Client::class, 'sender_client_id');
    }

    public function getSenderRoleLabelAttribute(): string
    {
        return match ($this->sender_type) {
            self::SENDER_HOST  => 'میزبان اقامتگاه',
            self::SENDER_ADMIN => 'مدیریت / پشتیبانی',
            default            => 'مهمان',
        };
    }

    public function isFromStaff(): bool
    {
        return in_array($this->sender_type, [self::SENDER_HOST, self::SENDER_ADMIN], true);
    }
}
