<?php

declare(strict_types=1);

namespace App\Http\Resources\Api;

use App\Models\EventAnnouncement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin EventAnnouncement
 */
class EventAnnouncementResource extends JsonResource
{
    public static $wrap = null;

    private bool $publicMode = false;

    public function forPublic(): self
    {
        $this->publicMode = true;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var EventAnnouncement $item */
        $item = $this->resource;

        $data = [
            'id' => $item->id,
            'uuid' => $item->uuid,
            'kind' => $item->kind->value,
            'kind_label' => $item->kind->label(),
            'department' => $item->department->value,
            'department_label' => $item->department->label(),
            'status' => $item->status->value,
            'status_label' => $item->status->label(),
            'title' => $item->title,
            'slug' => $item->slug,
            'summary' => $item->summary,
            'body' => $item->body,
            'location' => $item->location,
            'action_url' => $item->action_url,
            'action_label' => $item->action_label,
            'starts_at' => $item->starts_at?->toIso8601String(),
            'ends_at' => $item->ends_at?->toIso8601String(),
            'is_public' => (bool) $item->is_public,
            'published_at' => $item->published_at?->toIso8601String(),
            'archived_at' => $item->archived_at?->toIso8601String(),
            'created_at' => $item->created_at?->toIso8601String(),
            'updated_at' => $item->updated_at?->toIso8601String(),
        ];

        if (! $this->publicMode) {
            $data['audience_roles'] = $item->audience_roles ?? [];
            $data['audience_departments'] = $item->audience_departments ?? [];
        }

        return $data;
    }
}
