<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\EventAnnouncementStatus;
use App\Models\EventAnnouncement;
use App\Models\User;

class EventAnnouncementPolicy
{
    public function before(User $user, string $ability): ?bool
    {
        if (! $user->is_active) {
            return false;
        }

        return null;
    }

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, EventAnnouncement $event): bool
    {
        if ($user->role->hasAdminPanelAccess()) {
            return true;
        }

        return $event->status === EventAnnouncementStatus::PUBLISHED
            && $event->matchesAudience($user);
    }

    public function create(User $user): bool
    {
        return $user->role->hasAdminPanelAccess();
    }

    public function update(User $user, EventAnnouncement $event): bool
    {
        return $user->role->hasAdminPanelAccess();
    }

    public function publish(User $user, EventAnnouncement $event): bool
    {
        return $user->role->hasAdminPanelAccess();
    }

    public function archive(User $user, EventAnnouncement $event): bool
    {
        return $user->role->hasAdminPanelAccess();
    }

    public function delete(User $user, EventAnnouncement $event): bool
    {
        return $user->role->hasAdminPanelAccess();
    }
}
