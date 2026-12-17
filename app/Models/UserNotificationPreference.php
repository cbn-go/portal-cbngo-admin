<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EventAnnouncementDepartment;
use App\Enums\EventAnnouncementKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property bool $push_enabled
 * @property list<string>|null $enabled_kinds
 * @property list<string>|null $enabled_departments
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class UserNotificationPreference extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'push_enabled',
        'enabled_kinds',
        'enabled_departments',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'push_enabled' => 'boolean',
            'enabled_kinds' => 'array',
            'enabled_departments' => 'array',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return list<string>
     */
    public static function defaultKinds(): array
    {
        return array_map(
            static fn (EventAnnouncementKind $kind): string => $kind->value,
            EventAnnouncementKind::cases(),
        );
    }

    /**
     * @return list<string>
     */
    public static function defaultDepartments(): array
    {
        return array_map(
            static fn (EventAnnouncementDepartment $department): string => $department->value,
            EventAnnouncementDepartment::cases(),
        );
    }

    /**
     * @return list<string>
     */
    public function resolvedKinds(): array
    {
        if ($this->enabled_kinds === null) {
            return self::defaultKinds();
        }

        return array_values(array_unique($this->enabled_kinds));
    }

    /**
     * @return list<string>
     */
    public function resolvedDepartments(): array
    {
        if ($this->enabled_departments === null) {
            return self::defaultDepartments();
        }

        return array_values(array_unique($this->enabled_departments));
    }

    public function allowsEvent(EventAnnouncement $event): bool
    {
        if (! $this->push_enabled) {
            return false;
        }

        if ($this->enabled_kinds !== null && ! in_array($event->kind->value, $this->enabled_kinds, true)) {
            return false;
        }

        if ($this->enabled_departments !== null && ! in_array($event->department->value, $this->enabled_departments, true)) {
            return false;
        }

        return true;
    }
}
