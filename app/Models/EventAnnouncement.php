<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EventAnnouncementDepartment;
use App\Enums\EventAnnouncementKind;
use App\Enums\EventAnnouncementStatus;
use Database\Factories\EventAnnouncementFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $uuid
 * @property EventAnnouncementKind $kind
 * @property EventAnnouncementDepartment $department
 * @property EventAnnouncementStatus $status
 * @property string $title
 * @property string $slug
 * @property string|null $summary
 * @property string $body
 * @property string|null $location
 * @property string|null $action_url
 * @property string|null $action_label
 * @property Carbon|null $starts_at
 * @property Carbon|null $ends_at
 * @property list<string>|null $audience_roles
 * @property list<string>|null $audience_departments
 * @property bool $is_public
 * @property Carbon|null $published_at
 * @property Carbon|null $archived_at
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property int|null $published_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @method static Builder<static> visibleTo(\App\Models\User $user)
 * @method static Builder<static> publishedPublic()
 */
class EventAnnouncement extends Model
{
    /** @use HasFactory<EventAnnouncementFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'uuid',
        'kind',
        'department',
        'status',
        'title',
        'slug',
        'summary',
        'body',
        'location',
        'action_url',
        'action_label',
        'starts_at',
        'ends_at',
        'audience_roles',
        'audience_departments',
        'is_public',
        'published_at',
        'archived_at',
        'created_by',
        'updated_by',
        'published_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => EventAnnouncementKind::class,
            'department' => EventAnnouncementDepartment::class,
            'status' => EventAnnouncementStatus::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'audience_roles' => 'array',
            'audience_departments' => 'array',
            'is_public' => 'boolean',
            'published_at' => 'datetime',
            'archived_at' => 'datetime',
            'created_by' => 'integer',
            'updated_by' => 'integer',
            'published_by' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (EventAnnouncement $item): void {
            if (! is_string($item->uuid) || trim($item->uuid) === '') {
                $item->uuid = Str::uuid()->toString();
            }

            if (! is_string($item->slug) || trim($item->slug) === '') {
                $item->slug = self::generateUniqueSlug($item->title);
            }
        });

        static::saving(function (EventAnnouncement $item): void {
            $item->audience_roles = self::normalizeList($item->audience_roles);
            $item->audience_departments = self::normalizeList($item->audience_departments);
        });
    }

    public function resolveRouteBinding($value, $field = null): ?Model
    {
        if ($field !== null) {
            return parent::resolveRouteBinding($value, $field);
        }

        $raw = (string) $value;

        if (ctype_digit($raw)) {
            return $this->whereKey((int) $raw)->first();
        }

        if (Str::isUuid($raw)) {
            return $this->where('uuid', $raw)->first();
        }

        return $this->where('slug', $raw)->first();
    }

    public static function generateUniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug($title);
        if ($base === '') {
            $base = 'evento';
        }

        $candidate = $base;
        $suffix = 2;

        while (
            self::query()
                ->where('slug', $candidate)
                ->when($ignoreId !== null, static fn (Builder $q): Builder => $q->whereKeyNot($ignoreId))
                ->exists()
        ) {
            $candidate = "{$base}-{$suffix}";
            $suffix++;
        }

        return $candidate;
    }

    /**
     * @return HasMany<PushDeliveryLog, $this>
     */
    public function pushDeliveryLogs(): HasMany
    {
        return $this->hasMany(PushDeliveryLog::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    public function matchesAudience(User $user): bool
    {
        if (! $user->is_active) {
            return false;
        }

        $roles = $this->audience_roles ?? [];
        $departments = $this->audience_departments ?? [];

        if ($roles === [] && $departments === []) {
            return true;
        }

        if (in_array($user->role->value, $roles, true)) {
            return true;
        }

        foreach ($departments as $departmentValue) {
            $department = EventAnnouncementDepartment::tryFrom($departmentValue);
            if ($department !== null && $department->includesUser($user)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if (! $user->is_active) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->role->hasAdminPanelAccess()) {
            return $query;
        }

        $matchingDepartments = array_map(
            static fn (EventAnnouncementDepartment $dept): string => $dept->value,
            EventAnnouncementDepartment::forUser($user),
        );

        return $query
            ->where('status', EventAnnouncementStatus::PUBLISHED->value)
            ->where(function (Builder $audienceQuery) use ($user, $matchingDepartments): void {
                $audienceQuery
                    ->where(function (Builder $general): void {
                        $general->whereNull('audience_roles')
                            ->whereNull('audience_departments');
                    })
                    ->orWhereJsonContains('audience_roles', $user->role->value);

                foreach ($matchingDepartments as $department) {
                    $audienceQuery->orWhereJsonContains('audience_departments', $department);
                }
            });
    }

    /**
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopePublishedPublic(Builder $query): Builder
    {
        return $query
            ->where('status', EventAnnouncementStatus::PUBLISHED->value)
            ->where('is_public', true);
    }

    /**
     * Normaliza listas de audiência (array vazio vira null para queries SQL portáteis entre SQLite e MySQL).
     *
     * @param  list<string>|null  $values
     * @return list<string>|null
     */
    private static function normalizeList(?array $values): ?array
    {
        if ($values === null) {
            return null;
        }

        $clean = array_values(array_unique(array_filter(array_map(
            static fn (string $item): string => trim($item),
            $values,
        ))));

        return $clean === [] ? null : $clean;
    }
}
