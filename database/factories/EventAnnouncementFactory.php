<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\EventAnnouncementDepartment;
use App\Enums\EventAnnouncementKind;
use App\Enums\EventAnnouncementStatus;
use App\Models\EventAnnouncement;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<EventAnnouncement>
 */
class EventAnnouncementFactory extends Factory
{
    protected $model = EventAnnouncement::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = fake()->sentence(4);

        return [
            'uuid' => Str::uuid()->toString(),
            'kind' => EventAnnouncementKind::ANNOUNCEMENT,
            'department' => EventAnnouncementDepartment::CONVENCAO,
            'status' => EventAnnouncementStatus::DRAFT,
            'title' => $title,
            'slug' => Str::slug($title).'-'.fake()->unique()->numberBetween(100, 999999),
            'summary' => fake()->sentence(10),
            'body' => fake()->paragraphs(2, true),
            'location' => null,
            'action_url' => null,
            'action_label' => null,
            'starts_at' => null,
            'ends_at' => null,
            'audience_roles' => null,
            'audience_departments' => null,
            'is_public' => false,
            'published_at' => null,
            'archived_at' => null,
        ];
    }

    public function draft(): static
    {
        return $this->state(fn (): array => [
            'status' => EventAnnouncementStatus::DRAFT,
            'published_at' => null,
            'archived_at' => null,
        ]);
    }

    public function published(): static
    {
        return $this->state(fn (): array => [
            'status' => EventAnnouncementStatus::PUBLISHED,
            'published_at' => now(),
            'archived_at' => null,
        ]);
    }

    public function archived(): static
    {
        return $this->state(fn (): array => [
            'status' => EventAnnouncementStatus::ARCHIVED,
            'published_at' => now()->subDays(5),
            'archived_at' => now(),
        ]);
    }
}
