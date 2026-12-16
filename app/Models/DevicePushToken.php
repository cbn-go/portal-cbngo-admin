<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PushPlatform;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property PushPlatform $platform
 * @property string $token
 * @property string $token_hash
 * @property string|null $device_key
 * @property Carbon|null $last_seen_at
 * @property Carbon|null $invalidated_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @method static Builder<static> valid()
 */
class DevicePushToken extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'platform',
        'token',
        'token_hash',
        'device_key',
        'last_seen_at',
        'invalidated_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'platform' => PushPlatform::class,
            'last_seen_at' => 'datetime',
            'invalidated_at' => 'datetime',
        ];
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeValid(Builder $query): Builder
    {
        return $query->whereNull('invalidated_at');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<PushDeliveryLog, $this>
     */
    public function deliveryLogs(): HasMany
    {
        return $this->hasMany(PushDeliveryLog::class);
    }

    public function markInvalidated(): void
    {
        $this->forceFill(['invalidated_at' => now()])->save();
    }
}
