<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PushDeliveryStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $event_announcement_id
 * @property int|null $device_push_token_id
 * @property PushDeliveryStatus $status
 * @property string $provider
 * @property string|null $error_code
 * @property string|null $error_message
 * @property array<string, mixed>|null $payload_summary
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class PushDeliveryLog extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'event_announcement_id',
        'device_push_token_id',
        'status',
        'provider',
        'error_code',
        'error_message',
        'payload_summary',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PushDeliveryStatus::class,
            'payload_summary' => 'array',
        ];
    }

    /**
     * @return BelongsTo<EventAnnouncement, $this>
     */
    public function eventAnnouncement(): BelongsTo
    {
        return $this->belongsTo(EventAnnouncement::class);
    }

    /**
     * @return BelongsTo<DevicePushToken, $this>
     */
    public function devicePushToken(): BelongsTo
    {
        return $this->belongsTo(DevicePushToken::class);
    }
}
